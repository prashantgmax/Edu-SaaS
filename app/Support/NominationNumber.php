<?php

namespace App\Support;

/**
 * Unique Nomination ID (SRS §9.2 step 5): PREFIX-XXXXXXXXXX, 50 random bits in
 * Crockford base-32, so it cannot be guessed or enumerated. Uniqueness is
 * enforced by the database; callers retry on a collision. The format is
 * interim until BD-04 is decided.
 */
final class NominationNumber
{
    public static function generate(): string
    {
        $prefix = strtoupper((string) config('elections.nomination.id_prefix', 'NOM'));
        $random = RandomCode::crockford(max(8, (int) config('elections.nomination.id_random_length', 10)));

        return $prefix === '' ? $random : $prefix.'-'.$random;
    }
}
