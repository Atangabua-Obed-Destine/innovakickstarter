<?php

namespace App\Support;

use App\Models\User;
use Closure;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * The three addresses of the platform (config/portals.php) and which page lives at which.
 *
 * Every route('...') gets the address of its page through root(), in a page as well as in a queued job,
 * so a link never depends on where the person was when it was made. url('...') and asset() stay at the
 * current address: use link() or at() where that would be wrong.
 */
class Portals
{
    public const SITE = 'site';
    public const APP = 'app';
    public const ADMIN = 'admin';

    /** Served at the portal and at the admin address, each with its own sign-in: password, bell, own profile ... */
    public const BOTH = 'both';

    /** Served wherever it is asked for. */
    public const ANY = 'any';

    /** Pages that are not decided by who may open them (the role in the route). */
    private const PLACES = [
        self::SITE => ['home', 'privacy', 'public.talent.directory', 'talent.profile', 'receipt.verify', 'attestation.*',
            'payments.fapshi.webhook', 'whatsapp.webhook', // what other companies call
            'portal.carry'],
        self::APP => ['register'],
        // A fellow opens their certificate, or a classmate's page, without leaving the portal; what is shared leads to the website: at().
        self::ANY => ['pwa.*', 'public.profile.show', 'certificates.show', 'storage.*'],
    ];

    /** While an admin works, a page both sides have can still be meant for a fellow: see at(). */
    private static ?string $at = null;

    public static function on(): bool
    {
        return filled(config('portals.site')) && filled(config('portals.app')) && filled(config('portals.admin'));
    }

    /** The whole address, without a slash at the end. */
    public static function base(string $which): string
    {
        return rtrim((string) config('portals.' . $which), '/');
    }

    /** What people read and type: app.innovakickstarter.com */
    public static function name(string $which): string
    {
        return (string) preg_replace('~^https?://~', '', self::base($which));
    }

    /** The address this request came to, or null for one we do not know (www., an IP address). */
    public static function of(Request $request): ?string
    {
        if (!self::on()) {
            return null;
        }
        $host = strtolower($request->getHttpHost());
        foreach ([self::APP, self::ADMIN, self::SITE] as $which) {
            if ($host === strtolower(self::name($which))) {
                return $which;
            }
        }

        return null;
    }

    public static function here(): ?string
    {
        return self::of(request());
    }

    /** The first weeks: people still have to learn that the portal has its own address. */
    public static function isNew(): bool
    {
        return self::here() === self::APP && now()->toDateString() < config('portals.new_until');
    }

    public static function isAdmin(): bool
    {
        return self::here() === self::ADMIN;
    }

    /** Where this account works: the admins at their own address, everybody else at the portal's. */
    public static function seat(User $user): string
    {
        // Somebody of the team who is also a fellow signs in at either, and works there as what they are there.
        return $user->hasRole('admin') && !(self::here() === self::APP && $user->hasRole('fellow')) ? self::ADMIN : self::APP;
    }

    /** SITE, APP, ADMIN, BOTH or ANY. The roles in the route decide; the few others are listed above. */
    public static function home(Route $route): string
    {
        $name = (string) $route->getName();
        foreach (self::PLACES as $which => $names) {
            if ($name !== '' && Str::is($names, $name)) {
                return $which;
            }
        }
        foreach ((array) $route->getAction('middleware') as $m) {
            if (is_string($m) && str_starts_with($m, 'role:')) {
                $roles = explode(',', substr($m, 5));

                return !in_array('admin', $roles, true) ? self::APP : (count($roles) === 1 ? self::ADMIN : self::BOTH);
            }
        }

        return self::BOTH;
    }

    /** The address a link to this route gets (URL::formatHostUsing). */
    public static function root(string $root, ?Route $route): string
    {
        if (!$route || !self::on()) {
            return $root;
        }
        $home = self::home($route);

        return self::base(match ($home) {
            self::BOTH => (self::$at ?? self::here()) === self::ADMIN ? self::ADMIN : self::APP,
            self::ANY => self::$at ?? self::here() ?? self::SITE,
            default => $home,
        });
    }

    /** Where a visit to this route belongs when it was asked for at $here. */
    public static function target(Route $route, ?string $here): string
    {
        $home = self::home($route);
        $door = in_array($here, [self::APP, self::ADMIN], true);

        return match (true) {
            $home === self::ANY => $here ?? self::SITE,
            $home === self::BOTH => $door ? $here : self::APP,
            // "/" at the portal and at the admin address is the way in, not the landing page (HomeController).
            $route->getName() === 'home' && $door => $here,
            default => $home,
        };
    }

    /**
     * Links for somebody who works at another address than the person making them:
     * Portals::at(Portals::APP, fn () => route('password.reset', $token)).
     */
    public static function at(string $which, Closure $links): mixed
    {
        $before = self::$at;
        self::$at = $which;
        try {
            return $links();
        } finally {
            self::$at = $before;
        }
    }

    /** The address of a path that has no route of its own; the current one while everything is at one address. */
    public static function link(string $which, string $path = '/'): string
    {
        $path = '/' . ltrim($path, '/');

        return self::on() ? rtrim(self::base($which) . $path, '/') : url($path);
    }

    /** The page somebody asked for before signing in, at the address they belong to; null when it is not for them. */
    public static function sameAt(string $which, ?string $url): ?string
    {
        [$route, $path] = self::read($url);

        return $route && $route->getName() !== 'home' && in_array(self::home($route), [self::BOTH, $which], true) ? self::base($which) . $path : null;
    }

    /**
     * A link that was stored (a notice, a message): at the address where its reader is signed in, whoever wrote it
     * and wherever. Older ones still have the website's address. Links to other sites stay as they are.
     */
    public static function forReader(?string $url): ?string
    {
        if (!self::on()) {
            // Switched off again: what was written meanwhile leads to app. and admin.
            return $url ? preg_replace('~^https?://(?:app|admin)\.' . preg_quote(self::bare(), '~') . '(?=[/?#]|$)~i', request()->root(), $url) : $url;
        }
        [$route, $path] = self::read($url);
        if ($route?->getName() === 'home') {
            return $url; // the website itself
        }

        return $route ? self::base(self::target($route, self::here())) . $path : $url;
    }

    /** @return array{?Route, string} the page behind one of our own links, and everything after the domain */
    private static function read(?string $url): array
    {
        $parts = $url && self::on() ? (parse_url($url) ?: []) : [];
        $host = strtolower(($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : ''));
        $ours = array_map(fn ($w) => strtolower(self::name($w)), [self::SITE, self::APP, self::ADMIN]);
        if (!$parts || !in_array(preg_replace('/^www\\./', '', $host), $ours, true)) {
            return [null, ''];
        }
        $path = '/' . ltrim($parts['path'] ?? '/', '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
        // Not match(): that would put this link's values into the route of the page being shown.
        $request = Request::create($path);
        $route = collect(app('router')->getRoutes()->get('GET'))->first(fn (Route $r) => $r->matches($request));

        return $route ? [$route, $path . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '')] : [null, '']; // a file, or a page that is gone
    }

    /** The page behind one of our own links, whatever its address; null for a file, another site or a page that is gone. */
    public static function routeOf(?string $url): ?Route
    {
        return self::read($url)[0];
    }

    /** Every way this page can have been written down so far. @return list<string> */
    public static function spellings(string $path): array
    {
        $path = '/' . ltrim($path, '/');

        return self::on() ? collect([self::SITE, self::APP, self::ADMIN])->flatMap(fn ($w) => ["https://" . self::name($w) . $path, "http://" . self::name($w) . $path])->all()
            : ['https://app.' . self::bare() . $path, 'https://admin.' . self::bare() . $path]; // from a time when it was on
    }

    private static function bare(): string
    {
        return (string) preg_replace('/^(www|app|admin)\./', '', request()->getHost());
    }

    /** The same page asked for at the website's address, which sends the visit on. */
    public static function viaSite(string $url): string
    {
        foreach (self::on() ? [self::APP, self::ADMIN] : [] as $which) {
            if (str_starts_with($url, self::base($which) . '/')) {
                return self::base(self::SITE) . substr($url, strlen(self::base($which)));
            }
        }

        return $url;
    }

    /** On a page of the website, for somebody who is still signed in there: the way that takes them along (App\Support\PortalMove). */
    public static function fromSite(string $url): string
    {
        return self::here() === self::SITE ? self::viaSite($url) : $url;
    }

    public static function boot(): void
    {
        URL::formatHostUsing(fn (string $root, ?Route $route = null) => self::root($root, $route));
        ResetPassword::createUrlUsing(fn (User $user, string $token) => self::at(self::seat($user), fn () => route('password.reset', ['token' => $token, 'email' => $user->email])));
    }
}
