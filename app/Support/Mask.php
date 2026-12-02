<?php

namespace App\Support;

/**
 * Masking helpers for showing or logging personal data safely (R-10).
 */
final class Mask
{
    /**
     * +919876543210 → +91******3210 ; 9876543210 → ******3210
     */
    public static function phone(?string $phone): string
    {
        if ($phone === null || $phone === '') {
            return '';
        }

        $digits = preg_replace('/\D/', '', $phone) ?? '';

        if (strlen($digits) <= 4) {
            return str_repeat('*', strlen($digits));
        }

        // Keep an international country code visible (+91), mask the national number.
        $countryCode = '';
        $national = $digits;
        if (str_starts_with($phone, '+') && strlen($digits) > 10) {
            $countryCode = '+'.substr($digits, 0, strlen($digits) - 10);
            $national = substr($digits, -10);
        }

        return $countryCode.str_repeat('*', strlen($national) - 4).substr($national, -4);
    }

    /**
     * someone@example.com → so*****@example.com
     */
    public static function email(?string $email): string
    {
        if ($email === null || ! str_contains($email, '@')) {
            return '';
        }

        [$local, $domain] = explode('@', $email, 2);
        $visible = mb_substr($local, 0, min(2, mb_strlen($local)));

        return $visible.str_repeat('*', max(mb_strlen($local) - mb_strlen($visible), 3)).'@'.$domain;
    }
}
