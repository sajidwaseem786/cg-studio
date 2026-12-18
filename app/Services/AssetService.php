<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Asset;
use App\Models\AssetVersion;
use App\Models\Project;
use App\Models\ProjectFolder;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * All asset file handling: validation, auto-naming, versioned storage and quota checks.
 */
class AssetService
{
    /** Asset type for a file, from its extension, confirmed against detected MIME for media. */
    public static function detectType(UploadedFile $file): ?string
    {
        $ext = strtolower($file->getClientOriginalExtension());
        foreach (config('cgstudio.asset_types') as $type => $meta) {
            if (in_array($ext, $meta['extensions'], true)) {
                return $type;
            }
        }

        return null;
    }

    /** MIME type from the file's actual bytes (never from its name). */
    public static function sniffMime(UploadedFile $file): string
    {
        $path = $file->getRealPath();
        $mime = $path && is_file($path) ? (new \finfo(FILEINFO_MIME_TYPE))->file($path) : false;

        return $mime ?: 'application/octet-stream';
    }

    /** Returns a user-facing error, or null when the file may be stored. */
    public function validate(UploadedFile $file, User $user, ?string $requiredType = null): ?string
    {
        if (! $file->isValid()) {
            return 'The upload did not complete. Please retry.';
        }

        $type = self::detectType($file);
        if (! $type) {
            $allowed = collect(config('cgstudio.asset_types'))->flatMap(fn ($t) => $t['extensions'])->implode(', ');

            return "Unsupported file type. Allowed: {$allowed}.";
        }

        if ($requiredType && $type !== $requiredType) {
            return 'A new version must be the same kind of file ('.config("cgstudio.asset_types.{$requiredType}.label").').';
        }

        // Block renamed files (e.g. an executable named .png) for media types.
        $mime = self::sniffMime($file);
        if (in_array($type, ['image', 'video', 'audio'], true) && ! str_starts_with($mime, $type.'/')
            && ! ($type === 'video' && $mime === 'application/octet-stream')) {
            return "The file content ({$mime}) does not match its {$type} extension.";
        }
        if (in_array($mime, ['application/x-dosexec', 'application/x-msdownload', 'application/x-executable', 'application/x-sharedlib'], true)) {
            return 'Executable files are not allowed.';
        }

        $max = config('cgstudio.max_upload_mb') * 1024 * 1024;
        if ($file->getSize() > $max) {
            return 'File exceeds the '.config('cgstudio.max_upload_mb').' MB upload limit.';
        }

        if ($user->storageUsedBytes() + $file->getSize() > $user->storageLimitBytes()) {
            return 'Not enough storage left. Free space or add storage (available with billing).';
        }

        return null;
    }

    public function folderForType(Project $project, string $type): ProjectFolder
    {
        $code = config("cgstudio.auto_folder.{$type}", 'SHT');

        return $project->folders()->whereNull('parent_id')->where('code', $code)->first()
            ?? $project->rootFolders()->firstOrFail();
    }

    /** Builds a unique, predictable name stem: P001_IMG_SC01_SH03_harbour-arrival */
    public function generateBaseName(Project $project, string $type, string $originalName, array $context = [], ?int $ignoreAssetId = null): string
    {
        $parts = [$project->code(), config("cgstudio.asset_types.{$type}.code", 'FILE')];
        foreach (['scene_ref' => 'SC', 'shot_ref' => 'SH'] as $key => $prefix) {
            $ref = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($context[$key] ?? '')));
            if ($ref !== '') {
                $parts[] = str_starts_with($ref, $prefix) ? $ref : $prefix.$ref;
            }
        }
        $slug = Str::limit(Str::slug(pathinfo($originalName, PATHINFO_FILENAME)), 40, '') ?: 'asset';
        $parts[] = rtrim($slug, '-');

        $base = Str::limit(implode('_', $parts), 170, '');
        $candidate = $base;
        for ($n = 2; $project->assets()->where('base_name', $candidate)->when($ignoreAssetId, fn ($q) => $q->whereKeyNot($ignoreAssetId))->exists(); $n++) {
            $candidate = "{$base}-{$n}";
        }

        return $candidate;
    }

    public function createFromUpload(Project $project, ProjectFolder $folder, UploadedFile $file, User $user): Asset
    {
        abort_unless($folder->project_id === $project->id, 404);
        $type = self::detectType($file);
        $original = $file->getClientOriginalName();

        return DB::transaction(function () use ($project, $folder, $file, $user, $type, $original) {
            $asset = $project->assets()->create([
                'folder_id' => $folder->id,
                'user_id' => $user->id,
                'type' => $type,
                'title' => Str::limit(pathinfo($original, PATHINFO_FILENAME), 150, ''),
                'base_name' => $this->generateBaseName($project, $type, $original),
                'original_filename' => $original,
                'status' => 'draft',
                'context' => $this->contextForFolder($folder, $type),
                'status_changed_at' => now(),
            ]);
            $version = $this->storeVersion($asset, $file, $user, 'Initial upload');
            app(\App\Services\Media\MediaNaming::class)->nameNew($asset, $user); // AM-012
            Activity::log($project, 'asset.uploaded', "Uploaded {$original} as ".$version->generatedFilename(), $asset);

            return $asset;
        });
    }

    public function addVersion(Asset $asset, UploadedFile $file, User $user, ?string $note = null): AssetVersion
    {
        return DB::transaction(function () use ($asset, $file, $user, $note) {
            $version = $this->storeVersion($asset, $file, $user, $note);
            // A new version always needs review again; the approved version stays pinned.
            $asset->update(['status' => 'draft', 'status_changed_at' => now()]);
            Activity::log($asset->project, 'asset.version', "Uploaded version {$version->version} of {$asset->title}", $asset);

            return $version;
        });
    }

    private function storeVersion(Asset $asset, UploadedFile $file, User $user, ?string $note): AssetVersion
    {
        $number = (int) $asset->versions()->max('version') + 1;
        $ext = strtolower($file->getClientOriginalExtension());
        $disk = config('cgstudio.disk');
        $dir = "projects/{$asset->project_id}/assets/{$asset->id}";
        $path = $file->storeAs($dir, sprintf('v%03d.%s', $number, $ext), $disk);
        if (! $path) {
            throw new \RuntimeException('Storage write failed.');
        }

        try {
            $version = $asset->versions()->create([
                'version' => $number,
                'user_id' => $user->id,
                'disk' => $disk,
                'path' => $path,
                'original_filename' => $file->getClientOriginalName(),
                'extension' => $ext,
                'mime_type' => self::sniffMime($file),
                'size_bytes' => $file->getSize(),
                'checksum_sha256' => hash_file('sha256', $file->getRealPath()),
                'note' => $note ? Str::limit($note, 255, '') : null,
            ]);
            $asset->update(['current_version_id' => $version->id]);
            \App\Services\Media\MediaNaming::probe($version); // AM-006: measured metadata only
        } catch (Throwable $e) {
            Storage::disk($disk)->delete($path);
            throw $e;
        }

        return $version->setRelation('asset', $asset);
    }

    private function contextForFolder(ProjectFolder $folder, string $type): string
    {
        $root = $folder->trail()[0];

        return match ($root->code) {
            'SCR' => 'screenplay',
            'CHR' => 'character',
            'STB' => 'storyboard',
            'SHT' => $type === 'video' ? 'generated_video' : 'shot',
            'AUD' => 'audio',
            'FIN' => 'final',
            default => 'reference',
        };
    }

    /** Applies an allowed review transition; approving pins the current version. */
    public function changeStatus(Asset $asset, string $status, bool $force = false): void
    {
        abort_unless(array_key_exists($status, Asset::STATUSES) && ($force || $asset->canTransitionTo($status)), 422);
        $from = $asset->statusLabel();
        $asset->update([
            'status' => $status,
            'status_changed_at' => now(),
            'approved_version_id' => $status === 'approved' ? $asset->current_version_id : $asset->approved_version_id,
        ]);
        Activity::log($asset->project, 'asset.status', "{$asset->title}: {$from} → {$asset->statusLabel()}", $asset);
    }

    /** Permanently removes an asset and its files. Approved assets are protected. */
    public function delete(Asset $asset): void
    {
        abort_if($asset->status === 'approved', 422, 'Approved assets cannot be deleted.');
        $paths = $asset->versions()->get(['disk', 'path']);
        DB::transaction(function () use ($asset) {
            Activity::log($asset->project, 'asset.deleted', "Deleted {$asset->title}");
            $asset->delete();
        });
        foreach ($paths as $v) {
            Storage::disk($v->disk)->delete($v->path);
        }
        Storage::disk(config('cgstudio.disk'))->deleteDirectory("projects/{$asset->project_id}/assets/{$asset->id}");
    }
}
