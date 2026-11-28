<?php

namespace App\Support;

use App\Services\DetectiveService;

/**
 * Lab answers (flags like IKS{...}, or values found by analysis: an IP, a username, a count,
 * a hash). Answers are normalised the same way when importing and when checking, then
 * compared as HMAC-SHA256 hashes keyed with the app key and a per-activity salt: the plain
 * answer is never stored, and a leaked hash cannot be brute-forced without the app key.
 */
class LabAnswer
{
    public const MODES = ['exact', 'case_insensitive', 'ip', 'number', 'hash_lower'];

    public static function normalize(string $value, string $mode): string
    {
        $v = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $value) ?? $value);

        return match ($mode) {
            'case_insensitive' => mb_strtolower(preg_replace('/\s+/u', ' ', $v) ?? $v),
            'ip' => self::ip($v),
            'number' => self::number($v),
            'hash_lower' => strtolower(preg_replace('/[\s:]/', '', preg_replace('/^0x/i', '', $v) ?? $v) ?? $v),
            default => $v,
        };
    }

    public static function hash(string $normalized, string $salt): string
    {
        return hash_hmac('sha256', $salt . "\n" . $normalized, (string) config('app.key'));
    }

    /** Does a typed answer match one of the stored hashes? */
    public static function matches(string $value, string $mode, array $hashes, string $salt): bool
    {
        $mine = self::hash(self::normalize($value, $mode), $salt);
        foreach ($hashes as $h) {
            if (is_string($h) && hash_equals($h, $mine)) {
                return true;
            }
        }

        return false;
    }

    /** 010.000.000.001 and 10.0.0.1 are the same IPv4; IPv6 is compared in its short form. */
    protected static function ip(string $v): string
    {
        $v = strtolower(trim($v, " []\t"));
        if (preg_match('/^(\d{1,3})\.(\d{1,3})\.(\d{1,3})\.(\d{1,3})$/', $v, $m)) {
            $parts = array_map('intval', array_slice($m, 1));
            if (max($parts) <= 255) {
                return implode('.', $parts);
            }
        }
        if (filter_var($v, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return (string) inet_ntop(inet_pton($v));
        }

        return $v;
    }

    /** "1,250", "1 250" and "1250.0" are the same number. */
    protected static function number(string $v): string
    {
        $clean = str_replace([' ', ',', "\u{00A0}", "\u{202F}"], '', $v);

        return is_numeric($clean) ? DetectiveService::canonicalNumber((float) $clean) : mb_strtolower($v);
    }
}
