<?php

namespace App\Http\Controllers;

use App\Support\Portals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * The portal as an installable app: the manifest, the service worker and the offline page.
 *
 * Served by routes because the addresses depend on APP_URL (a sub-folder locally, the root in
 * production). Portal pages live at the root, so the worker's scope is the whole address; it never
 * stores a page of anybody's.
 *
 * With an address each (config/portals.php) there are two apps, installed side by side: IKS at the
 * portal's address, for everybody who works there, and IKS Admin at the admins'. While everything is at
 * one address there is only the fellows' app, and the worker stays out of the other sides.
 */
class PwaController extends Controller
{
    public function manifest(): JsonResponse
    {
        abort_if(Portals::here() === Portals::SITE, 404); // nothing to install at the website's address
        $app = self::app();

        return response()->json([
            'id' => $this->scope(),
            'name' => $app['name'],
            'short_name' => $app['short_name'],
            'description' => $app['description'],
            'start_url' => $app['start'],
            'scope' => $this->scope(),
            'display' => 'standalone',
            'theme_color' => config('pwa.theme_color'),
            'background_color' => config('pwa.theme_color'),
            'icons' => array_map(fn ($i) => ['src' => self::icon($i[0]), 'sizes' => $i[1], 'type' => 'image/png', 'purpose' => $i[2]], [
                [$app['icons'] . '-192.png', '192x192', 'any'], [$app['icons'] . '-512.png', '512x512', 'any'], [$app['icons'] . '-maskable-512.png', '512x512', 'maskable'],
            ]),
            // Press and hold the icon on Android, right-click on a computer.
            'shortcuts' => array_map(fn ($name, $route) => ['name' => $name, 'url' => route($route)], array_keys($app['shortcuts']), $app['shortcuts']),
        ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_SLASHES);
    }

    /** The manifest of this visitor's app: one app for everybody at an address, with shortcuts to pages they can open. */
    public static function manifestUrl(): string
    {
        $role = Portals::on() && !Portals::isAdmin() ? auth()->user()?->role->value : null;

        return route('pwa.manifest', $role ? ['for' => $role] : []);
    }

    /** The app that belongs to the address the visitor is at: its names, icons, first page and shortcuts. */
    public static function app(): array
    {
        return Portals::isAdmin() ? [
            'name' => config('pwa.admin.name'),
            'short_name' => config('pwa.admin.short_name'),
            'description' => 'For the I-NNOVA team: fellows, reviews, support and fees.',
            'icons' => 'admin',
            'touch' => 'admin-touch-icon.png',
            'start' => route('admin.dashboard'),
            'shortcuts' => ['Work to review' => 'admin.curriculum.reviews', 'Support' => 'admin.support.index', 'Fellows' => 'admin.fellows.index'],
        ] : [
            'name' => Portals::on() ? config('pwa.short_name') : config('pwa.name'), // next to "IKS Admin"
            'short_name' => config('pwa.short_name'),
            'description' => 'Your lessons, practice and daily tasks at I-nnova Kickstarter.',
            'icons' => 'icon',
            'touch' => 'apple-touch-icon.png',
            'start' => route('dashboard'), // sends everybody who is not a fellow to their own first page
            'shortcuts' => match (Portals::on() ? request()->query('for') : 'fellow') {
                'fellow' => ['My next task' => 'today.next', 'Curriculum' => 'curriculum.index', 'Practice Lab' => 'practice.index'],
                'mentor' => ['Interviews' => 'mentor.interviews', 'My free times' => 'mentor.availability'],
                'recruiter' => ['Find talent' => 'recruiter.marketplace.index', 'My shortlist' => 'recruiter.shortlist.index'],
                default => ['Notifications' => 'notifications.index'],
            },
        ];
    }

    public function serviceWorker(): Response
    {
        $icon = self::icon(self::app()['icons'] . '-192.png');

        return response(view('pwa.sw', [
            'enabled' => config('pwa.enabled'),
            // The website's address had the app before the portal got its own: what is left there only passes notifications on.
            'retired' => Portals::here() === Portals::SITE,
            'ours' => Portals::on() ? [Portals::base(Portals::APP) . '/', Portals::base(Portals::SITE) . '/'] : [$this->scope()],
            'others' => Portals::on() ? null : 'admin|recruiter|mentor',
            'version' => $this->version(),
            'base' => $this->scope(),
            'offlineUrl' => route('pwa.offline'),
            'precache' => [route('pwa.offline'), $icon],
            'icon' => $icon,
        ])->render(), 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            // Nothing may hold on to the worker itself, or the kill switch could not reach a phone.
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ]);
    }

    public function offline(): Response
    {
        return response()->view('pwa.offline');
    }

    /** Hands what this browser kept at the website's address over to the portal's, inside an unseen frame there. */
    public function carry(): Response
    {
        abort_unless(Portals::here() === Portals::SITE, 404);
        $app = Portals::base(Portals::APP);

        return response()->view('portal.carry', ['app' => $app])->header('Content-Security-Policy', "frame-ancestors $app")->header('Cache-Control', 'no-store');
    }

    /** An icon's address, with its date: a phone keeps an icon until the address changes. */
    public static function icon(string $file): string
    {
        return asset('pwa/' . $file) . '?v=' . (@filemtime(public_path('pwa/' . $file)) ?: 1);
    }

    /** Changes with every new build or offline page, so phones drop old files by themselves after a deploy. */
    protected function version(): string
    {
        $files = array_filter([public_path('build/manifest.json'), resource_path('views/pwa/offline.blade.php')], 'is_file');

        return config('pwa.version') . '-' . substr(md5(implode('', array_map('md5_file', $files))), 0, 8);
    }

    protected function scope(): string
    {
        return rtrim(url('/'), '/') . '/';
    }
}
