<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\SanctionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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
        if ($user && $request->session()->has('impersonate_session') && !$this->adminIsStillThere($request)) {
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson() ? response()->json(['ok' => false, 'error' => 'You are signed out.'], 401) : redirect()->route('admin.fellows.index');
        }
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

    /**
     * An admin looks at somebody's portal at the portal's address while they are signed in at their own (config/portals.php).
     * When they sign out there, or are no admin any more, the look ends too; while they look, they stay signed in there.
     */
    private function adminIsStillThere(Request $request): bool
    {
        $admin = User::find($request->session()->get('impersonate_original_id'));
        if (!$admin || !$admin->hasRole('admin') || app(SanctionService::class)->blockedMessage($admin) !== null) {
            return false;
        }
        if (config('session.driver') !== 'database') {
            return true;
        }
        $theirs = DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
            ->where('id', $request->session()->get('impersonate_session'))->where('user_id', $admin->id);
        if (!$theirs->exists()) {
            return false;
        }
        $theirs->update(['last_activity' => now()->getTimestamp()]);

        return true;
    }
}
