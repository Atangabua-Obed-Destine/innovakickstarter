<?php

/*
 * The fellow portal as an installable app (App\Http\Controllers\PwaController).
 */
return [
    // The kill switch. A service worker lives on the fellow's phone, so a bad one can't be
    // fixed by a deploy alone: with PWA_ENABLED=false phones receive a worker that deletes
    // its caches and removes itself on the next visit.
    'enabled' => (bool) env('PWA_ENABLED', true),

    // Raise it to make phones drop every saved file. A new build does that by itself.
    'version' => env('PWA_VERSION', '1'),

    'name' => 'IKS Career Capital',
    'short_name' => 'IKS',
    'theme_color' => '#0f172a',
];
