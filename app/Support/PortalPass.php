<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * A one-time pass that carries a sign-in from one of our addresses to another.
 *
 * Each address keeps its own session, so an admin who signed in at the portal's address, or opened a fellow's
 * account at the admin address, would arrive as a stranger. The pass is random, works once, for one minute, in
 * the browser it was made for, and by itself only when that browser comes straight from one of our own pages:
 * otherwise a link in a message could put somebody into an account that is not theirs.
 */
class PortalPass
{
    public const SIGN_IN = 'sign-in';
    public const VIEW_AS = 'view-as';

    private const SECONDS = 60;

    /**
     * The address that takes the pass.
     *
     * @param array $grant kind and user; for view-as also by (the admin) and session (theirs);
     *                     for sign-in also remember, to (the page they want) and flash (what the page before wanted to say)
     */
    public static function issue(string $which, array $grant, Request $request): string
    {
        $token = Str::random(48);
        Cache::put(self::key($token), $grant + ['at' => $which, 'browser' => self::browser($request)], self::SECONDS);

        return Portals::at($which, fn () => route('portal.enter', $token));
    }

    /** What it allows; null when it is used, old, for another address, brought by another browser or from another site. */
    public static function look(string $token, Request $request): ?array
    {
        $grant = strlen($token) === 48 && $request->header('Sec-Fetch-Site') !== 'cross-site' ? Cache::get(self::key($token)) : null;

        return is_array($grant) && $grant['at'] === Portals::of($request) && hash_equals($grant['browser'], self::browser($request)) ? $grant : null;
    }

    /**
     * Does this visit come from the portal or from the admin side? If the browser does not say so, the person is asked first.
     * Not the website: other people's shops live below innovakickstarter.com and can put a cookie of theirs there.
     */
    public static function fromUs(Request $request): bool
    {
        $from = parse_url((string) $request->header('Referer')) ?: [];
        $host = strtolower(($from['host'] ?? '') . (isset($from['port']) ? ':' . $from['port'] : ''));

        return in_array($host, array_map(fn ($w) => strtolower(Portals::name($w)), [Portals::APP, Portals::ADMIN]), true)
            && $request->header('Sec-Fetch-Site', 'same-site') === 'same-site';
    }

    /** Uses it up: true for the first one who asks, even when two ask at the same moment. */
    public static function take(string $token): bool
    {
        $first = Cache::add(self::key($token) . ':used', true, self::SECONDS * 5);
        Cache::forget(self::key($token));

        return $first;
    }

    /** Time to read the question, once: opening the link again and again does not keep it alive. */
    public static function wait(string $token, array $grant): void
    {
        if (!isset($grant['asked'])) {
            Cache::put(self::key($token), $grant + ['asked' => true], self::SECONDS * 3);
        }
    }

    /** Device and system, without the version of the browser: inside an installed app the rest can differ. */
    private static function browser(Request $request): string
    {
        $agent = (string) $request->userAgent();

        return hash('sha256', preg_match('/\(([^)]*)\)/', $agent, $m) ? $m[1] : $agent);
    }

    private static function key(string $token): string
    {
        return 'portal-pass:' . hash('sha256', $token);
    }
}
