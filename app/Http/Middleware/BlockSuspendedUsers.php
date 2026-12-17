<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** A user suspended in the Admin Panel (Users & workspaces) is signed out on the next request. */
class BlockSuspendedUsers
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user()?->suspended_at) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route($request->is('admin', 'admin/*') ? 'admin.login' : 'login')->withErrors(['email' => 'This account is suspended. Contact CG Studio support.']);
        }

        return $next($request);
    }
}
