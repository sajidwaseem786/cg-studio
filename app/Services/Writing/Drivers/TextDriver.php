<?php

namespace App\Services\Writing\Drivers;

/**
 * V1.43 integrated writing assistant transport. send() returns
 * ['status' => completed|incomplete|refused, 'text' => string, 'usage' => ['input_tokens' => int, 'output_tokens' => int], 'response_id' => ?string].
 * Throws TextDriverFailed when the provider definitely did not process the request (nothing billed) and
 * TextDriverUncertain when the outcome is unknown (e.g. a timeout after sending) — never retried automatically.
 */
interface TextDriver
{
    public function name(): string;

    public function live(): bool;

    public function send(string $model, string $instructions, string $input, array $schema, int $maxOutputTokens, string $idempotencyKey): array;
}
