<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Suspended accounts are logged out immediately on their next request,
 * even if they held a valid session when suspended.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->isSuspended()) {
            // Session guard only: Sanctum's RequestGuard has no logout()
            // (API tokens are simply blocked here on every request).
            if ($request->hasSession()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'Your account has been suspended.'], 403);
            }

            return redirect()->route('login')
                ->with('error', 'Your account has been suspended. Please contact support.');
        }

        // Bulk-imported students must replace their temporary password.
        if ($user && $user->must_change_password
            && ! $request->routeIs('profile.*', 'logout', 'login')) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'Please change your temporary password first.'], 403);
            }

            return redirect()->route('profile.show')
                ->with('error', 'Please change your temporary password to continue.');
        }

        return $next($request);
    }
}
