<?php

namespace App\Services\Realtime;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Simulated session for development and tests: nothing leaves the server and nothing is charged by a provider. */
class MockRealtimeDriver implements RealtimeDriver
{
    public static ?float $forceConsumed = null;   // tests: simulate the provider's consumption report

    public function name(): string
    {
        return 'mock';
    }

    public function open(array $config, int $maxSeconds): string
    {
        $id = 'mock-'.Str::uuid();
        Cache::put("rt-mock:{$id}", ['opened' => microtime(true), 'max' => $maxSeconds, 'stopped' => null], 3600);

        return $id;
    }

    public function consumed(string $sessionId): float
    {
        $s = Cache::get("rt-mock:{$sessionId}");
        if (! $s) {
            return 0.0;
        }
        $raw = self::$forceConsumed ?? ((($s['stopped'] ?? microtime(true)) - $s['opened']));

        return round(min($s['max'], max(0, $raw)), 2);
    }

    public function stop(string $sessionId): void
    {
        $s = Cache::get("rt-mock:{$sessionId}");
        if ($s && ! $s['stopped']) {
            $s['stopped'] = microtime(true);
            Cache::put("rt-mock:{$sessionId}", $s, 3600);
        }
    }
}
