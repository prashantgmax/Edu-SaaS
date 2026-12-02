<?php

namespace App\Support;

/**
 * Mobile number normalization to E.164 (e.g. +919876543210).
 *
 * Accepted inputs: "+91 98765-43210", "0091 9876543210", "09876543210",
 * "919876543210" and a bare 10-digit number, which gets the configured
 * default country code (eams.default_country_code, +91).
 */
final class PhoneNumber
{
    public const E164 = '/^\+[1-9]\d{7,14}$/';

    public static function normalize(?string $input): ?string
    {
        if ($input === null) {
            return null;
        }

        $value = trim($input);
        if ($value === '' || preg_match('/[^\d\s\-().+]/', $value) === 1) {
            return null;
        }

        $hasPlus = str_starts_with($value, '+');
        $digits = preg_replace('/\D/', '', $value) ?? '';

        if (! $hasPlus && str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
            $hasPlus = true;
        }

        $countryCode = ltrim((string) config('eams.default_country_code', '+91'), '+');

        if (! $hasPlus) {
            if (strlen($digits) === 11 && $digits[0] === '0') {
                $digits = substr($digits, 1);         // trunk prefix 0
            }

            if (strlen($digits) === 10) {
                $digits = $countryCode.$digits;
            } elseif (! (strlen($digits) === 10 + strlen($countryCode) && str_starts_with($digits, $countryCode))) {
                return null;
            }
        }

        $e164 = '+'.$digits;

        if (preg_match(self::E164, $e164) !== 1) {
            return null;
        }

        // Indian numbers must be 10-digit mobiles starting 6–9.
        if (str_starts_with($e164, '+91') && preg_match('/^\+91[6-9]\d{9}$/', $e164) !== 1) {
            return null;
        }

        return $e164;
    }
}
