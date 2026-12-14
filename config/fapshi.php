<?php

/*
|--------------------------------------------------------------------------
| Fapshi: online Mobile Money (MTN and Orange) payment of fees
|--------------------------------------------------------------------------
|
| https://docs.fapshi.com
|
| These are defaults only. Admins set the real values on Admin → Integrations
| (stored encrypted in the database), which override these at runtime. Each
| Fapshi "service" has its own apiuser/apikey; sandbox and live keys are not
| interchangeable (sandbox keys start with FAK_TEST_).
|
| The base URL is NOT configured: it follows the environment (see
| FapshiClient::baseUrl), so switching to live can never leave requests going
| to the sandbox host.
|
*/

return [

    // '1' or '0' (a select on the Integrations page).
    'enabled' => env('FAPSHI_ENABLED') ? '1' : '0',

    // sandbox | live
    'environment' => env('FAPSHI_ENV', 'sandbox'),

    'api_user' => env('FAPSHI_API_USER'),
    'api_key' => env('FAPSHI_API_KEY'),

    // Fapshi's webhook is unsigned: it only echoes this secret in an
    // x-wh-secret header. It is used as a nudge to re-check payment-status,
    // never trusted on its own.
    'webhook_secret' => env('FAPSHI_WEBHOOK_SECRET'),

    // Gateway commission passed on to the payer, as a percentage of the fee.
    // 0 means the platform absorbs it.
    'surcharge_percent' => env('FAPSHI_SURCHARGE_PERCENT', '0'),

    'http_timeout' => (int) env('FAPSHI_HTTP_TIMEOUT', 20),

    // Fapshi's own limits: a payment link dies after 24 hours, and
    // payment-status allows 6 calls a minute per transaction.
    'link_lifetime_hours' => 24,

    // Fapshi refuses anything under 100 XAF and requires a whole number.
    'minimum_amount' => 100,

];
