<?php

namespace App\Support;

/**
 * Random, non-guessable codes from a CSPRNG in Crockford base-32
 * (no I, L, O, U — easy to read and dictate). 5 bits per character.
 */
final class RandomCode
{
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    public static function crockford(int $length): string
    {
        $code = '';
        for ($i = 0; $i < $length; $i++) {
            $code .= self::ALPHABET[random_int(0, 31)];
        }

        return $code;
    }

    /**
     * One character per byte (5 of its 8 bits).
     */
    public static function fromBytes(string $bytes): string
    {
        return implode('', array_map(fn (string $byte): string => self::ALPHABET[ord($byte) & 31], $bytes === '' ? [] : str_split($bytes)));
    }
}
