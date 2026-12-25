<?php

/*
 * WhatsApp notices through Meta's Cloud API. Off until an admin has entered the keys on
 * Admin → WhatsApp; values saved there override these (App\Services\Integrations\IntegrationSettings).
 */
return [
    // off: nothing is sent and nobody is asked | test: only people of the team | on: everybody who agreed
    'mode' => env('WHATSAPP_MODE', 'off'),
    'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
    'account_id' => env('WHATSAPP_ACCOUNT_ID'),
    'token' => env('WHATSAPP_TOKEN'),
    'app_secret' => env('WHATSAPP_APP_SECRET'),
    'version' => env('WHATSAPP_API_VERSION', 'v27.0'),

    // Cameroon time. Between these hours nothing goes out by itself; it waits for the morning.
    'timezone' => 'Africa/Douala',
    'quiet_from' => 20,
    'quiet_to' => 7,

    // Minutes a notice waits, so that somebody who reads it in the portal gets no second message.
    'wait' => 10,

    // Messages older than this are deleted (the privacy page says so).
    'keep_months' => 12,
];
