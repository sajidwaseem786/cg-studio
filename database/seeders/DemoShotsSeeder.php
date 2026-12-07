<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\Shots\ShotDefaults;
use App\Services\Shots\ShotService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/**
 * Module 5 demo: shots for "Sequence 01 · Return" of The Last Harbour (Demo), reusing the
 * start/end frame images already in 04 Scenes & Shots. Safe to run more than once.
 *
 * php artisan db:seed --class=DemoShotsSeeder
 */
class DemoShotsSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::where('email', 'demo@cgstudio.test')->first();
        $project = $user?->projects()->where('title', DemoProductionSeeder::MAIN)->first();
        if (! $project || ! $project->storyboards()->exists()) {
            $this->command?->warn('Demo storyboard missing — run DemoStoryboardSeeder first.');

            return;
        }
        if ($project->shots()->exists()) {
            $this->command?->warn('Demo shots already exist — skipped.');

            return;
        }
        Auth::setUser($user);
        $svc = app(ShotService::class);
        $svc->importFromStoryboards($project, false);
        $shot = fn (string $sc, string $sh) => $project->shots()->where('scene_number', $sc)->where('shot_number', $sh)->first();
        $asset = fn (string $title) => $project->assets()->where('title', $title)->first();

        // Existing demo frames → shots
        foreach ([['1', '1', 'SH01 — start frame', 'SH01 — end frame'], ['1', '2', 'SH02 — start frame', 'SH02 — end frame'], ['2', '1', 'SH04 — start frame', null]] as [$sc, $sh, $start, $end]) {
            if (($s = $shot($sc, $sh)) && ($a = $asset($start))) {
                $svc->useLibraryFrame($s, 'start', $a);
            }
            if ($end && ($s = $shot($sc, $sh)) && ($a = $asset($end))) {
                $svc->useLibraryFrame($s->fresh(), 'end', $a);
            }
        }

        // SH01 — arrival: a slow custom push with a curve, measured calibration, golden-hour lighting.
        if ($s = $shot('1', '1')) {
            $svc->update($s, ['purpose' => 'Establish the location', 'subject' => 'Maya', 'lens_mm' => 24, 'director_notes' => 'Hold on the empty harbour for a beat before Maya enters frame left.']);
            $svc->saveCameraPath($s->fresh(), [
                'preset' => 'custom', 'subject' => ['x' => 0, 'y' => 0, 'h' => 1.7], 'notes' => 'Slow push that drifts right as Maya walks to the water.',
                'points' => [
                    ShotDefaults::point(-2.5, 8, 0, 1.8, 'linear'),
                    ShotDefaults::point(-1.0, 6.2, 2, 1.7),
                    ShotDefaults::point(0.6, 4.8, 4, 1.6, 'ease_out'),
                ],
            ]);
            $l = ShotDefaults::lightingPreset('golden');
            $l['background']['notes'] = 'Sun low over the water, harbour lights just coming on.';
            $svc->saveLighting($s->fresh(), $l);
            $svc->saveExposure($s->fresh(), ['subject_ire' => 58, 'background_ire' => 40, 'highlight_limit' => 97, 'notes' => 'Let the sun on the water clip slightly.']);
            $svc->saveCalibration($s->fresh(), ['lens_mm' => 26, 'camera_height_m' => 1.45, 'subject_distance_m' => 6.5, 'accuracy' => 'measured',
                'tolerance_m' => 0.1, 'sensor' => 'ff', 'notes' => 'Performance reference — walk: phone (26mm equivalent) on tripod, distance measured with tape.']);
            $svc->setStatus($s->fresh(), 'approved');
        }
        // SH02 — end frame still in review, so the shot stays in review.
        if ($s = $shot('1', '2')) {
            $svc->update($s, ['purpose' => 'Dialogue coverage', 'lens_mm' => 35]);
            $svc->setStatus($s->fresh(), 'under_review');
        }
        // SH03 — close-up reveal with a dolly-in preset and an exposure target for the face.
        if ($s = $shot('1', '3')) {
            $svc->update($s, ['purpose' => 'Reveal a detail', 'subject' => 'Maya, the letter', 'lens_mm' => 85]);
            $svc->saveCameraPath($s->fresh(), ShotDefaults::cameraPath('dolly_in', 1.6, 3));
            $svc->saveExposure($s->fresh(), ['subject_ire' => 60, 'background_ire' => 28, 'highlight_limit' => 95, 'notes' => '']);
        }

        $this->command?->info('Demo shots ready: '.$project->shots()->count().' shots for Sequence 01 · Return (SH01 approved with camera path, lighting and calibration).');
    }
}
