<?php

namespace App\Support;

/** Links that open a WhatsApp chat. Numbers here are often written the local way, without 237. */
class WhatsApp
{
    public static function link(?string $phone, string $text = ''): ?string
    {
        $digits = preg_replace('/^00/', '', preg_replace('/\D/', '', (string) $phone));
        if (preg_match('/^[26]\d{8}$/', $digits)) {
            $digits = '237' . $digits;
        }

        return strlen($digits) < 10 ? null : "https://wa.me/{$digits}" . ($text !== '' ? '?text=' . rawurlencode($text) : '');
    }
}
