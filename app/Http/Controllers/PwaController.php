<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * The fellow portal as an installable app: the manifest, the service worker and the offline page.
 *
 * Served by routes because the addresses depend on APP_URL (a sub-folder locally, the root in
 * production). Fellow pages live at the root, so the worker's scope is the whole site; the worker
 * itself stays out of admin, recruiter and mentor pages, and never stores a page of anybody's.
 */
class PwaController extends Controller
{
    public function manifest(): JsonResponse
    {
        return response()->json([
            'id' => $this->scope(),
            'name' => config('pwa.name'),
            'short_name' => config('pwa.short_name'),
            'description' => 'Your lessons, practice and daily tasks at I-nnova Kickstarter.',
            'start_url' => route('dashboard'),
            'scope' => $this->scope(),
            'display' => 'standalone',
            'theme_color' => config('pwa.theme_color'),
            'background_color' => config('pwa.theme_color'),
            'icons' => array_map(fn ($i) => ['src' => self::icon($i[0]), 'sizes' => $i[1], 'type' => 'image/png', 'purpose' => $i[2]], [
                ['icon-192.png', '192x192', 'any'], ['icon-512.png', '512x512', 'any'], ['icon-maskable-512.png', '512x512', 'maskable'],
            ]),
            // Press and hold the icon on Android, right-click on a computer.
            'shortcuts' => [
                ['name' => 'My next task', 'url' => route('today.next')],
                ['name' => 'Curriculum', 'url' => route('curriculum.index')],
                ['name' => 'Practice Lab', 'url' => route('practice.index')],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_SLASHES);
    }

    public function serviceWorker(): Response
    {
        return response(view('pwa.sw', [
            'enabled' => config('pwa.enabled'),
            'version' => $this->version(),
            'base' => $this->scope(),
            'offlineUrl' => route('pwa.offline'),
            'precache' => [route('pwa.offline'), self::icon('icon-192.png')],
            'icon' => self::icon('icon-192.png'),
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
