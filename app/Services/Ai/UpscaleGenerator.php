<?php

namespace App\Services\Ai;

use App\Models\AiGeneration;
use App\Models\AssetVersion;
use App\Models\UpscaleItem;
use App\Services\Post\UpscaleService;
use Illuminate\Http\UploadedFile;
use RuntimeException;

/** fal.ai Topaz Video Upscale request for one clip of an upscale job (fields from the model's fal.ai schema). */
class UpscaleGenerator
{
    public function __construct(private FalClient $fal, private MediaInputs $media, private UpscaleService $upscale) {}

    public function input(AiGeneration $gen): array
    {
        $p = $gen->params;

        return array_filter([
            'video_url' => $this->media->for(AssetVersion::findOrFail($p['source_version_id'])),
            'upscale_factor' => (float) $p['upscale_factor'],
            'model' => $p['enhancer'] ?? 'Proteus',
            'target_fps' => $p['target_fps'] ?? null,
            'H264_output' => true, // H.264 imports everywhere (DaVinci Resolve included); H.265 is the fal.ai default
        ], fn ($v) => $v !== null);
    }

    public function storeResults(AiGeneration $gen, array $result): array
    {
        $item = $gen->subject;
        if (! $item instanceof UpscaleItem) {
            throw new RuntimeException('The upscale clip for this request no longer exists.');
        }
        $url = $result['video']['url'] ?? null;
        if (! $url) {
            throw new RuntimeException('fal.ai returned no video.');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'falu');
        try {
            $this->fal->downloadTo($url, $tmp);
            $p = $gen->params;
            $src = AssetVersion::find($p['source_version_id']);
            $note = sprintf('Topaz %s ×%s → %s from take v%s (upscale #%d, job #%d)', $p['enhancer'] ?? 'Proteus',
                rtrim(rtrim(number_format((float) $p['upscale_factor'], 2), '0'), '.'), $p['resolution'] ?? '', $src?->version ?? '?', $p['upscale_job_id'] ?? 0, $gen->id);
            $asset = $this->upscale->storeMaster($item, new UploadedFile($tmp, 'master-'.$item->id.'-g'.$gen->id.'.mp4', null, null, true),
                $gen->user ?? $item->job->user, $note, $gen);
        } finally {
            @unlink($tmp);
        }

        return [$asset->id];
    }
}
