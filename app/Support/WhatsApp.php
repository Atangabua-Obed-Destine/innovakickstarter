<?php

namespace App\Support;

/** Links that open a WhatsApp chat. Numbers here are often written the local way, without 237. */
class WhatsApp
{
    public static function link(?string $phone, string $text = ''): ?string
    {
        $digits = self::plain($phone);

        return strlen($digits) < 10 ? null : "https://wa.me/{$digits}" . ($text !== '' ? '?text=' . rawurlencode($text) : '');
    }

    /** The number as Meta wants it: digits with the country code, or null when it cannot be a mobile number. */
    public static function digits(?string $phone): ?string
    {
        $digits = self::plain($phone);
        if (str_starts_with($digits, '237')) {
            return preg_match('/^2376\d{8}$/', $digits) ? $digits : null;
        }

        return preg_match('/^[1-9]\d{9,14}$/', $digits) ? $digits : null;
    }

    private static function plain(?string $phone): string
    {
        $digits = preg_replace('/^00/', '', preg_replace('/\D/', '', (string) $phone));

        return preg_match('/^[26]\d{8}$/', $digits) ? '237' . $digits : $digits;
    }
}
