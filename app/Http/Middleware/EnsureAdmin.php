<?php

namespace App\Http\Middleware;

use App\Support\Admin\Access;
use App\Support\Admin\Platform;
use Closure;
use Illuminate\Http\Request;

/**
 * Admin Panel boundary (TE-05): only users with an admin role; Studio users get a plain 403 with no admin data.
 * Admins re-enter their password every `admin_confirm_minutes` (decision 31: email-passcode MFA is to confirm).
 */
class EnsureAdmin
{
    public function handle(Request $request, Closure $next)
    {
        if (! Access::isAdmin($request->user())) {
            abort(403, 'Administrator access only.');
        }
        $confirmed = (int) $request->session()->get('cg_admin_confirmed_at', 0);
        $window = max(1, (int) Platform::get('admin_confirm_minutes')) * 60;
        if (time() - $confirmed > $window && ! $request->routeIs('admin.confirm')) {
            if ($request->hasHeader('X-Livewire')) {
                abort(419, 'Admin session confirmation expired. Reload the page.');
            }
            $request->session()->put('url.intended', $request->fullUrl());

            return redirect()->route('admin.confirm');
        }

        return $next($request);
    }
}
