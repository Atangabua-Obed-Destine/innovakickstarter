<?php

/*
|--------------------------------------------------------------------------
| The website, the portal and the admin side, each at its own address
|--------------------------------------------------------------------------
|
| With these set, the same application answers at three addresses:
|
|   site   https://innovakickstarter.com        landing page, public pages, webhooks
|   app    https://app.innovakickstarter.com    sign-in, sign-up and every portal but the admins'
|   admin  https://admin.innovakickstarter.com  the admins
|
| A browser treats each address as a site of its own: each can be installed as an
| app with its own name and icon, and each keeps its own sign-in. Which page
| belongs where is decided in App\Support\Portals; App\Http\Middleware\PortalHosts
| sends a page visit to the right address.
|
| Leave one of them empty (as on every local copy) and nothing moves.
|
| Write whole addresses, with https:// and without a slash at the end, and set
| them only once both names lead to this server and have a certificate: a redirect
| to an address that does not answer takes the portal down. Never set
| SESSION_DOMAIN for this: other people's shops live below innovakickstarter.com.
|
| It is on the moment the three values are saved in .env (the configuration is not
| cached), so: publish the code and run its migrations first, check that both
| names answer over https, save the values, restart the queue worker at once. To
| go back, empty the values and restart the worker.
|
*/

return [
    'site' => env('PORTAL_SITE_URL'),
    'app' => env('PORTAL_APP_URL'),
    'admin' => env('PORTAL_ADMIN_URL'),

    // Until this day the sign-in page says that the address is new, and each browser brings along, once, what it kept at the old one.
    'new_until' => '2027-03-01',
];
