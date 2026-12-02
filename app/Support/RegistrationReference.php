<?php

namespace App\Support;

/**
 * Registration Reference (SRS §4.2 step 4): PREFIX-XXXXXXXXXX.
 *
 * The random part uses Crockford base-32 (no I, L, O, U — easy to read and
 * dictate) from a CSPRNG, so a reference cannot be guessed or enumerated.
 * 10 characters = 50 bits. Uniqueness is enforced by the database; the
 * caller retries on the (astronomically rare) collision.
 *
 * The format is interim until BD-04 is decided (config eams.registration).
 */
final class RegistrationReference
{
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    public static function generate(): string
    {
        $length = max(8, (int) config('eams.registration.reference_random_length', 10));
        $prefix = strtoupper((string) config('eams.registration.reference_prefix', 'REG'));

        $random = '';
        for ($i = 0; $i < $length; $i++) {
            $random .= self::ALPHABET[random_int(0, 31)];
        }

        return $prefix === '' ? $random : $prefix.'-'.$random;
    }

    public static function pattern(): string
    {
        $prefix = strtoupper((string) config('eams.registration.reference_prefix', 'REG'));
        $length = max(8, (int) config('eams.registration.reference_random_length', 10));

        return '/^'.($prefix === '' ? '' : preg_quote($prefix, '/').'-').'['.self::ALPHABET.']{'.$length.'}$/';
    }
}
