<?php

namespace App\Services\Ai;

use App\Jobs\RunAiGeneration;
use App\Models\Activity;
use App\Models\AiGeneration;
use App\Models\PerformanceCapture;
use App\Models\User;
use App\Services\Generation\GenerationService;
use Illuminate\Http\UploadedFile;
use RuntimeException;

/** Human performance capture → AI video for one shot. One request for the whole (≤ 30 s) recording. */
class PerformanceGenerator
{
    public function __construct(private FalClient $fal, private MediaInputs $media, private GenerationService $gen) {}

    public function start(PerformanceCapture $capture, User $user, array $o): AiGeneration
    {
        if (! $capture->source || ! $capture->identity) {
            throw new RuntimeException('The source recording or the target image is missing.');
        }
        if ($capture->duration_seconds > PerformanceCapture::MAX_SECONDS + 0.05) {
            throw new RuntimeException('Performance capture is limited to 30 seconds.');
        }
        $cfg = $this->gen->assertModel('performance_models', $o['model'] ?? null, $o['resolution'] ?? null);
        $resolution = in_array($o['resolution'] ?? null, $cfg['resolutions'], true) ? $o['resolution'] : $cfg['resolutions'][0];
        $secs = (float) $capture->duration_seconds;
        if ($secs < ($cfg['min_seconds'] ?? 0) || $secs > ($cfg['max_seconds'] ?? PerformanceCapture::MAX_SECONDS) + 0.05) {
            throw new RuntimeException("{$cfg['label']} needs a recording of ".($cfg['min_seconds'] ?? 0).'–'.($cfg['max_seconds'] ?? PerformanceCapture::MAX_SECONDS)
                .' s (this one is '.number_format($secs, 1).' s). Choose another model or record again.');
        }
        $shot = $capture->shot;
        $gen = AiGeneration::create([
            'project_id' => $capture->project_id, 'user_id' => $user->id, 'subject_type' => PerformanceCapture::class, 'subject_id' => $capture->id,
            'purpose' => 'performance_video', 'provider' => 'fal', 'model' => $o['model'],
            'prompt' => "Performance transfer for {$shot->code()}: recorded performance ({$capture->duration_seconds} s) applied to {$capture->identity->title}.",
            'params' => ['adapter' => $cfg['adapter'], 'resolution' => $resolution, 'duration' => $capture->duration_seconds, 'calibration' => $capture->calibration,
                'source_version_id' => $capture->source->current_version_id, 'identity_version_id' => $capture->identity->current_version_id],
            'reference_asset_ids' => [$capture->source_asset_id, $capture->identity_asset_id],
            'estimated_cost' => GenerationService::estimate($cfg, $secs, $resolution), 'status' => 'queued',
        ]);
        $capture->update(['ai_generation_id' => $gen->id]);
        RunAiGeneration::dispatch($gen->id);
        Activity::log($capture->project, 'ai.started', "Performance capture → video requested for {$shot->code()} ({$capture->duration_seconds} s)");

        return $gen;
    }

    public function input(AiGeneration $gen): array
    {
        $p = $gen->params;

        $video = $this->media->for(\App\Models\AssetVersion::findOrFail($p['source_version_id']));
        $image = $this->media->for(\App\Models\AssetVersion::findOrFail($p['identity_version_id']));

        return match ($p['adapter']) {
            // H3 Max Recast: the person in the recording becomes the person in the image; motion, camera and timing are kept.
            'recast' => ['video_url' => $video, 'reference_image_urls' => [$image], 'resolution' => $p['resolution'],
                'prompt' => 'Replace the performer with the person in the reference image, keeping their face, costume and look. Keep the performance, timing and camera exactly.'],
            default => ['video_url' => $video, 'image_url' => $image, 'resolution' => $p['resolution']],
        };
    }

    public function storeResults(AiGeneration $gen, array $result): array
    {
        $capture = $gen->subject;
        if (! $capture instanceof PerformanceCapture) {
            throw new RuntimeException('The performance capture for this generation no longer exists.');
        }
        $url = $result['video']['url'] ?? null;
        if (! $url) {
            throw new RuntimeException('fal.ai returned no video.');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'falp');
        file_put_contents($tmp, $this->fal->download($url));
        try {
            $asset = $this->gen->storeShotVideo($capture->shot, new UploadedFile($tmp, "{$capture->shot->sceneCode()}-{$capture->shot->shotCode()}-performance-g{$gen->id}.mp4", null, null, true),
                $gen->user ?? $capture->project->user, "Performance capture take (".\App\Support\ProviderText::model($gen->model)." · job #{$gen->id})", $gen, [$capture->source_asset_id, $capture->identity_asset_id]);
        } finally {
            @unlink($tmp);
        }

        return [$asset->id];
    }
}
