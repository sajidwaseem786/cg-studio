<?php

namespace Database\Seeders;

use App\Models\Asset;
use App\Models\User;
use App\Services\Generation\GenerationService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * Module 6 demo: character voices, a video take for SC01/SH01, per-character dialogue tracks
 * for SC01/SH02 and a recorded performance — all from demo files already in the project
 * (no AI calls). Safe to run more than once.
 *
 * php artisan db:seed --class=DemoGenerationSeeder
 */
class DemoGenerationSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::where('email', 'demo@cgstudio.test')->first();
        $project = $user?->projects()->where('title', DemoProductionSeeder::MAIN)->first();
        if (! $project || ! $project->shots()->exists()) {
            $this->command?->warn('Demo shots missing — run DemoShotsSeeder first.');

            return;
        }
        if ($project->shots()->whereNotNull('video_asset_id')->exists()) {
            $this->command?->warn('Demo generation data already exists — skipped.');

            return;
        }
        Auth::setUser($user);
        $svc = app(GenerationService::class);
        $shot = fn (string $sc, string $sh) => $project->shots()->where('scene_number', $sc)->where('shot_number', $sh)->first();
        $file = function (string $title) use ($project): ?UploadedFile {
            $v = $project->assets()->where('title', $title)->first()?->currentVersion;
            if (! $v) {
                return null;
            }
            $tmp = tempnam(sys_get_temp_dir(), 'demo');
            file_put_contents($tmp, Storage::disk($v->disk)->get($v->path));

            return new UploadedFile($tmp, $v->original_filename, $v->mime_type, null, true);
        };

        $minimax = 'fal-ai/minimax/speech-02-hd';
        foreach (['Maya' => ['Calm_Woman', 'sad'], 'Eli' => ['Determined_Man', 'neutral'], 'Harbour Master' => ['Deep_Voice_Man', null]] as $name => [$voice, $emotion]) {
            if ($c = $project->characters()->where('name', $name)->first()) {
                $svc->setCharacterVoice($c, ['model' => $minimax, 'voice_id' => $voice, 'speed' => 1, 'pitch' => 0, 'emotion' => $emotion]);
            }
        }

        // SC01/SH01 (approved): uploaded take from the existing demo video, plus a performance capture.
        $sh01 = $shot('1', '1');
        if ($sh01 && ($take = $file('SH01 — Arrival (video take)'))) {
            $svc->storeShotVideo($sh01, $take, $user, 'Demo take (uploaded)', null, array_filter([$sh01->start_frame_asset_id, $sh01->end_frame_asset_id]));
        }
        if ($sh01 && $sh01->startFrame && ($perf = $file('Performance reference — walk'))) {
            $svc->createCapture($sh01->fresh(), $perf, $user, ['consent' => true, 'identity' => 'start_frame', 'notes' => 'Demo: actor walk-through for the arrival.']);
        }

        // SC01/SH02: dialogue → one independent track per character, with the recorded demo lines.
        if ($sh02 = $shot('1', '2')) {
            $sh02->update(['dialogue' => "MAYA: Nothing here has changed.\nELI: Except us."]);
            $svc->syncTracks($sh02);
            foreach (['MAYA' => ['Maya — line 01 “Nothing here has changed.”', 0.4], 'ELI' => ['Eli — line 02 “Except us.”', 2.6]] as $who => [$title, $offset]) {
                $track = $sh02->audioTracks()->where('character_name', $who)->first();
                if ($track && ($audio = $file($title))) {
                    $track->update(['offset_seconds' => $offset]);
                    $svc->storeTrackAudio($track, $audio, $user, 'Demo recording');
                }
            }
        }
        $this->command?->info('Demo generation data added.');
    }
}
