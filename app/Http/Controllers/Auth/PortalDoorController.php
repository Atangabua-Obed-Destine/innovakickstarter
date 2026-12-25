<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\SanctionService;
use App\Support\PortalHome;
use App\Support\PortalPass;
use App\Support\Portals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * Arriving at one of our addresses with a one-time pass from another (App\Support\PortalPass): somebody who signed
 * in at the other door or was signed in at the old address, or an admin who opens a fellow's account.
 */
class PortalDoorController extends Controller
{
    public function enter(Request $request, string $token, SanctionService $sanctions): RedirectResponse|Response
    {
        $pass = PortalPass::look($token, $request);
        $user = $pass ? User::find($pass['user']) : null;
        if (!$user) {
            return $this->turnedAway($request);
        }
        // Whoever is signed in here as somebody else is asked, and so is everybody who comes from anywhere but our two doors.
        $now = $pass['kind'] === PortalPass::SIGN_IN && !$request->session()->has('impersonate_original_id') ? $request->user() : null;
        if (!$request->isMethod('POST') && !$user->is($now) && ($now || !PortalPass::fromUs($request))) {
            PortalPass::wait($token, $pass);

            return response()->view('auth.enter', ['name' => $user->name, 'email' => $user->email, 'now' => $now?->email, 'viewing' => $pass['kind'] === PortalPass::VIEW_AS])
                ->header('Cache-Control', 'no-store, private');
        }
        if (!PortalPass::take($token)) {
            return $this->turnedAway($request);
        }

        return $pass['kind'] === PortalPass::VIEW_AS
            ? $this->viewAs($request, $user, $pass, $sanctions)
            : $this->signIn($request, $user, $pass, $sanctions);
    }

    /** "Back to my account", and "Sign out" while looking at somebody's portal: only this visit ends. */
    public function leave(Request $request): RedirectResponse
    {
        $viewed = $request->user();
        $this->forget($request);

        return $viewed?->hasRole('fellow') ? redirect()->route('admin.fellows.show', $viewed) : redirect()->route('admin.fellows.index');
    }

    private function signIn(Request $request, User $user, array $pass, SanctionService $sanctions): RedirectResponse
    {
        if (Portals::seat($user) !== Portals::here()) {
            return $this->turnedAway($request);
        }
        if ($blocked = $sanctions->blockedMessage($user)) {
            return redirect()->route('login')->withErrors(['email' => $blocked]);
        }
        if (!$user->is($request->user()) || $request->session()->has('impersonate_original_id')) {
            $this->forget($request);
            Auth::guard('web')->login($user, (bool) ($pass['remember'] ?? false));
        }
        foreach ($pass['flash'] ?? [] as $key => $value) {
            $request->session()->flash($key, $value);
        }

        return redirect()->to($pass['to'] ?? PortalHome::url($user));
    }

    private function viewAs(Request $request, User $user, array $pass, SanctionService $sanctions): RedirectResponse
    {
        $admin = User::find($pass['by']);
        if (!$admin || !$admin->hasRole('admin') || $user->hasRole('admin') || $sanctions->blockedMessage($admin) !== null) {
            return $this->turnedAway($request);
        }
        $this->forget($request);
        // The visit lasts as long as the admin is signed in at their own address (EnsureAccountUsable).
        $request->session()->put(['impersonate_original_id' => $admin->id, 'impersonate_session' => $pass['session']]);
        Auth::guard('web')->login($user);

        return redirect()->to(PortalHome::url($user))->with('success', 'You are now viewing the portal as ' . $user->name . '.');
    }

    /** Whoever was signed in here before is not any more, on this device only: logout() would sign them out on all of them. */
    private function forget(Request $request): void
    {
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    private function turnedAway(Request $request): RedirectResponse
    {
        return $request->user()
            ? redirect()->to(PortalHome::url($request->user()))->with('warning', 'That did not open. Go back and press the button again. You are still in the account of ' . $request->user()->name . '.')
            : redirect()->route('login')->with('status', 'Please sign in here.');
    }
}
