<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\Storyboards\StoryboardService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/**
 * Module 4 demo: "Sequence 01 · Return" for The Last Harbour (Demo), reusing the
 * storyboard drawings already in 03 Storyboards. Safe to run more than once.
 *
 * php artisan db:seed --class=DemoStoryboardSeeder
 */
class DemoStoryboardSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::where('email', 'demo@cgstudio.test')->first();
        $project = $user?->projects()->where('title', DemoProductionSeeder::MAIN)->first();
        if (! $project || ! $project->approvedAnalysis) {
            $this->command?->warn('Demo project or approved breakdown missing — run DemoProductionSeeder and DemoCharactersSeeder first.');

            return;
        }
        if ($project->storyboards()->exists()) {
            $this->command?->warn('Demo storyboard already exists — skipped.');

            return;
        }
        Auth::setUser($user);
        $svc = app(StoryboardService::class);
        $board = $svc->createFromBreakdown($project, 'Sequence 01 · Return', null, false);
        $board->update(['description' => 'Maya returns to the harbour and confronts the past with Eli.']);
        $scenes = $project->approvedAnalysis->scenes()->get()->keyBy('number');
        $image = fn (string $title) => $project->assets()->where('title', 'like', $title.'%')->first();

        $plan = [
            ['1', '1', 'ws', 'eye', 'dolly_in', 'Maya steps off the last bus and walks toward the water. Gulls overhead.', ['MAYA'], 4, 'Storyboard SH01', 'approved'],
            ['1', '2', 'ms', 'eye', 'pan', 'Maya turns toward the water; Eli looks up from coiling rope.', ['MAYA', 'ELI'], 5, 'Storyboard SH02', 'approved'],
            ['1', '3', 'cu', 'high', 'dolly_in', 'Maya lowers her gaze to the folded letter.', ['MAYA'], 3, 'Storyboard SH03', 'under_review'],
            ['1', '4', 'mcu', 'eye', 'static', 'Eli, quietly: “Except us.”', ['ELI'], 3, null, 'draft'],
            ['2', '1', 'two', 'eye', 'static', 'Maya and Eli at the café table; two cups of tea go cold.', ['MAYA', 'ELI'], 4, null, 'draft'],
            ['2', '2', 'insert', 'overhead', 'static', 'Eli places the letter flat on the table and smooths it.', [], 2, 'Storyboard SH04', 'under_review'],
        ];
        foreach ($plan as $i => [$sceneNo, $shot, $framing, $angle, $move, $action, $chars, $secs, $img, $status]) {
            $scene = $scenes->get($sceneNo);
            $panel = $board->panels()->create([
                'project_id' => $project->id, 'analysis_scene_id' => $scene?->id, 'scene_number' => $sceneNo, 'shot_number' => $shot, 'position' => $i + 1,
                'framing' => $framing, 'angle' => $angle, 'movement' => $move, 'action' => $action, 'characters' => $chars,
                'location' => $scene?->location, 'time_of_day' => $scene?->time_of_day, 'duration_seconds' => $secs,
                'dialogue' => str_contains($action, '“') ? 'ELI: Except us.' : null,
            ]);
            if ($img && ($asset = $image($img))) {
                $asset->update(['scene_ref' => $panel->sceneCode(), 'shot_ref' => $panel->shotCode()]);
                $svc->useLibraryImage($panel, $asset);
            } else {
                $svc->quickSketch($panel, $user);
            }
            if ($status !== 'draft') {
                $svc->setStatus($panel->fresh(), $status);
            }
        }
        $this->command?->info('Demo storyboard ready: Sequence 01 · Return (6 panels: 2 approved, 2 in review, 2 draft sketches).');
    }
}
