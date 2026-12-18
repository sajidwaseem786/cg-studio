<?php

namespace App\Jobs;

use App\Models\AiGeneration;
use App\Services\Ai\CharacterImageGenerator;
use App\Services\Ai\FalException;
use App\Services\Ai\Providers\AmbiguousSubmission;
use App\Services\Ai\Providers\ProviderRouter;
use App\Services\Ai\ShotFrameGenerator;
use App\Services\Ai\StoryboardImageGenerator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

/**
 * Drives one paid AI request through the queue: route (AM-005), submit once, then poll by re-dispatching
 * itself with a delay (no worker is blocked while waiting). Progress stages are persisted (AM-002); reserved
 * coins are settled on completion and released on failure, exactly once.
 */
class RunAiGeneration implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900; // large upscaled masters are downloaded inside the job

    public function __construct(public int $generationId)
    {
        // AM-005: independent queues per provider (php artisan queue:work --queue=ai-fal,ai-runware,default).
        $provider = AiGeneration::whereKey($generationId)->value('provider') ?: 'fal';
        $this->onQueue((string) config('cgstudio.ai.queues.'.$provider, 'default'));
    }

    public function handle(ProviderRouter $router): void
    {
        $gen = AiGeneration::find($this->generationId);
        if (! $gen || ! $gen->isRunning()) {
            return; // finished or cancelled by the user
        }

        try {
            // AM-005 dependency-aware scheduling: wait for the job this one needs; never submit after it failed.
            if ($gen->depends_on_id && $gen->status === 'queued') {
                $dep = $gen->dependsOn;
                if (! $dep || in_array($dep->status, ['failed', 'cancelled'], true)) {
                    throw new \RuntimeException('The job this one depends on did not complete, so nothing was sent.');
                }
                if ($dep->status !== 'completed') {
                    self::dispatch($this->generationId)->delay(now()->addSeconds(10));

                    return;
                }
            }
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
                if (! $gen->route_log && ! $router->assign($gen)) {
                    throw new \RuntimeException('No AI provider can take this job right now (disabled, not configured or over its spending limit). Nothing was sent.');
                }
                $adapter = $router->adapter($gen->provider ?: 'fal');
                $gen->markStage('preparing');
                try {
                    $sub = $adapter->submit($gen, ProviderRouter::endpoint($gen), $generator->input($gen));
                } catch (AmbiguousSubmission $e) {
                    if ($adapter->key() !== 'runware') {
                        throw $e; // cannot be reconciled: never resent, never failed over
                    }
                    // Reconcile by polling the same taskUUID (Runware refuses a duplicate taskUUID).
                    $sub = ['request_id' => $gen->idempotency_key, 'status_url' => null, 'response_url' => null, 'cancel_url' => null];
                    $gen->forceFill(['params' => array_merge($gen->params ?? [], ['reconciling' => true])])->save();
                } catch (FalException $e) {
                    // The provider definitely did not accept the request: wait and send again a few times, then fail over.
                    $tries = (int) ($gen->params['submit_tries'] ?? 0) + 1;
                    if ($e->transient && $tries <= config('cgstudio.ai.fal.submit_retries', 3)) {
                        $gen->update(['params' => array_merge($gen->params ?? [], ['submit_tries' => $tries, 'provider_status' => 'RETRYING'])]);
                        self::dispatch($this->generationId)->delay(now()->addSeconds(20 * $tries));

                        return;
                    }
                    if (($e->transient || in_array($e->httpStatus, [401, 402, 403], true)) && $router->failover($gen, $e->getMessage())) {
                        self::dispatch($this->generationId);

                        return;
                    }
                    throw $e;
                }
                $gen->update([
                    'status' => 'submitted', 'provider_request_id' => $sub['request_id'], 'status_url' => $sub['status_url'],
                    'response_url' => $sub['response_url'], 'cancel_url' => $sub['cancel_url'], 'submitted_at' => now(),
                ]);
                $gen->markStage('submitted');
                $this->again($gen);

                return;
            }

            $adapter = $router->adapter($gen->provider ?: 'fal');
            try {
                $status = $adapter->status($gen);
            } catch (FalException $e) {
                if (! $e->transient) {
                    throw $e;
                }
                $status = ['state' => 'unknown']; // check again next time
            }
            if ($status['state'] === 'completed') {
                $gen->markStage('retrieving');
                $result = $adapter->result($gen);
                $gen->markStage('saving');
                $ids = $generator->storeResults($gen, $result);
                $gen->update(['status' => 'completed', 'result_asset_ids' => $ids, 'finished_at' => now(),
                    'provider_cost' => $status['cost'] ?? ($gen->params['runware_result']['cost'] ?? null)]);
                $gen->markStage('ready');
                $gen->settleCoins();
                $this->finished($gen);

                return;
            }
            if ($status['state'] === 'failed') {
                throw new \RuntimeException($status['error'] ?? 'The provider reported that the generation failed.');
            }

            $gen->increment('polls');
            if ($status['state'] === 'unknown' && ($gen->params['reconciling'] ?? false) && $gen->polls >= 6) {
                // Runware never received the unanswered submission: sending the same taskUUID again is safe.
                $gen->update(['status' => 'queued', 'polls' => 0, 'params' => array_merge($gen->params ?? [], ['reconciling' => false])]);
                self::dispatch($this->generationId);

                return;
            }
            // Keep the provider's progress visible (queue position while waiting, percentage only when reported).
            $state = $status['state'];
            $gen->update(['status' => $state === 'queued' ? 'submitted' : ($state === 'running' ? 'running' : $gen->status),
                'params' => array_merge($gen->params ?? [], ['queue_position' => $status['position'] ?? null,
                    'provider_status' => ['queued' => 'IN_QUEUE', 'running' => 'IN_PROGRESS'][$state] ?? ($gen->params['provider_status'] ?? null)])]);
            if ($state === 'queued') {
                $gen->markStage('queued');
            } elseif ($state === 'running') {
                $gen->markStage('generating', $status['progress'] ?? null);
            }
            if ($gen->polls >= config('cgstudio.ai.fal.max_polls')) {
                $adapter->cancel($gen);
                throw new \RuntimeException('Timed out waiting for '.$adapter->label().'. The request was cancelled.');
            }
            $this->again($gen);
        } catch (Throwable $e) {
            report($e);
            $gen->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 500, ''), 'finished_at' => now()]);
            $gen->releaseCoins();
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

    private function again(AiGeneration $gen): void
    {
        self::dispatch($this->generationId)->delay(now()->addSeconds($gen->provider === 'runware' ? config('cgstudio.ai.runware.poll_seconds', 5) : config('cgstudio.ai.fal.poll_seconds')));
    }
}
