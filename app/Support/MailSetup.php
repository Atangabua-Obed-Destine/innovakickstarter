<?php

namespace App\Support;

use App\Models\AdminSetting;

/** Whether emails really leave this server. With the "log" mailer Laravel only writes them to a file. */
class MailSetup
{
    public static function works(): bool
    {
        $from = (string) config('mail.from.address');

        return !in_array(config('mail.default'), [null, 'log', 'array'], true)
            && $from !== '' && !str_ends_with($from, '@example.com');
    }

    /** New accounts confirm their email only if the team asks for it and the email can arrive. Otherwise nobody could get in. */
    public static function confirmsAddresses(): bool
    {
        return self::works() && AdminSetting::get('email_verification_required', true);
    }
}
