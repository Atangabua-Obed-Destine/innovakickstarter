<?php

namespace App\Http\Middleware;

use App\Services\SanctionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A switched-off or suspended account is signed out on its very next request
 * (before this, deactivating only stopped the next sign-in and an open session
 * kept working). An admin viewing the account through "sign in as" is not affected.
 */
class EnsureAccountUsable
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (!$user || $request->session()->has('impersonate_original_id')) {
            return $next($request);
        }

        $message = app(SanctionService::class)->blockedMessage($user);
        if ($message === null) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json(['ok' => false, 'error' => $message], 401);
        }

        return redirect()->route('login')->withErrors(['email' => $message]);
    }
}
