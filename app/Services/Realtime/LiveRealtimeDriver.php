<?php

namespace App\Services\Realtime;

use RuntimeException;

/**
 * Live transport for minimax/h3-max/reference-director. The provider documents a browser WebRTC session through a
 * server proxy, with no server-side budget cap and no file output (checked 20 Dec 2026). The directive requires
 * live generation to stay disabled when spending controls cannot be guaranteed, so this driver refuses to open.
 */
class LiveRealtimeDriver implements RealtimeDriver
{
    public function name(): string
    {
        return 'live';
    }

    public function open(array $config, int $maxSeconds): string
    {
        throw new RuntimeException('Live sessions are not available yet. Nothing was charged.');
    }

    public function consumed(string $sessionId): float
    {
        return 0.0;
    }

    public function stop(string $sessionId): void {}
}
