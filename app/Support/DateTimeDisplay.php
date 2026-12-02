<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Converts stored (UTC) timestamps to the organization's display timezone,
 * and display-timezone input back to UTC for storage (C-26).
 */
final class DateTimeDisplay
{
    public static function timezone(): string
    {
        return (string) config('eams.display_timezone', 'Asia/Kolkata');
    }

    /**
     * Format a stored timestamp for display. $format is a key of
     * config('eams.formats') (date, datetime, time) or a PHP date format.
     */
    public static function format(?DateTimeInterface $value, string $format = 'datetime'): string
    {
        if ($value === null) {
            return '';
        }

        $pattern = (string) config("eams.formats.{$format}", $format);
        $display = self::toDisplay($value);

        // AM / PM in our own words: Carbon's Hindi calls 10:00 AM "noon",
        // which must not happen with a deadline.
        $halfDay = __($display->hour < 12 ? 'common.time.am' : 'common.time.pm');

        return str_replace("\x01", $halfDay, $display->translatedFormat((string) preg_replace('/(?<!\x5C)[Aa]/', "\x01", $pattern)));
    }

    public static function toDisplay(DateTimeInterface $value): CarbonImmutable
    {
        return CarbonImmutable::instance($value)->setTimezone(self::timezone());
    }

    /**
     * Interpret a wall-clock value entered in the display timezone and return
     * the equivalent UTC instant for storage.
     */
    public static function fromDisplayInput(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value, self::timezone())->utc();
    }
}
