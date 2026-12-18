<?php

namespace App\Services\Ai\Providers;

use App\Models\AiGeneration;

/**
 * V1.41 AM-005: one paid AI provider behind a common contract. Inputs are built by the purpose generators in
 * fal.ai request format; an adapter translates them and normalises status and results back to that format.
 *
 * status() returns ['state' => queued|running|completed|failed|unknown, 'progress' => ?int (provider-reported only),
 * 'position' => ?int, 'error' => ?string, 'cost' => ?float (provider-reported USD, admin only)].
 */
interface ProviderAdapter
{
    public function key(): string;

    public function label(): string;

    public function configured(): bool;

    public function supports(string $purpose): bool;

    /**
     * Submits once. Throws FalException (transient = provider definitely did not accept, may be sent again later)
     * or AmbiguousSubmission (no answer: the request may have been accepted — never resent blindly).
     *
     * @return array{request_id:string,status_url:?string,response_url:?string,cancel_url:?string}
     */
    public function submit(AiGeneration $gen, string $endpoint, array $input): array;

    public function status(AiGeneration $gen): array;

    /** Result in fal.ai shape: images[0].url | video.url | audio(.url). */
    public function result(AiGeneration $gen): array;

    public function cancel(AiGeneration $gen): void;
}
