<?php

namespace App\Support;

use App\Services\Voice\VoiceStudio;

/**
 * V1.41 AM-013: filmmakers see generation prices in CG Coins only. Provider cost, currency conversion and
 * margin stay on the server and in the Admin Panel. Billing prices (subscriptions, top-ups) are separate.
 */
class Coins
{
    public static function of(?float $usd): ?int
    {
        return VoiceStudio::coins($usd);
    }

    /** "12 coins", or the given text when no price is set. */
    public static function label(?float $usd, string $none = 'no price set'): string
    {
        $c = self::of($usd);

        return $c === null ? $none : self::labelCoins($c);
    }

    public static function labelCoins(int $c): string
    {
        return number_format($c).' '.($c === 1 ? 'coin' : 'coins');
    }
}
