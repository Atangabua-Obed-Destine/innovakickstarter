<?php

namespace App\Support;

use App\Models\User;
use App\Services\SanctionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The day the portal got its own address: whoever was signed in at the website's address goes on at the new one
 * with one tap instead of the password, and whoever had a page open there can still send it.
 */
class PortalMove
{
    private const KEY = 'portal_moved';

    /** Long enough to try again, short enough that signing out at the new address is not undone here. */
    private const SECONDS = 600;

    /** For a page visit at the old address: the address to go on to, signed in; null when they have to sign in. */
    public static function visit(Request $request, string $url): ?string
    {
        $session = $request->session();
        $guard = auth()->guard('web');
        $user = self::person($request);
        $before = $session->get(self::KEY);
        if (!$user || ($before && $before['at'] < time() - self::SECONDS)) {
            return null;
        }
        $before ??= ['at' => time(), 'remember' => $request->cookies->has($guard->getRecallerName())];
        $session->put(self::KEY, $before);
        cookie()->queue(cookie()->forget($guard->getRecallerName())); // from now on the new address remembers them

        return self::pass($request, $user, $url, $before['remember']);
    }

    /** For a form that was sent at the old address and leads on to a page of the portal: that page, with everything it was going to say. */
    public static function form(Request $request, string $url): ?string
    {
        $user = $request->hasSession() ? self::person($request) : null;
        $page = Portals::routeOf($url);
        if (!$user || !$page || $page->getName() === 'portal.enter' || Portals::home($page) === Portals::SITE) {
            return null;
        }
        $session = $request->session();
        $remember = $session->get(self::KEY)['remember'] ?? $request->cookies->has(auth()->guard('web')->getRecallerName());
        // The session was saved a moment ago: what was new in it is called old now.
        $says = array_intersect_key($session->all(), array_flip((array) $session->get('_flash.old', [])));

        return self::pass($request, $user, $url, (bool) $remember, $says);
    }

    /** They signed out: what this browser still has open at our other addresses must not let the next person on this computer in. */
    public static function left(User $user): void
    {
        if (!Portals::on()) {
            return;
        }
        Cache::put('portal-left:' . $user->id, true, now()->addMinutes((int) config('session.lifetime')));
        if (config('session.driver') === 'database') {
            // The same browser: by its name, and by its internet address too, unless they press it in a page from before the change.
            DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))->where('user_id', $user->id)
                ->where('user_agent', substr((string) request()->userAgent(), 0, 500))
                ->when(Portals::here() !== Portals::SITE, fn ($q) => $q->where('ip_address', request()->ip()))->delete();
        }
    }

    private static function person(Request $request): ?User
    {
        $user = $request->session()->has('impersonate_original_id') ? null : $request->user();

        return $user && !Cache::has('portal-left:' . $user->id) && app(SanctionService::class)->blockedMessage($user) === null ? $user : null;
    }

    private static function pass(Request $request, User $user, string $url, bool $remember, array $says = []): string
    {
        $seat = Portals::seat($user);

        return PortalPass::issue($seat, ['kind' => PortalPass::SIGN_IN, 'user' => $user->id, 'remember' => $remember,
            'to' => Portals::sameAt($seat, $url), 'flash' => $says], $request);
    }
}
