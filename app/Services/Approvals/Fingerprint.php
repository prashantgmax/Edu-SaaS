<?php

namespace App\Services\Approvals;

use BackedEnum;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Canonical form and hash of a subject's state: the same values always give
 * the same hash, whatever the key order.
 */
final class Fingerprint
{
    /**
     * @param  array<string, mixed>  $state
     */
    public static function of(array $state): string
    {
        return hash('sha256', json_encode(self::normalize($state), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
    }

    /**
     * Plain JSON values only: what is approved must be exactly what is stored.
     */
    public static function normalize(mixed $value): mixed
    {
        if (is_array($value)) {
            $value = array_map(self::normalize(...), $value);
            if (! array_is_list($value)) {
                ksort($value, SORT_STRING);
            }

            return $value;
        }

        return match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof DateTimeInterface => \DateTimeImmutable::createFromInterface($value)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            $value === null, is_scalar($value) => $value,
            default => throw new InvalidArgumentException('Only plain values can be part of an approval request.'),
        };
    }
}
