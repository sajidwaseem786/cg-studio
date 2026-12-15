<?php

namespace App\Http\Middleware;

use App\Support\Admin\PriceBook;
use Closure;
use Illuminate\Http\Request;

/**
 * FI-04 (stale quote): remembers which admin price / model version the user's last screen was rendered with.
 * AiGeneration refuses to start when prices changed after that screen (the user must review the refreshed quote).
 */
class TrackPriceVersion
{
    public const SEEN = 'cg_price_seen';

    public function handle(Request $request, Closure $next)
    {
        if ($request->hasSession()) {
            $request->attributes->set(self::SEEN, $request->session()->get(self::SEEN));
        }
        $response = $next($request);
        if ($request->hasSession() && $request->user()) {
            $request->session()->put(self::SEEN, PriceBook::fingerprint());
        }

        return $response;
    }
}
