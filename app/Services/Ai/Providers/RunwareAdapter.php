<?php

namespace App\Services\Ai\Providers;

use App\Models\AiGeneration;
use App\Services\Ai\FalException;
use Illuminate\Http\Client\ConnectionException;

/**
 * Runware adapter (AM-005). Asynchronous delivery: the job's idempotency key is the Runware taskUUID, so a
 * resubmission after an unanswered request is refused by Runware with "conflictTaskUUID" instead of running
 * (and billing) twice — that is how ambiguous submissions are reconciled before any failover.
 *
 * Verified from Runware's docs (18 Dec 2026): endpoint, Bearer auth, task array, taskType imageInference /
 * videoInference, taskUUID, model, positivePrompt, width, height, duration, numberResults, includeCost,
 * deliveryMethod "async", getResponse polling (status processing|success|error, progress 0–100), imageURL /
 * videoURL / cost, error codes. NOT verified (Runware's API reference pages were unavailable): the
 * reference-image field ("referenceImages") and frame inputs ("frameImages" with inputImage / frame first|last).
 * Runware routes are therefore only used after an administrator records a capability check per model.
 */
class RunwareAdapter implements ProviderAdapter
{
    /** fal.ai image_size → Runware width × height (multiples of 64, about one megapixel). */
    public const SIZES = [
        'landscape_16_9' => [1344, 768], 'portrait_16_9' => [768, 1344], 'square_hd' => [1024, 1024], 'square' => [1024, 1024],
        'portrait_4_3' => [896, 1152], 'landscape_4_3' => [1152, 896],
    ];

    public function __construct(private RunwareClient $client) {}

    public function key(): string
    {
        return 'runware';
    }

    public function label(): string
    {
        return 'Runware';
    }

    public function configured(): bool
    {
        return filled(config('cgstudio.ai.runware.key'));
    }

    public function supports(string $purpose): bool
    {
        return in_array($purpose, ['quick_image', 'quick_video'], true);
    }

    /** Builds the Runware task from the fal.ai-format input of a quick image / video job. */
    public function task(AiGeneration $gen, string $endpoint, array $in): array
    {
        $uuid = $gen->idempotency_key;
        if ($gen->purpose === 'quick_image') {
            $size = $in['image_size'] ?? 'landscape_16_9';
            [$w, $h] = is_array($size) ? [(int) $size['width'], (int) $size['height']] : (self::SIZES[$size] ?? [1344, 768]);

            return array_filter(['taskType' => 'imageInference', 'taskUUID' => $uuid, 'model' => $endpoint, 'positivePrompt' => (string) ($in['prompt'] ?? ''),
                'width' => $w, 'height' => $h, 'numberResults' => 1, 'includeCost' => true, 'deliveryMethod' => 'async',
                'referenceImages' => $in['image_urls'] ?? null], fn ($v) => $v !== null);
        }
        if ($gen->purpose === 'quick_video') {
            $first = $in['image_url'] ?? $in['first_frame_url'] ?? null;
            $last = $in['end_image_url'] ?? $in['tail_image_url'] ?? $in['last_frame_url'] ?? null;
            $frames = array_values(array_filter([$first ? ['inputImage' => $first, 'frame' => 'first'] : null, $last ? ['inputImage' => $last, 'frame' => 'last'] : null]));

            return array_filter(['taskType' => 'videoInference', 'taskUUID' => $uuid, 'model' => $endpoint, 'positivePrompt' => (string) ($in['prompt'] ?? ''),
                'duration' => (int) ($gen->params['duration'] ?? 5), 'width' => 1280, 'height' => 720, 'includeCost' => true, 'deliveryMethod' => 'async',
                'frameImages' => $frames ?: null], fn ($v) => $v !== null);
        }

        throw new FalException('Runware is not set up for this kind of generation.');
    }

    public function submit(AiGeneration $gen, string $endpoint, array $input): array
    {
        if (! $gen->idempotency_key) {
            throw new FalException('This job has no idempotency key; it cannot be sent to Runware safely.');
        }
        try {
            $r = $this->client->send([$this->task($gen, $endpoint, $input)]);
        } catch (ConnectionException $e) {
            // Reconcilable: the same taskUUID can be polled (or resent: Runware refuses a duplicate).
            throw new AmbiguousSubmission('Runware did not answer the submission.');
        }
        foreach ($r['errors'] as $e) {
            if (($e['code'] ?? '') !== 'conflictTaskUUID') {
                throw new FalException('Runware rejected the request: '.mb_substr((string) ($e['message'] ?? $e['code'] ?? 'unknown error'), 0, 300),
                    0, ($e['retryable'] ?? false) === true);
            }
        }

        return ['request_id' => $gen->idempotency_key, 'status_url' => null, 'response_url' => null, 'cancel_url' => null];
    }

    public function status(AiGeneration $gen): array
    {
        $r = $this->client->send([['taskType' => 'getResponse', 'taskUUID' => $gen->provider_request_id]], 30);
        foreach ($r['errors'] as $e) {
            if (($e['taskUUID'] ?? $gen->provider_request_id) !== $gen->provider_request_id) {
                continue;
            }
            if (($e['code'] ?? '') === 'taskNotFound') {
                return ['state' => 'unknown'];
            }

            return ['state' => 'failed', 'error' => 'Runware: '.mb_substr((string) ($e['message'] ?? $e['code'] ?? 'the generation failed'), 0, 300)];
        }
        $rows = collect($r['data'])->where('taskUUID', $gen->provider_request_id);
        if ($done = $rows->firstWhere('status', 'success')) {
            $gen->forceFill(['params' => array_merge($gen->params ?? [], ['runware_result' => array_intersect_key($done, array_flip(['imageURL', 'videoURL', 'audioURL', 'cost']))])])->save();

            return ['state' => 'completed', 'cost' => isset($done['cost']) ? (float) $done['cost'] : null];
        }
        if ($rows->firstWhere('status', 'error')) {
            return ['state' => 'failed', 'error' => 'Runware: the generation failed.'];
        }
        $p = $rows->firstWhere('status', 'processing');

        return $p ? ['state' => 'running', 'progress' => isset($p['progress']) ? max(0, min(100, (int) $p['progress'])) : null] : ['state' => 'unknown'];
    }

    public function result(AiGeneration $gen): array
    {
        $r = $gen->params['runware_result'] ?? [];

        return match (true) {
            ! empty($r['imageURL']) => ['images' => [['url' => $r['imageURL'], 'content_type' => str_ends_with(strtolower(parse_url($r['imageURL'], PHP_URL_PATH) ?? ''), '.png') ? 'image/png' : 'image/jpeg']]],
            ! empty($r['videoURL']) => ['video' => ['url' => $r['videoURL']]],
            ! empty($r['audioURL']) => ['audio' => ['url' => $r['audioURL']]],
            default => throw new FalException('Runware returned no file.'),
        };
    }

    public function cancel(AiGeneration $gen): void
    {
        // Runware documents no cancel task for async jobs; the job is marked cancelled locally.
    }
}
