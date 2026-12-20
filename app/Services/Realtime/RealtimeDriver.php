<?php

namespace App\Services\Realtime;

/** V1.41.2 AM-040: a real-time session transport. The server owns credentials; the browser never receives them. */
interface RealtimeDriver
{
    public function name(): string;

    /** Opens a provider session with the validated configuration; returns the provider session id. */
    public function open(array $config, int $maxSeconds): string;

    /** Generated seconds the provider reports so far. */
    public function consumed(string $sessionId): float;

    public function stop(string $sessionId): void;
}
