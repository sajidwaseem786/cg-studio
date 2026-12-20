<?php

namespace App\Services\Screenplay;

use App\Jobs\AnalyzeScreenplay;
use App\Models\Activity;
use App\Models\AnalysisScene;
use App\Models\Asset;
use App\Models\ScreenplayAnalysis;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ScreenplayAnalysisService
{
    public function __construct(private ScreenplayTextExtractor $extractor) {}

    public function start(Asset $asset, User $user, array $settings): ScreenplayAnalysis
    {
        $version = $asset->currentVersion;
        if (! $version || ! in_array(strtolower($version->extension), ScreenplayTextExtractor::SUPPORTED, true)) {
            throw new RuntimeException('Only PDF, DOCX, FDX, Fountain and TXT screenplays can be analysed.');
        }

        $analysis = ScreenplayAnalysis::create([
            'project_id' => $asset->project_id,
            'asset_id' => $asset->id,
            'asset_version_id' => $version->id,
            'user_id' => $user->id,
            'method' => 'rules',
            'settings' => $settings,
            'status' => 'queued',
            'progress_label' => 'Waiting for a background worker…',
        ]);
        Activity::log($asset->project, 'analysis.queued', "Screenplay analysis queued for {$asset->title} v{$version->version}", $asset);
        AnalyzeScreenplay::dispatch($analysis->id);

        return $analysis;
    }

    /** Runs the analysis (called by the queued job, or directly with "Run now"). */
    public function run(ScreenplayAnalysis $analysis): void
    {
        if (! in_array($analysis->status, ['queued', 'processing', 'failed'], true)) {
            return;
        }
        $step = fn (int $p, string $label) => $analysis->update(['progress' => $p, 'progress_label' => $label]);

        try {
            $analysis->update(['status' => 'processing', 'started_at' => now(), 'error' => null]);
            $step(10, 'Reading screenplay file…');
            $text = $this->extractor->extract($analysis->version);

            $step(40, 'Finding scenes, characters and dialogue…');
            $result = (new ScreenplayParser($analysis->settings ?? []))->parse($text);
            if (! $result['scenes']) {
                throw new RuntimeException('No scene headings were found (lines starting with INT. or EXT.). Check that this file is a screenplay in standard format.');
            }

            $step(70, 'Building production breakdown…');
            $this->persist($analysis, $result, $text);

            $analysis->update(['status' => 'ready', 'progress' => 100, 'progress_label' => 'Ready for review', 'finished_at' => now()]);
            Activity::log($analysis->project, 'analysis.ready',
                "Screenplay analysed: {$result['stats']['scenes']} scenes, {$result['stats']['characters']} characters, {$result['stats']['locations']} locations", $analysis->asset);
        } catch (Throwable $e) {
            if (! $e instanceof RuntimeException) {
                report($e);
            }
            $analysis->update([
                'status' => 'failed', 'progress' => 100, 'progress_label' => 'Failed', 'finished_at' => now(),
                'error' => Str::limit($e instanceof RuntimeException ? $e->getMessage() : 'Unexpected error while analysing. Please retry.', 500, ''),
            ]);
            Activity::log($analysis->project, 'analysis.failed', 'Screenplay analysis failed: '.Str::limit($analysis->error, 150), $analysis->asset);
        }
    }

    /** Stores a parsed breakdown (shared by file analysis and V1.41.2 screenplay import). */
    public function persist(ScreenplayAnalysis $analysis, array $result, string $text): void
    {
        DB::transaction(function () use ($analysis, $result, $text) {
            $this->clear($analysis);
            $sceneIds = [];
            foreach ($result['scenes'] as $i => $s) {
                $sceneIds[$i] = $analysis->scenes()->create([
                    'position' => $i + 1, 'number' => Str::limit($s['number'], 10, ''), 'heading' => Str::limit($s['heading'], 255, ''),
                    'setting' => $s['setting'], 'location' => Str::limit((string) $s['location'], 150, '') ?: null,
                    'time_of_day' => Str::limit((string) $s['time_of_day'], 40, '') ?: null, 'summary' => $s['summary'],
                    'characters' => $s['characters'], 'props' => $s['props'], 'line_start' => $s['line_start'], 'line_end' => $s['line_end'],
                    'dialogue_lines' => $s['dialogue_lines'], 'est_pages' => $s['est_pages'],
                ])->id;
            }
            foreach ($result['characters'] as $c) {
                $analysis->characters()->create([
                    'name' => Str::limit($c['name'], 100, ''), 'description' => $c['description'] ? Str::limit($c['description'], 500, '') : null,
                    'first_scene' => $c['scenes'][0] ?? null, 'scene_count' => count(array_unique($c['scenes'])), 'dialogue_lines' => $c['dialogue_lines'],
                ]);
            }
            foreach ($result['locations'] as $l) {
                $analysis->locations()->create(['name' => Str::limit($l['name'], 150, ''), 'setting' => $l['setting'], 'times' => $l['times'], 'scene_count' => count($l['scenes'])]);
            }
            foreach ($result['props'] as $p) {
                $analysis->props()->create(['name' => Str::limit($p['name'], 100, ''), 'scene_count' => count($p['scenes'])]);
            }
            foreach ($result['notes'] as $n) {
                $analysis->continuityNotes()->create([
                    'analysis_scene_id' => $n['scene'] !== null ? $sceneIds[$n['scene']] : null,
                    'category' => $n['category'], 'subject' => $n['subject'] ? Str::limit($n['subject'], 100, '') : null,
                    'note' => Str::limit($n['note'], 500, ''), 'source' => 'auto',
                ]);
            }
            $analysis->update(['script_text' => $text, 'title' => $result['title'] ? Str::limit($result['title'], 150, '') : null, 'stats' => $result['stats']]);
        });
    }

    private function clear(ScreenplayAnalysis $analysis): void
    {
        $analysis->continuityNotes()->delete();
        $analysis->scenes()->delete();
        $analysis->characters()->delete();
        $analysis->locations()->delete();
        $analysis->props()->delete();
    }

    /** Re-count characters, locations and props after manual corrections. */
    public function recount(ScreenplayAnalysis $analysis): void
    {
        $scenes = $analysis->scenes()->get();
        foreach ($analysis->characters()->get() as $c) {
            $in = $scenes->filter(fn (AnalysisScene $s) => in_array($c->name, $s->characters ?? [], true));
            $c->update(['scene_count' => $in->count(), 'first_scene' => $in->first()?->number]);
        }
        foreach ($analysis->props()->get() as $p) {
            $p->update(['scene_count' => $scenes->filter(fn ($s) => in_array($p->name, $s->props ?? [], true))->count()]);
        }
        $byLocation = $scenes->groupBy(fn ($s) => $s->location ?: 'UNKNOWN');
        foreach ($analysis->locations()->get() as $l) {
            $group = $byLocation->get($l->name, collect());
            $group->isEmpty() ? $l->delete() : $l->update([
                'scene_count' => $group->count(),
                'times' => $group->pluck('time_of_day')->filter()->unique()->values()->all(),
            ]);
        }
        foreach ($byLocation as $name => $group) {
            if (! $analysis->locations()->where('name', $name)->exists()) {
                $analysis->locations()->create(['name' => $name, 'setting' => $group->first()->setting, 'times' => $group->pluck('time_of_day')->filter()->unique()->values()->all(), 'scene_count' => $group->count()]);
            }
        }
        $analysis->update(['stats' => array_merge($analysis->stats ?? [], [
            'scenes' => $scenes->count(),
            'characters' => $analysis->characters()->where('included', true)->count(),
            'locations' => $analysis->locations()->count(),
            'props' => $analysis->props()->count(),
            'dialogue_lines' => $scenes->sum('dialogue_lines'),
            'est_pages' => $scenes->sum('est_pages'),
        ])]);
    }
}
