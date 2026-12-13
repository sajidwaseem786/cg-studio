<?php

namespace App\Jobs;

use App\Models\AiGeneration;
use App\Services\Ai\CharacterImageGenerator;
use App\Services\Ai\FalClient;
use App\Services\Ai\FalException;
use App\Services\Ai\ShotFrameGenerator;
use App\Services\Ai\StoryboardImageGenerator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

/**
 * Drives one fal.ai request through the queue: submit, then poll by
 * re-dispatching itself with a delay (no worker is blocked while waiting).
 */
class RunAiGeneration implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900; // large upscaled masters are downloaded inside the job

    public function __construct(public int $generationId) {}

    public function handle(FalClient $fal): void
    {
        $gen = AiGeneration::find($this->generationId);
        if (! $gen || ! $gen->isRunning()) {
            return; // finished or cancelled by the user
        }

        try {
            // Each purpose knows how to build its request and where to save the results.
            $generator = match ($gen->purpose) {
                'storyboard_panel' => app(StoryboardImageGenerator::class),
                'shot_frame' => app(ShotFrameGenerator::class),
                'shot_video' => app(\App\Services\Ai\ShotVideoGenerator::class),
                'voice_line' => app(\App\Services\Ai\VoiceGenerator::class),
                'performance_video' => app(\App\Services\Ai\PerformanceGenerator::class),
                'bridge_video' => app(\App\Services\Ai\BridgeVideoGenerator::class),
                'upscale' => app(\App\Services\Ai\UpscaleGenerator::class),
                'title_animation' => app(\App\Services\Ai\TitleAnimationGenerator::class),
                'frame_fill', 'dialogue_lipsync', 'multicam_angle' => app(\App\Services\Ai\V140Generator::class),
                'voice_clone', 'voice_test', 'voice_sts' => app(\App\Services\Ai\VoiceStudioGenerator::class),
                'quick_image', 'quick_video', 'quick_performance', 'quick_audio' => app(\App\Services\Ai\QuickGenerator::class),
                default => app(CharacterImageGenerator::class),
            };
            if ($gen->status === 'queued') {
                try {
                    $sub = $fal->submit($gen->model, $generator->input($gen));
                } catch (FalException $e) {
                    // fal.ai busy or briefly down: wait and send again (a few times) instead of failing.
                    $tries = (int) ($gen->params['submit_tries'] ?? 0) + 1;
                    if (! $e->transient || $tries > config('cgstudio.ai.fal.submit_retries', 3)) {
                        throw $e;
                    }
                    $gen->update(['params' => array_merge($gen->params ?? [], ['submit_tries' => $tries, 'provider_status' => 'RETRYING'])]);
                    self::dispatch($this->generationId)->delay(now()->addSeconds(20 * $tries));

                    return;
                }
                $gen->update([
                    'status' => 'submitted', 'provider_request_id' => $sub['request_id'], 'status_url' => $sub['status_url'],
                    'response_url' => $sub['response_url'], 'cancel_url' => $sub['cancel_url'], 'submitted_at' => now(),
                ]);
                $this->again();

                return;
            }

            try {
                $status = $fal->status($gen->status_url);
            } catch (FalException $e) {
                if (! $e->transient) {
                    throw $e;
                }
                $status = ['status' => $gen->params['provider_status'] ?? 'IN_PROGRESS']; // check again next time
            }
            $state = $status['status'] ?? null;
            if ($state === 'COMPLETED') {
                if (! empty($status['error'])) {
                    $err = is_string($status['error']) ? $status['error'] : json_encode($status['error']);
                    throw new \RuntimeException(match ($status['error_type'] ?? '') {
                        'content_policy_violation' => 'fal.ai: blocked by the content safety filter — change the prompt or images and try again.',
                        default => 'fal.ai: '.$err,
                    });
                }
                $ids = $generator->storeResults($gen, $fal->result($gen->response_url));
                $gen->update(['status' => 'completed', 'result_asset_ids' => $ids, 'finished_at' => now()]);
                $this->finished($gen);

                return;
            }

            $gen->increment('polls');
            // Keep the provider's progress visible (queue position while waiting).
            $gen->update(['status' => $state === 'IN_QUEUE' ? 'submitted' : 'running',
                'params' => array_merge($gen->params ?? [], ['queue_position' => $status['queue_position'] ?? null, 'provider_status' => $state])]);
            if ($gen->polls >= config('cgstudio.ai.fal.max_polls')) {
                if ($gen->cancel_url) {
                    $fal->cancel($gen->cancel_url);
                }
                throw new \RuntimeException('Timed out waiting for fal.ai. The request was cancelled.');
            }
            $this->again();
        } catch (Throwable $e) {
            report($e);
            $gen->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 500, ''), 'finished_at' => now()]);
            $this->finished($gen);
        }
    }

    /** Lets a long-running parent (an upscale job) carry on as soon as one of its requests ends. */
    private function finished(AiGeneration $gen): void
    {
        if ($gen->purpose === 'upscale') {
            app(\App\Services\Post\UpscaleService::class)->generationFinished($gen->fresh());
        }
    }

    private function again(): void
    {
        self::dispatch($this->generationId)->delay(now()->addSeconds(config('cgstudio.ai.fal.poll_seconds')));
    }
}
