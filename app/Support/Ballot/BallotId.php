<?php

namespace App\Support\Ballot;

/**
 * Ballot record identifiers (SRS §11.2).
 *
 * A random RFC 4122 version-4 UUID built directly from random_bytes() (CSPRNG).
 * Deliberately NOT Str::uuid() (its factory can be swapped globally), NOT
 * Str::orderedUuid(), NOT the HasUuids trait (UUIDv7, time-ordered) and NOT
 * HasVersion4Uuids (timestamp-prefixed): ballot ids must carry no ordering or
 * timing information that could correlate a ballot with a voter.
 */
final class BallotId
{
    public const PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    public static function generate(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40); // version 4
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80); // RFC 4122 variant

        $hex = bin2hex($bytes);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12),
        );
    }

    public static function isValid(string $id): bool
    {
        return preg_match(self::PATTERN, $id) === 1;
    }
}
