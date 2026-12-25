<?php

namespace App\Http\Middleware;

use App\Support\PortalMove;
use App\Support\Portals;
use Closure;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends a page visit to the address the page lives at (config/portals.php, App\Support\Portals).
 *
 * Only page visits move. A form that is sent, a background request and a webhook are answered where they arrive:
 * a redirected form comes in empty.
 *
 * First in the web group, so an address that only passes people on makes no session and no cookies.
 * Temporary (302) redirects: a browser remembers a permanent one for good, and this must be possible to switch off.
 */
class PortalHosts
{
    /** Where the app that was installed from the old address opens: its first page and its shortcuts. */
    private const OLD_APP = ['dashboard', 'today.next', 'curriculum.index', 'practice.index'];

    public function handle(Request $request, Closure $next): Response
    {
        if (!Portals::on() || !$request->route()) {
            return $next($request);
        }
        $here = Portals::of($request);

        // Browsers say what a request is for; an older one leaves it out.
        $visit = in_array($request->method(), ['GET', 'HEAD'], true) && !$request->ajax() && !$request->expectsJson()
            && $request->header('Sec-Fetch-Mode', 'navigate') === 'navigate';
        if ($visit && ($to = Portals::target($request->route(), $here)) !== $here) {
            $url = Portals::base($to) . $request->getRequestUri();

            return $here === Portals::SITE ? $this->fromTheOldAddress($request, $url) : redirect()->away($url);
        }

        $remember = null;
        if (in_array($here, [Portals::APP, Portals::ADMIN], true) && $request->isSecure()) {
            // Other people's shops live below innovakickstarter.com. A cookie whose name starts with __Host- can only be set by this
            // very address: so the one of the session is called, and "Keep me signed in", which only changes its name on the way.
            config(['session.cookie' => '__Host-iks-session', 'session.secure' => true, 'session.domain' => null, 'session.path' => '/']);
            $remember = auth()->guard('web')->getRecallerName(); // after config(): this starts the session with its name
            $own = $request->cookies->get('__Host-' . $remember);
            $request->cookies->remove($remember);
            if ($own !== null) {
                $request->cookies->set($remember, $own);
            }
        }

        $response = $next($request);

        foreach ($remember ? $response->headers->getCookies() : [] as $c) {
            if ($c->getName() === $remember) {
                $response->headers->removeCookie($remember, $c->getPath(), $c->getDomain());
                $response->headers->setCookie(Cookie::create('__Host-' . $remember, $c->getValue(), $c->getExpiresTime(), '/', null, true, true, false, 'lax'));
            }
        }
        if ($here === Portals::SITE && $response instanceof JsonResponse) {
            // A page from before the change is still open here. Its browser lets it send nowhere else, and a visit from here is taken along.
            $response->setContent(str_replace([Portals::name(Portals::APP), Portals::name(Portals::ADMIN)], Portals::name(Portals::SITE), (string) $response->getContent()));
        }
        if ($here === Portals::SITE && !$request->isMethod('GET') && $response instanceof RedirectResponse
            && ($pass = PortalMove::form($request, $response->getTargetUrl()))) {
            $response->setTargetUrl($pass);
        }
        if ($here !== Portals::SITE) {
            $response->headers->set('X-Robots-Tag', 'noindex'); // the landing page is what people should find
        }

        return $response;
    }

    private function fromTheOldAddress(Request $request, string $url): Response
    {
        $app = $request->routeIs(self::OLD_APP);
        $go = fn (?string $pass) => $pass || $app
            ? response()->view('portal.moved', ['to' => $pass ?? $url, 'app' => $app, 'again' => $request->getRequestUri()])->header('Cache-Control', 'no-store, private')
            : redirect()->away($url);

        if (!$request->cookies->has(config('session.cookie')) && !$request->cookies->has(auth()->guard('web')->getRecallerName())) {
            return $go(null); // nobody we know: no session is made for them
        }

        return (new Pipeline(app()))->send($request)
            ->through([EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class])
            ->then(fn (Request $request) => $go(PortalMove::visit($request, $url)));
    }
}
