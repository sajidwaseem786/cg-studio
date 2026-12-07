<?php

namespace Database\Seeders;

use App\Models\ScreenplayAnalysis;
use App\Models\User;
use App\Services\AssetService;
use App\Services\Characters\CharacterService;
use App\Services\Generation\GenerationService;
use App\Services\Screenplay\AnalysisApprovalService;
use App\Services\Screenplay\ScreenplayAnalysisService;
use App\Services\Shots\ShotDefaults;
use App\Services\Shots\ShotService;
use App\Services\Storyboards\StoryboardService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;

/**
 * End-to-end demo for "Salt & Smoke (Demo)" (9:16 comedy): screenplay → approved breakdown →
 * characters (looks, placeholder portraits, voices) → approved storyboard → shots with camera,
 * lighting, exposure and calibration → per-character dialogue tracks. No AI calls (free).
 *
 * SC01/SH02 is fully ready for video (placeholder frames approved). SC01/SH01 is left without
 * frames on purpose: it is the shot used for the complete AI walk-through (AI portraits →
 * AI start/end frames → AI video → AI dialogue). Safe to run more than once.
 *
 * php artisan db:seed --class=DemoSaltSmokeSeeder
 */
class DemoSaltSmokeSeeder extends Seeder
{
    public const TITLE = 'Salt & Smoke (Demo)';

    public const SCRIPT = <<<'FOUNTAIN'
Title: Salt & Smoke
Credit: Demo short (vertical 9:16)

EXT. SMOKEHOUSE PIER - MORNING

Thin fog over grey water. NINA (40s), sleeves rolled, flour on her apron, drags a CRATE OF HERRING along the planks toward a crooked wooden smokehouse. A fat SEAGULL watches her from the roof.

NINA
Not today, bird.

OTTO (60s), her uncle, leans in the smokehouse doorway with a chipped MUG of coffee, enjoying the show.

OTTO
He's been waiting since dawn.

NINA
So have I.

INT. SMOKEHOUSE - CONTINUOUS

Smoke curls through slatted light. Nina hangs the herring on the iron rails, one by one. Behind her, the seagull lands on the windowsill and steps inside.

OTTO
Told you. He's family now.

Nina turns. The seagull holds her stare. She sighs and tosses it the smallest fish.
FOUNTAIN;

    public function run(): void
    {
        $user = User::where('email', 'demo@cgstudio.test')->first();
        $project = $user?->projects()->where('title', self::TITLE)->first();
        if (! $project) {
            $this->command?->warn(self::TITLE.' not found — run DemoProductionSeeder first.');

            return;
        }
        if ($project->storyboards()->exists() || $project->shots()->exists()) {
            $this->command?->warn(self::TITLE.' already has storyboards / shots — skipped.');

            return;
        }
        Auth::setUser($user);
        $tmp = storage_path('app/demo-tmp-'.uniqid());
        $media = new DemoMedia($tmp);
        $file = fn (string $path, string $name) => new UploadedFile($path, $name, null, null, true);

        try {
            // 1 · Screenplay → rule-based breakdown → approved.
            if (! $project->approvedAnalysis) {
                $script = app(AssetService::class)->createFromUpload($project, $project->folders()->whereNull('parent_id')->where('code', 'SCR')->firstOrFail(),
                    $file($media->text('salt-smoke.fountain', self::SCRIPT), 'Salt & Smoke - Draft 1.fountain'), $user);
                $script->update(['title' => 'Salt & Smoke — Draft 1', 'tags' => ['screenplay']]);
                $analysis = ScreenplayAnalysis::create([
                    'project_id' => $project->id, 'asset_id' => $script->id, 'asset_version_id' => $script->current_version_id,
                    'user_id' => $user->id, 'method' => 'rules', 'status' => 'queued',
                    'settings' => ['numbering' => 'script', 'caps_props' => true, 'keyword_props' => true, 'continuity' => true],
                ]);
                app(ScreenplayAnalysisService::class)->run($analysis);
                app(AnalysisApprovalService::class)->approve($analysis->fresh(), $user);
                $project->unsetRelation('approvedAnalysis');
                $project->refresh();
            }

            // 2 · Characters with an approved look, a placeholder portrait and a default voice.
            $cs = app(CharacterService::class);
            $cs->importFromAnalysis($project);
            $profiles = [
                'Nina' => ['40s', 'Stubborn, quick, secretly soft-hearted. Runs the family smokehouse.', 'Strong arms, dark curly hair tied up, freckles, ruddy cheeks.',
                    'Rolled-up denim shirt, flour-dusted canvas apron, rubber boots.', ['skin' => '#e0b394', 'coat' => '#5b6f86', 'hair' => '#2a1a12'], ['Wise_Woman', 'neutral']],
                'Otto' => ['60s', 'Easy-going uncle who finds everything funny, especially Nina losing to a seagull.', 'Round face, white stubble, bushy eyebrows, flat cap.',
                    'Thick fisherman’s sweater, flat cap, chipped coffee mug.', ['skin' => '#d7a88a', 'coat' => '#7a5a3a', 'hair' => '#d8d4cc'], ['Patient_Man', 'happy']],
            ];
            foreach ($profiles as $name => [$age, $personality, $appearance, $wardrobe, $look, [$voice, $emotion]]) {
                $c = $project->characters()->where('name', $name)->first();
                if (! $c) {
                    continue;
                }
                $c->update(['age_range' => $age, 'personality' => $personality, 'appearance' => $appearance]);
                $default = $c->looks()->where('is_default', true)->first();
                $default->update(['name' => 'Smokehouse work', 'wardrobe' => $wardrobe]);
                if (! $c->references()->exists()) {
                    $cs->upload($c, $file($media->image(strtolower($name).'.png', 'portrait', "{$name} · placeholder portrait", $look + ['longHair' => $name === 'Nina']), "{$name} - portrait.png"),
                        'portrait_front', $default, false, $user);
                    $cs->approveLook($default->fresh(), $user);
                    $cs->setStatus($c->fresh(), 'approved', $user);
                }
                app(GenerationService::class)->setCharacterVoice($c->fresh(), ['model' => 'fal-ai/minimax/speech-02-hd', 'voice_id' => $voice, 'speed' => 1, 'pitch' => 0, 'emotion' => $emotion]);
            }

            // 3 · Storyboard: three panels (quick sketches), all approved.
            $sb = app(StoryboardService::class);
            $board = $sb->createFromBreakdown($project, 'Sequence 01 · The Bird', null, false);
            $board->update(['description' => 'Nina versus the seagull, and the seagull wins.']);
            $scenes = $project->approvedAnalysis->scenes()->get()->keyBy('number');
            $plan = [
                ['1', '1', 'ws', 'eye', 'dolly_in', 'Nina drags a crate of herring along the foggy pier toward the crooked smokehouse; a fat seagull watches from the roof.', ['NINA'], 5, 'NINA: Not today, bird.'],
                ['1', '2', 'mcu', 'eye', 'static', 'Otto leans in the smokehouse doorway with a chipped mug of coffee, grinning at Nina.', ['OTTO', 'NINA'], 4, "OTTO: He's been waiting since dawn.\nNINA: So have I."],
                ['2', '1', 'ms', 'eye', 'pan', 'Inside the smoky smokehouse Nina hangs herring on the rails; the seagull lands on the windowsill behind her and steps inside.', ['NINA', 'OTTO'], 5, "OTTO: Told you. He's family now."],
            ];
            foreach ($plan as $i => [$sceneNo, $shotNo, $framing, $angle, $move, $action, $chars, $secs, $dialogue]) {
                $scene = $scenes->get($sceneNo);
                $panel = $board->panels()->create([
                    'project_id' => $project->id, 'analysis_scene_id' => $scene?->id, 'scene_number' => $sceneNo, 'shot_number' => $shotNo, 'position' => $i + 1,
                    'framing' => $framing, 'angle' => $angle, 'movement' => $move, 'action' => $action, 'characters' => $chars,
                    'location' => $scene?->location, 'time_of_day' => $scene?->time_of_day, 'duration_seconds' => $secs, 'dialogue' => $dialogue,
                ]);
                $sb->quickSketch($panel, $user);
                $sb->setStatus($panel->fresh(), 'approved');
            }
            $sb->approveBoard($board->fresh(), $user);

            // 4 · Shots from the approved storyboard, with cinematography.
            $ss = app(ShotService::class);
            $ss->importFromStoryboards($project);
            $shot = fn (string $sc, string $sh) => $project->shots()->where('scene_number', $sc)->where('shot_number', $sh)->first();

            if ($s = $shot('1', '1')) {   // the AI walk-through shot: everything planned, frames still to make
                $ss->update($s, ['purpose' => 'Establish the location', 'subject' => 'Nina', 'lens_mm' => 24,
                    'director_notes' => 'Comic timing: the seagull should be visible on the roof the whole time. Fog, cold morning light.']);
                $ss->saveCameraPath($s->fresh(), ShotDefaults::cameraPath('dolly_in', 6, 5) + ['notes' => 'Slow push toward Nina as she drags the crate.']);
                $ss->saveLighting($s->fresh(), ShotDefaults::lightingPreset('overcast'));
                $ss->saveExposure($s->fresh(), ['subject_ire' => 55, 'background_ire' => 45, 'highlight_limit' => 95, 'notes' => 'Keep detail in the fog.']);
                $ss->saveCalibration($s->fresh(), ['lens_mm' => 24, 'camera_height_m' => 1.5, 'subject_distance_m' => 6, 'accuracy' => 'estimated',
                    'tolerance_m' => 0.5, 'sensor' => 'ff', 'notes' => 'Planned values (no on-set measurement yet).']);
            }
            if ($s = $shot('1', '2')) {   // ready for video with placeholder frames (free)
                $ss->update($s, ['purpose' => 'Dialogue coverage', 'subject' => 'Otto', 'lens_mm' => 50]);
                $ss->saveLighting($s->fresh(), ShotDefaults::lightingPreset('overcast'));
                foreach (['start' => 'Otto in the doorway, grinning', 'end' => 'Otto raises his mug'] as $which => $label) {
                    $ss->setFrame($s->fresh(), $which, $file($media->image("sh02-{$which}.png", 'frame', "SC01 / SH02 · {$label}"), "SC01-SH02-{$which}.png"), $user, 'Placeholder frame (demo)');
                    $ss->setFrameStatus($s->fresh(), $which, 'approved');
                }
                $ss->setStatus($s->fresh(), 'approved');
            }
            if ($s = $shot('2', '1')) {
                $ss->update($s, ['purpose' => 'Show the action', 'subject' => 'Nina, the seagull', 'lens_mm' => 35]);
                $ss->saveLighting($s->fresh(), ShotDefaults::lightingPreset('night_practical'));
            }

            // 5 · One independent dialogue track per character, filled from "NAME: line".
            $gs = app(GenerationService::class);
            foreach ($project->shots()->get() as $s) {
                $gs->syncTracks($s);
            }
            if (($s = $shot('1', '2')) && ($t = $s->audioTracks()->where('character_name', 'NINA')->first())) {
                $t->update(['offset_seconds' => 2.4]); // Nina answers after Otto
            }
        } finally {
            File::deleteDirectory($tmp);
        }

        $this->command?->info(self::TITLE.': screenplay, 2 characters, storyboard (3 panels), 3 shots, dialogue tracks ready. SC01/SH02 is ready for video.');
    }
}
