<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Support\PortalHome;
use App\Support\PortalPass;
use App\Support\PortalMove;
use App\Support\Portals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * Authenticated Session Controller
 * 
 * Handles login/logout with role-based redirects.
 * 
 * @author IKS Engineering Team
 * @version 1.0
 */
class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        $user = Auth::user();

        // Update last login info
        $user->update([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ]);

        // Log login to application log
        Log::info('User logged in', [
            'user_id' => $user->id,
            'email' => $user->email,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        // The admins' and everybody else's portal have an address each (config/portals.php). Whoever signs in
        // at the other door goes to their own, signed in.
        if (Portals::on() && ($seat = Portals::seat($user)) !== Portals::here()) {
            $grant = ['kind' => PortalPass::SIGN_IN, 'user' => $user->id, 'remember' => $request->boolean('remember'), 'to' => Portals::sameAt($seat, $request->session()->get('url.intended'))];
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->away(PortalPass::issue($seat, $grant, $request));
        }

        return redirect()->intended(PortalHome::url($user));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        if (Portals::on() && $request->session()->has('impersonate_original_id')) {
            return app(PortalDoorController::class)->leave($request); // an admin looking at somebody's portal: that person stays signed in on their own phone
        }
        $user = Auth::user();

        // Log logout to application log
        if ($user) {
            Log::info('User logged out', [
                'user_id' => $user->id,
                'email' => $user->email,
                'ip_address' => $request->ip(),
            ]);
            PortalMove::left($user);
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        // At the portal's or the admins' own address the way back in is the sign-in page, not the landing page.
        return in_array(Portals::here(), [Portals::APP, Portals::ADMIN], true)
            ? redirect()->route('login')->with('status', 'You are signed out.')
            : redirect()->route('home');
    }
}
