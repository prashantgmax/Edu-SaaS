<?php

namespace App\Support;

use InvalidArgumentException;
use NumberFormatter;

/**
 * Money handling without floating point (amounts are DECIMAL(12,2) strings).
 *
 * Input is accepted only as plain digits with up to two decimals; arithmetic
 * and comparisons use bcmath. Amounts are never hardcoded — they come from
 * administrator configuration (membership plans, nomination fees).
 */
final class Money
{
    /** DECIMAL(12,2): up to 10 integer digits and 2 decimals, no sign. */
    public const PATTERN = '/^\d{1,10}(\.\d{1,2})?$/';

    public static function isValid(mixed $input): bool
    {
        return is_string($input) && preg_match(self::PATTERN, trim($input)) === 1;
    }

    /**
     * "100" → "100.00", "0.5" → "0.50", "007" → "7.00".
     */
    public static function normalize(string $input): string
    {
        $input = trim($input);

        if (! self::isValid($input)) {
            throw new InvalidArgumentException('Invalid amount.');
        }

        return bcadd($input, '0', 2);
    }

    public static function isZero(string $amount): bool
    {
        return bccomp(self::normalize($amount), '0', 2) === 0;
    }

    public static function equals(string $a, string $b): bool
    {
        return bccomp(self::normalize($a), self::normalize($b), 2) === 0;
    }

    /**
     * "500.50" → 50050 (paise). Gateways work in the smallest currency unit.
     */
    public static function toMinorUnits(string $amount): int
    {
        return (int) bcmul(self::normalize($amount), '100', 0);
    }

    /**
     * 50050 → "500.50".
     */
    public static function fromMinorUnits(int $minor): string
    {
        if ($minor < 0) {
            throw new InvalidArgumentException('Invalid amount.');
        }

        return bcdiv((string) $minor, '100', 2);
    }

    /**
     * Display only (e.g. "₹1,250.00"); Indian digit grouping, Latin digits.
     */
    public static function format(string $amount, ?string $currency = null): string
    {
        $currency ??= (string) config('eams.currency', 'INR');
        $formatter = new NumberFormatter('en_IN', NumberFormatter::CURRENCY);

        $formatted = $formatter->formatCurrency((float) self::normalize($amount), $currency);

        return $formatted === false ? $currency.' '.self::normalize($amount) : $formatted;
    }
}
