<?php

namespace App\Services\Ai;

use App\Jobs\RunAiGeneration;
use App\Models\Activity;
use App\Models\AiGeneration;
use App\Models\AssetVersion;
use App\Models\FrameAnnotation;
use App\Models\MulticamSetup;
use App\Models\Shot;
use App\Models\ShotAudioTrack;
use App\Models\User;
use App\Services\AssetService;
use App\Services\Generation\GenerationService;
use App\Services\Review\Annotations;
use Illuminate\Http\UploadedFile;
use RuntimeException;

/**
 * V1.40 paid jobs. Each one starts only after the user confirmed a quotation, is submitted once
 * (no automatic retries that spend money) and stores its result as a NEW pending version.
 *
 *  - frame_fill       I10 Square X removal: FLUX.1 [pro] Fill with the removal mask (white = remove).
 *  - dialogue_lipsync I11 targeted lip sync: Kling LipSync, one approved dialogue line per request.
 *  - multicam_angle   Multi-Camera: Seedance reference-to-video, the locked master re-filmed from one camera.
 */
class V140Generator
{
    public function __construct(private FalClient $fal, private MediaInputs $media, private GenerationService $gen, private ShotFrameGenerator $frames, private AssetService $assets) {}

    public static function frameMegapixels(FrameAnnotation $a): float
    {
        return max(0.01, ((int) $a->source_width * (int) $a->source_height) / 1_000_000);
    }

    /* ------------------------------------------------------------------ start */

    public function startFill(FrameAnnotation $a, Shot $shot, string $which, User $user, string $model): AiGeneration
    {
        $cfg = $this->gen->assertModel('fill_models', $model);
        if (! Annotations::maskSpec($a)) {
            throw new RuntimeException('This correction has no Square X region.');
        }
        Annotations::maskPng($a); // fails early on missing / oversized dimensions

        return $this->create($shot, $user, 'frame_fill', $model, $a->correction['prompt'] ?? Annotations::eraseText($a->marks),
            ['frame' => $which, 'annotation_id' => $a->id, 'source_version_id' => $a->asset_version_id],
            [$a->asset_id], GenerationService::estimate($cfg, self::frameMegapixels($a)), 'Square X removal');
    }

    public function startLipSync(Shot $shot, AssetVersion $source, ShotAudioTrack $line, User $user, string $model, array $snapshot): AiGeneration
    {
        $cfg = $this->gen->assertModel('lipsync_models', $model);
        $seconds = (float) $shot->duration_seconds;
        if ($seconds < 2 || $seconds > ($cfg['max_source_seconds'] ?? 10)) {
            throw new RuntimeException('Kling LipSync accepts source takes of 2 to '.($cfg['max_source_seconds'] ?? 10).' seconds.');
        }
        $audio = $line->asset?->currentVersion;
        if (! $audio || $line->asset->status !== 'approved') {
            throw new RuntimeException('Approve the generated or uploaded audio for this line first.');
        }

        return $this->create($shot, $user, 'dialogue_lipsync', $model, (string) $line->text,
            ['source_version_id' => $source->id, 'audio_version_id' => $audio->id, 'line_id' => $line->id, 'speaker' => $line->character_name, 'i11' => $snapshot],
            [$source->asset_id, $line->asset_id], GenerationService::estimate($cfg, $seconds), 'I11 lip sync for '.$line->character_name);
    }

    public function startAngle(MulticamSetup $s, int $camera, User $user, string $model, int $duration): AiGeneration
    {
        $cfg = $this->gen->assertModel('reference_video_models', $model);
        $c = $s->cameras[$camera] ?? null;
        if (! $s->master_locked || ! $s->master_version_id || ! $c || $camera === 0) {
            throw new RuntimeException('Lock a master performance and choose camera B–E.');
        }
        if ((float) $s->duration < 2 || (float) $s->duration > 15) {
            throw new RuntimeException('Seedance reference video accepts a master of 2 to 15 seconds. Trim the master or use an imported take for this camera.');
        }
        $duration = max(min($cfg['durations']), min(max($cfg['durations']), $duration));
        $shot = Shot::findOrFail($s->shot_id);
        $prompt = 'Re-film the exact performance in @Video1 from a new camera. Keep the same characters, wardrobe, action, timing, environment and lighting. '
            ."Camera {$c['name']}: {$c['size']} shot, {$c['lens']} mm lens, {$c['angle']}° around the subject, height {$c['height']} m, distance {$c['distance']} m, "
            ."tilt {$c['tilt']}°, roll {$c['roll']}°, movement: {$c['movement']}.".(trim((string) $c['notes']) !== '' ? ' '.trim($c['notes']) : '')
            .(trim((string) $s->shared_notes) !== '' ? ' Continuity: '.trim($s->shared_notes) : '');

        return $this->create($shot, $user, 'multicam_angle', $model, $prompt,
            ['setup_id' => $s->id, 'camera' => $camera, 'master_version_id' => $s->master_version_id, 'master_revision' => $s->master_revision,
                'duration' => $duration, 'aspect_ratio' => ShotVideoGenerator::aspect($shot->project->aspect_ratio)],
            [AssetVersion::find($s->master_version_id)?->asset_id], GenerationService::estimate($cfg, $duration), 'Multicam CAM '.chr(65 + $camera));
    }

    private function create(Shot $shot, User $user, string $purpose, string $model, string $prompt, array $params, array $refs, ?float $cost, string $label): AiGeneration
    {
        $gen = AiGeneration::create([
            'project_id' => $shot->project_id, 'user_id' => $user->id, 'subject_type' => Shot::class, 'subject_id' => $shot->id,
            'purpose' => $purpose, 'provider' => 'fal', 'model' => $model, 'prompt' => $prompt, 'params' => $params,
            'reference_asset_ids' => array_values(array_filter($refs)), 'estimated_cost' => $cost, 'status' => 'queued',
        ]);
        RunAiGeneration::dispatch($gen->id);
        Activity::log($shot->project, 'ai.started', "{$label} requested for {$shot->code()} (est. ".\App\Support\Coins::label((float) $cost).')');

        return $gen;
    }

    /* ------------------------------------------------------------------ request */

    public function input(AiGeneration $gen): array
    {
        $p = $gen->params;

        return match ($gen->purpose) {
            'frame_fill' => (function () use ($gen, $p) {
                $a = FrameAnnotation::findOrFail($p['annotation_id']);

                return ['prompt' => $gen->prompt, 'image_url' => $this->media->for(AssetVersion::findOrFail($p['source_version_id'])),
                    'mask_url' => $this->fal->upload(Annotations::maskPng($a), 'image/png', 'cgstudio-mask-'.$a->id.'.png'),
                    'num_images' => 1, 'output_format' => 'png'];
            })(),
            'dialogue_lipsync' => ['video_url' => $this->media->for(AssetVersion::findOrFail($p['source_version_id'])),
                'audio_url' => $this->media->for(AssetVersion::findOrFail($p['audio_version_id']))],
            'multicam_angle' => ['prompt' => $gen->prompt, 'video_urls' => [$this->media->for(AssetVersion::findOrFail($p['master_version_id']))],
                'duration' => (string) $p['duration'], 'resolution' => '720p', 'aspect_ratio' => $p['aspect_ratio'] ?? 'auto', 'generate_audio' => false],
        };
    }

    /* ------------------------------------------------------------------ results (always new pending versions) */

    public function storeResults(AiGeneration $gen, array $result): array
    {
        $shot = $gen->subject;
        if (! $shot instanceof Shot) {
            throw new RuntimeException('The shot for this generation no longer exists.');
        }
        if ($gen->purpose === 'frame_fill') {
            return $this->frames->storeResults($gen, $result);
        }
        $url = $result['video']['url'] ?? null;
        if (! $url) {
            throw new RuntimeException('fal.ai returned no video.');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'falv');
        file_put_contents($tmp, $this->fal->download($url));
        $user = $gen->user ?? $shot->project->user;
        try {
            if ($gen->purpose === 'dialogue_lipsync') {
                $asset = $this->gen->storeShotVideo($shot, new UploadedFile($tmp, "{$shot->sceneCode()}-{$shot->shotCode()}-lipsync-g{$gen->id}.mp4", null, null, true),
                    $user, "I11 lip sync · {$gen->params['speaker']} (".\App\Support\ProviderText::model($gen->model).", job #{$gen->id})", $gen, $gen->reference_asset_ids ?? []);

                return [$asset->id];
            }
            $s = MulticamSetup::findOrFail($gen->params['setup_id']);
            $i = (int) $gen->params['camera'];
            $cams = $s->cameras;
            $name = $cams[$i]['name'] ?? 'CAM '.chr(65 + $i);
            $file = new UploadedFile($tmp, "{$shot->sceneCode()}-{$shot->shotCode()}-cam".chr(97 + $i)."-g{$gen->id}.mp4", null, null, true);
            if (! empty($cams[$i]['take_asset_id']) && ($existing = \App\Models\Asset::find($cams[$i]['take_asset_id']))) {
                $this->assets->addVersion($existing, $file, $user, "Multicam {$name} (".\App\Support\ProviderText::model($gen->model).", job #{$gen->id})");
                $asset = $existing->refresh();
            } else {
                $asset = $this->assets->createFromUpload($shot->project, $this->assets->folderForType($shot->project, 'video'), $file, $user);
                $asset->update(['title' => $name.' — shot '.$shot->code(), 'tags' => ['multicam', 'ai-generated']]);
            }
            $asset->currentVersion?->update(['ai_generation_id' => $gen->id]);
            $cams[$i]['take_asset_id'] = $asset->id;
            $cams[$i]['master_revision'] = $gen->params['master_revision'];
            $s->update(['cameras' => $cams]);

            return [$asset->id];
        } finally {
            @unlink($tmp);
        }
    }
}
