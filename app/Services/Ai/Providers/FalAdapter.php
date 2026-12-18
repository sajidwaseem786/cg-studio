<?php

namespace App\Services\Ai\Providers;

use App\Models\AiGeneration;
use App\Services\Ai\FalClient;
use Illuminate\Http\Client\ConnectionException;

/** fal.ai queue API (existing FalClient). fal.ai reports no percentage, so progress stays null. */
class FalAdapter implements ProviderAdapter
{
    public function __construct(private FalClient $fal) {}

    public function key(): string
    {
        return 'fal';
    }

    public function label(): string
    {
        return 'fal.ai';
    }

    public function configured(): bool
    {
        return filled(config('cgstudio.ai.fal.key'));
    }

    public function supports(string $purpose): bool
    {
        return true;
    }

    public function submit(AiGeneration $gen, string $endpoint, array $input): array
    {
        try {
            return $this->fal->submit($endpoint, $input);
        } catch (ConnectionException $e) {
            throw new AmbiguousSubmission('fal.ai did not answer the submission ('.$e->getMessage().'). The request may have been accepted, so it was not sent again. Check the job on fal.ai before trying again.');
        }
    }

    public function status(AiGeneration $gen): array
    {
        $s = $this->fal->status($gen->status_url);
        $state = $s['status'] ?? null;
        if ($state === 'COMPLETED' && ! empty($s['error'])) {
            $err = is_string($s['error']) ? $s['error'] : json_encode($s['error']);

            return ['state' => 'failed', 'error' => ($s['error_type'] ?? '') === 'content_policy_violation'
                ? 'fal.ai: blocked by the content safety filter — change the prompt or images and try again.' : 'fal.ai: '.$err];
        }

        return match ($state) {
            'COMPLETED' => ['state' => 'completed'],
            'IN_QUEUE' => ['state' => 'queued', 'position' => $s['queue_position'] ?? null],
            'IN_PROGRESS' => ['state' => 'running'],
            default => ['state' => 'unknown'],
        };
    }

    public function result(AiGeneration $gen): array
    {
        return $this->fal->result($gen->response_url);
    }

    public function cancel(AiGeneration $gen): void
    {
        if ($gen->cancel_url) {
            $this->fal->cancel($gen->cancel_url);
        }
    }
}
