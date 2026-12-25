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
    'theme_color' => '#08070d',

    // The admins' own app, once they have an address of their own (config/portals.php).
    'admin' => ['name' => 'IKS Admin', 'short_name' => 'IKS Admin'],

    // Phone notifications (App\Services\PushService). Off until both keys are in .env; make them with
    // `php artisan push:keys` (it writes them to .env and never prints them).
    'push' => [
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        'subject' => env('VAPID_SUBJECT', env('APP_URL', 'https://innovakickstarter.com')),
        // The evening reminder, in Cameroon time.
        'reminder_at' => env('PUSH_REMINDER_AT', '19:00'),
    ],
];
