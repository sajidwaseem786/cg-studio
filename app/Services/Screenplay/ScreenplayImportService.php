<?php

namespace App\Services\Screenplay;

use App\Models\Activity;
use App\Models\Character;
use App\Models\Environment;
use App\Models\Project;
use App\Models\Prop;
use App\Models\ScreenplayAnalysis;
use App\Models\ScreenplayImport;
use App\Models\Shot;
use App\Models\Storyboard;
use App\Models\StoryboardPanel;
use App\Models\User;
use App\Services\AssetService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * V1.41.2 AM-025 / AM-027: deterministic screenplay import (free) with an editable preview, duplicate detection by
 * content hash and normalized hash, versioned re-imports, and dependency-protected removal (never cascades).
 * Committing creates the original text as a project asset plus a screenplay analysis in "Ready for review", so the
 * existing review / correct / approve workspace stays the single place where a breakdown is approved.
 */
class ScreenplayImportService
{
    public function __construct(private ScreenplayRecognizer $recognizer, private ScreenplayAnalysisService $analyses, private AssetService $assets) {}

    public static function normalize(string $text): string
    {
        $t = mb_strtolower(str_replace(["\r\n", "\r"], "\n", $text));
        $t = preg_replace('/[*_#>`]+/', '', $t);           // Markdown decoration does not make a different screenplay

        return trim(preg_replace('/\s+/u', ' ', $t));
    }

    /** Recognize and store a preview (nothing is created in the project yet). */
    public function preview(Project $project, User $user, string $text, string $format = 'auto', ?string $source = null): ScreenplayImport
    {
        abort_unless($user->can('update', $project), 403);
        if (trim($text) === '') {
            throw new RuntimeException('Paste or upload a screenplay first.');
        }
        $parsed = $this->recognizer->recognize($text, $format);
        $hash = hash('sha256', $text);
        $norm = hash('sha256', self::normalize($text));
        $dup = ScreenplayImport::where('project_id', $project->id)->whereIn('status', ['committed', 'removed'])
            ->where(fn ($q) => $q->where('content_hash', $hash)->orWhere('normalized_hash', $norm))->latest('id')->first();
        if (! $dup) {   // also compare with screenplays analysed from uploaded files
            $match = $project->analyses()->whereNotNull('script_text')->get(['id', 'script_text'])
                ->first(fn ($a) => hash('sha256', self::normalize($a->script_text)) === $norm);
            if ($match) {
                $parsed['duplicate_analysis_id'] = $match->id;
            }
        }
        $same = $source ? ScreenplayImport::where('project_id', $project->id)->where('source_name', $source)->where('status', 'committed')->max('version') : null;
        ScreenplayImport::where('project_id', $project->id)->where('user_id', $user->id)->where('status', 'preview')->update(['status' => 'cancelled']);

        return ScreenplayImport::create([
            'project_id' => $project->id, 'user_id' => $user->id, 'source_name' => $source ? Str::limit($source, 180, '') : null,
            'format' => $parsed['format'], 'detected_format' => $parsed['detected'], 'content_hash' => $hash, 'normalized_hash' => $norm,
            'original_text' => $text, 'parsed' => $parsed, 'version' => ($same ?? 0) + 1, 'duplicate_of_id' => $dup?->id, 'status' => 'preview',
        ]);
    }

    public function isDuplicate(ScreenplayImport $i): bool
    {
        return $i->duplicate_of_id !== null || ! empty($i->parsed['duplicate_analysis_id']);
    }

    /**
     * Commit a preview. $exclude = ['characters' => [names], 'props' => [names], 'locations' => [names]] removes items
     * the person unticked in the preview. A duplicate needs $asNewVersion = true (else it is refused).
     */
    public function commit(ScreenplayImport $import, User $user, array $exclude = [], bool $asNewVersion = false): ScreenplayAnalysis
    {
        abort_unless($user->can('update', $import->project), 403);
        if ($import->status !== 'preview') {
            throw new RuntimeException('This import preview is no longer open.');
        }
        if ($this->isDuplicate($import) && ! $asNewVersion) {
            throw new RuntimeException('This screenplay is already in the project. View the existing one, or import it as a new version.');
        }
        $parsed = $import->parsed;
        if (! $parsed['scenes']) {
            throw new RuntimeException('No scenes were recognised, so nothing can be imported. Correct the text or read the formatting guide.');
        }
        foreach (['characters', 'props', 'locations'] as $k) {
            foreach ($exclude[$k] ?? [] as $name) {
                $parsed[$k] = array_filter($parsed[$k], fn ($v, $key) => ($v['name'] ?? $key) !== $name, ARRAY_FILTER_USE_BOTH);
            }
        }
        if ($this->isDuplicate($import)) {
            $import->version = max($import->version, (int) ScreenplayImport::where('project_id', $import->project_id)
                ->where('normalized_hash', $import->normalized_hash)->where('status', 'committed')->max('version') + 1);
        }

        return DB::transaction(function () use ($import, $user, $parsed) {
            $project = $import->project;
            $name = Str::slug($parsed['title'] ?: ($import->source_name ? pathinfo($import->source_name, PATHINFO_FILENAME) : 'screenplay')) ?: 'screenplay';
            $tmp = tempnam(sys_get_temp_dir(), 'cgsp');
            file_put_contents($tmp, $import->original_text);   // the original text, unchanged
            $file = new UploadedFile($tmp, "{$name}-import-v{$import->version}.txt", 'text/plain', null, true);
            if ($err = $this->assets->validate($file, $user)) {
                @unlink($tmp);
                throw new RuntimeException($err);
            }
            $asset = $this->assets->createFromUpload($project, $this->assets->folderForType($project, 'document'), $file, $user);
            $asset->update(['context' => 'screenplay', 'description' => 'Imported screenplay ('.ScreenplayRecognizer::FORMATS[$import->format].')']);
            @unlink($tmp);

            $analysis = ScreenplayAnalysis::create([
                'project_id' => $project->id, 'asset_id' => $asset->id, 'asset_version_id' => $asset->current_version_id, 'user_id' => $user->id,
                'method' => 'import', 'settings' => ['format' => $import->format], 'status' => 'processing', 'progress' => 70, 'started_at' => now(),
            ]);
            $parsed['characters'] = array_values($parsed['characters']);
            $this->analyses->persist($analysis, $parsed, $import->original_text);
            $analysis->update(['status' => 'ready', 'progress' => 100, 'progress_label' => 'Ready for review', 'finished_at' => now()]);
            $import->update(['status' => 'committed', 'screenplay_analysis_id' => $analysis->id, 'asset_id' => $asset->id, 'version' => $import->version]);
            Activity::log($project, 'screenplay.imported', "Screenplay imported ({$import->format}, v{$import->version}): {$parsed['stats']['scenes']} scenes", $asset);

            return $analysis;
        });
    }

    public function cancel(ScreenplayImport $import): void
    {
        if ($import->status === 'preview') {
            $import->update(['status' => 'cancelled']);
        }
    }

    /** What production work depends on an imported screenplay (AM-027). */
    public function dependencies(ScreenplayImport $import): array
    {
        $a = $import->analysis;
        if (! $a) {
            return [];
        }
        $sceneIds = $a->scenes()->pluck('id');
        $charIds = $a->characters()->pluck('id');
        $characters = Character::whereIn('analysis_character_id', $charIds)->get();
        $shots = Shot::whereIn('analysis_scene_id', $sceneIds)->get();
        $deps = [
            'Approved breakdown' => $a->status === 'approved' ? 1 : 0,
            'Shots' => $shots->count(),
            'Director Vision instructions' => $shots->filter(fn ($s) => filled($s->director_notes) || filled($s->camera_path))->count(),
            'Dialogue in shots' => $shots->filter(fn ($s) => filled($s->dialogue))->count(),
            'Characters' => $characters->count(),
            'Approved character versions' => $characters->where('status', 'approved')->count(),
            'Storyboards' => Storyboard::where('screenplay_analysis_id', $a->id)->count() + StoryboardPanel::whereIn('analysis_scene_id', $sceneIds)->count(),
            'Environments' => Environment::whereIn('analysis_location_id', $a->locations()->pluck('id'))->count(),
            'Props' => Prop::whereIn('analysis_prop_id', $a->props()->pluck('id'))->count(),
            'Generated assets' => $shots->filter(fn ($s) => $s->start_frame_asset_id || $s->end_frame_asset_id || $s->video_asset_id)->count(),
            'Production assignments' => DB::table('project_assignments')->where('project_id', $import->project_id)
                ->whereIn('scope', $sceneIds->map(fn ($id) => 'scene:'.$id))->count(),
        ];

        return array_filter($deps);
    }

    /** Remove a duplicate import. Refused while anything depends on it; nothing is cascade-deleted. */
    public function remove(ScreenplayImport $import, User $user, bool $confirmed): void
    {
        abort_unless($user->can('update', $import->project), 403);
        if (! $confirmed) {
            throw new RuntimeException('Confirm the removal first.');
        }
        if ($deps = $this->dependencies($import)) {
            throw new RuntimeException('This screenplay cannot be removed: production work depends on it ('
                .collect($deps)->map(fn ($n, $k) => "{$k}: {$n}")->implode(', ').').');
        }
        DB::transaction(function () use ($import) {
            $import->analysis?->update(['status' => 'superseded']);
            $import->update(['status' => 'removed', 'removed_at' => now()]);
        });
        Activity::log($import->project, 'screenplay.import_removed', "Screenplay import v{$import->version} removed (restorable)");
    }

    public function restore(ScreenplayImport $import, User $user): void
    {
        abort_unless($user->can('update', $import->project), 403);
        if ($import->status !== 'removed') {
            throw new RuntimeException('Only a removed import can be restored.');
        }
        $import->analysis?->update(['status' => 'ready']);
        $import->update(['status' => 'committed', 'removed_at' => null]);
        Activity::log($import->project, 'screenplay.import_restored', "Screenplay import v{$import->version} restored");
    }
}
