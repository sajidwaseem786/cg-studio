<?php

namespace App\Services\Ai;

use App\Jobs\RunAiGeneration;
use App\Models\Activity;
use App\Models\AiGeneration;
use App\Models\TitleAnimation;
use App\Models\User;
use App\Services\Generation\GenerationService;
use App\Services\Post\TitleService;
use Illuminate\Http\UploadedFile;
use RuntimeException;

/** AI title animation with a fal.ai text-to-video model (Veo 3.1 Fast or Kling 2.5 Turbo Pro). */
class TitleAnimationGenerator
{
    public function __construct(private FalClient $fal, private GenerationService $gen, private TitleService $titles) {}

    public function start(TitleAnimation $t, User $user, array $o): AiGeneration
    {
        $cfg = $this->gen->assertModel('title_models', $o['model'] ?? null);
        $duration = (int) ($o['duration'] ?? 0);
        if (! in_array($duration, $cfg['durations'], true)) {
            throw new RuntimeException('This model makes '.implode(', ', $cfg['durations']).' second videos.');
        }
        $resolution = in_array($o['resolution'] ?? '', ['720p', '1080p'], true) ? $o['resolution'] : '1080p';
        $aspect = match ($t->project->aspect_ratio) { '9:16' => '9:16', default => '16:9' };
        $gen = AiGeneration::create([
            'project_id' => $t->project_id, 'user_id' => $user->id, 'subject_type' => TitleAnimation::class, 'subject_id' => $t->id,
            'purpose' => 'title_animation', 'provider' => 'fal', 'model' => $o['model'], 'prompt' => $this->titles->prompt($t),
            'params' => ['adapter' => $cfg['adapter'], 'duration' => $duration, 'aspect_ratio' => $aspect, 'resolution' => $cfg['adapter'] === 'veo_t2v' ? $resolution : null],
            'reference_asset_ids' => [], 'estimated_cost' => GenerationService::estimate($cfg, $duration), 'status' => 'queued',
        ]);
        RunAiGeneration::dispatch($gen->id);
        Activity::log($t->project, 'ai.started', "Title animation requested for “{$t->title}” with {$cfg['label']} ({$duration} s, est. ".\App\Support\Coins::label((float) $gen->estimated_cost).')');

        return $gen;
    }

    public function input(AiGeneration $gen): array
    {
        $p = $gen->params;
        $negative = 'misspelled text, extra words, wrong letters, watermark, logo, people';

        return match ($p['adapter']) {
            'veo_t2v' => ['prompt' => $gen->prompt, 'duration' => $p['duration'].'s', 'aspect_ratio' => $p['aspect_ratio'], 'resolution' => $p['resolution'] ?? '1080p',
                'generate_audio' => false, 'negative_prompt' => $negative],
            default => ['prompt' => $gen->prompt, 'duration' => (string) $p['duration'], 'aspect_ratio' => $p['aspect_ratio'], 'negative_prompt' => $negative],
        };
    }

    public function storeResults(AiGeneration $gen, array $result): array
    {
        $t = $gen->subject;
        if (! $t instanceof TitleAnimation) {
            throw new RuntimeException('The title card for this generation no longer exists.');
        }
        $url = $result['video']['url'] ?? throw new RuntimeException('fal.ai returned no video.');
        $tmp = tempnam(sys_get_temp_dir(), 'falt');
        try {
            $this->fal->downloadTo($url, $tmp);
            $asset = $this->titles->storeVideo($t, new UploadedFile($tmp, 'title-'.$t->id.'-g'.$gen->id.'.mp4', null, null, true),
                $gen->user ?? $t->project->user, "AI title animation (".\App\Support\ProviderText::model($gen->model).", job #{$gen->id})", $gen);
        } finally {
            @unlink($tmp);
        }

        return [$asset->id];
    }
}
