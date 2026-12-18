<?php

namespace App\Services\Media;

use App\Models\Activity;
use App\Models\Asset;
use App\Models\AssetLink;
use App\Models\AssetVersion;
use App\Models\Project;
use App\Models\ProjectFolder;
use App\Models\QuickCreation;
use App\Models\ResolveExport;
use App\Models\TransferEvent;
use App\Models\User;
use App\Services\AssetService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * V1.41 AM-007 / AM-014: explicit transfer between the personal Quick Creation environment and projects, and
 * Universal Import to Project. Copy is the default; a move happens only after the destination copy succeeded and
 * the source passed the dependency check (never an approved, delivered or linked asset). Transfers are free,
 * never generate, never sync automatically, keep the origin metadata, and the destination copy needs its own
 * approval (it starts as a draft). Every attempt is recorded as a TransferEvent.
 */
class TransferService
{
    public function __construct(private AssetService $assets, private MediaNaming $naming) {}

    /** Environments the user may write to: their personal Quick Creation space and their own film projects. */
    public static function destinations(User $user)
    {
        return Project::where('user_id', $user->id)->where('kind', '!=', 'quick')->whereNull('deleted_at')->orderBy('title')->get()
            ->prepend(Project::quickFor($user));
    }

    public static function label(Project $p): string
    {
        return $p->isQuick() ? 'Quick Creation (personal)' : 'Project · '.$p->title;
    }

    /** Why the source may not be removed (null = a move is allowed). */
    public function dependencies(Asset $a): ?string
    {
        return match (true) {
            $a->approved_version_id !== null || $a->status === 'approved' => 'it has an approved version (protected)',
            ResolveExport::where('project_id', $a->project_id)->where('status', 'ready')->get()->contains(fn ($e) => in_array($a->id, (array) ($e->report['asset_ids'] ?? []), true)) => 'it was delivered in an export',
            AssetLink::where('asset_id', $a->id)->orWhere('linked_asset_id', $a->id)->exists() => 'other assets are linked to it',
            QuickCreation::where('asset_id', $a->id)->whereIn('status', ['generating'])->exists() => 'a generation is still running',
            default => null,
        };
    }

    /**
     * Copies (or moves) assets into $dest. Returns per-asset results [['asset' => id, 'ok' => bool, 'message' => ..., 'target' => ?id]].
     *
     * @param  int[]  $assetIds
     */
    public function transfer(User $user, array $assetIds, Project $dest, string $mode = 'copy', array $assign = []): array
    {
        $mode = $mode === 'move' ? 'move' : 'copy';
        $this->authorizeDestination($user, $dest);
        $out = [];
        foreach (array_unique(array_map('intval', $assetIds)) as $id) {
            $src = Asset::with('project', 'currentVersion', 'approvedVersion')->find($id);
            try {
                if (! $src || ! $this->canRead($user, $src->project)) {
                    throw new RuntimeException('Not found.'); // never reveal media of environments the user cannot open
                }
                if ($src->project_id === $dest->id) {
                    throw new RuntimeException('It is already in '.self::label($dest).'.');
                }
                if ($mode === 'move' && ($why = $this->dependencies($src))) {
                    throw new RuntimeException("It cannot be moved because {$why}. Copy it instead.");
                }
                $copy = $this->copyInto($user, $src, $dest, $assign, $mode);
                if ($mode === 'move') {
                    QuickCreation::where('asset_id', $src->id)->delete();
                    $this->assets->delete($src);
                }
                $this->event($user, $src, $copy, $dest, $mode, 'done', null);
                $out[] = ['asset' => $id, 'ok' => true, 'target' => $copy->id, 'message' => ($mode === 'move' ? 'Moved' : 'Copied').' to '.self::label($dest).' as '.MediaNaming::display($copy)];
            } catch (RuntimeException $e) {
                if ($src) {
                    $this->event($user, $src, null, $dest, $mode, 'refused', $e->getMessage());
                }
                $out[] = ['asset' => $id, 'ok' => false, 'target' => null, 'message' => ($src?->title ?? "#{$id}").': '.$e->getMessage().($mode === 'move' ? ' The source was kept.' : '')];
            }
        }

        return $out;
    }

    /** Import a local file into a project or the personal space (free; 128 MB, type, quota and duplicate checks). */
    public function importUpload(User $user, UploadedFile $file, Project $dest, array $assign = []): Asset
    {
        $this->authorizeDestination($user, $dest);
        if ($error = $this->assets->validate($file, $user)) {
            throw new RuntimeException($error);
        }
        $sum = hash_file('sha256', $file->getRealPath());
        if ($this->duplicate($dest, $sum)) {
            throw new RuntimeException('“'.$file->getClientOriginalName().'” is already in '.self::label($dest).' (same file). Nothing was imported.');
        }
        $folder = $this->folder($dest, AssetService::detectType($file) ?? 'image', $assign);
        $asset = $this->assets->createFromUpload($dest, $folder, $file, $user);
        $asset->update(array_filter(['origin' => ['source' => 'local', 'original_filename' => $file->getClientOriginalName(), 'imported_at' => now()->toIso8601String()]]
            + $this->refs($dest, $assign)));
        if ($dest->isQuick()) {
            $type = $asset->type;
            QuickCreation::create(['user_id' => $user->id, 'project_id' => $dest->id, 'kind' => in_array($type, ['image', 'video'], true) ? $type : 'audio',
                'title' => $asset->title, 'status' => 'uploaded', 'asset_id' => $asset->id, 'data' => ['source' => 'import', 'media' => $type]]);
        }
        $this->event($user, null, $asset, $dest, 'import', 'done', 'Local file '.$file->getClientOriginalName());

        return $asset;
    }

    private function copyInto(User $user, Asset $src, Project $dest, array $assign, string $mode): Asset
    {
        $v = $src->approvedVersion ?? $src->currentVersion;
        if (! $v) {
            throw new RuntimeException('It has no file.');
        }
        if ($this->duplicate($dest, (string) $v->checksum_sha256)) {
            throw new RuntimeException('The same file is already in '.self::label($dest).'.');
        }
        if ($user->storageUsedBytes() + (int) $v->size_bytes > $user->storageLimitBytes()) {
            throw new RuntimeException('Not enough storage left in the destination.');
        }
        $disk = Storage::disk($v->disk);
        if (! $disk->exists($v->path)) {
            throw new RuntimeException('The source file is missing.');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'cgx');
        file_put_contents($tmp, $disk->get($v->path));
        try {
            $file = new UploadedFile($tmp, $v->original_filename ?: (Str::slug($src->title).'.'.$v->extension), $v->mime_type, null, true);
            $copy = $this->assets->createFromUpload($dest, $this->folder($dest, $src->type, $assign), $file, $user);
        } finally {
            @unlink($tmp);
        }
        $copy->update(array_filter([
            'title' => $src->title, 'description' => $src->description, 'tags' => $src->tags, 'rating' => $src->rating,
            'origin' => ['source' => $src->project?->isQuick() ? 'personal' : 'project', 'project_id' => $src->project_id, 'asset_id' => $src->id,
                'version' => $v->version, 'name' => MediaNaming::display($src, $v), 'original_filename' => $v->original_filename, 'mode' => $mode,
                'provenance' => $v->provenance, 'transferred_at' => now()->toIso8601String()],
        ] + $this->refs($dest, $assign), fn ($x) => $x !== null));
        if ($copy->currentVersion && $v->provenance) {
            $copy->currentVersion->forceFill(['provenance' => $v->provenance])->saveQuietly();
        }
        if ($dest->isQuick()) {
            QuickCreation::create(['user_id' => $user->id, 'project_id' => $dest->id, 'kind' => in_array($src->type, ['image', 'video'], true) ? $src->type : 'audio',
                'title' => mb_substr($src->title, 0, 150), 'status' => 'uploaded', 'asset_id' => $copy->id, 'data' => ['source' => 'transfer', 'media' => $src->type, 'origin_asset' => $src->id]]);
        }
        Activity::log($dest, 'asset.transfer', ($mode === 'move' ? 'Moved' : 'Copied').' “'.$src->title.'” from '.self::label($src->project).' (free)', $copy);

        return $copy;
    }

    private function duplicate(Project $dest, string $sum): bool
    {
        return $sum !== '' && AssetVersion::whereIn('asset_id', Asset::where('project_id', $dest->id)->select('id'))->where('checksum_sha256', $sum)->exists();
    }

    private function folder(Project $dest, string $type, array $assign): ProjectFolder
    {
        if (! empty($assign['folder_id']) && ($f = $dest->folders()->whereKey((int) $assign['folder_id'])->first())) {
            return $f;
        }

        return $this->assets->folderForType($dest, $type);
    }

    /** Assignment to a shot of the destination project (scene / shot reference). */
    private function refs(Project $dest, array $assign): array
    {
        if (! $dest->isQuick() && ! empty($assign['shot_id']) && ($shot = $dest->shots()->whereKey((int) $assign['shot_id'])->first())) {
            return ['scene_ref' => $shot->sceneCode(), 'shot_ref' => $shot->shotCode()];
        }

        return [];
    }

    private function canRead(User $user, ?Project $p): bool
    {
        return $p && ($p->user_id === $user->id || (! $p->isQuick() && $user->can('view', $p)));
    }

    private function authorizeDestination(User $user, Project $dest): void
    {
        if ($dest->isQuick() ? $dest->user_id !== $user->id : ! $user->can('update', $dest)) {
            throw new RuntimeException('You cannot add media to this destination.');
        }
    }

    private function event(User $user, ?Asset $src, ?Asset $target, Project $dest, string $mode, string $status, ?string $detail): void
    {
        TransferEvent::create(['user_id' => $user->id, 'source_asset_id' => $src?->id, 'target_asset_id' => $target?->id, 'from_project_id' => $src?->project_id,
            'to_project_id' => $dest->id, 'mode' => $mode, 'status' => $status, 'detail' => $detail ? mb_substr($detail, 0, 500) : null]);
    }
}
