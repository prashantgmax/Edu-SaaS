<?php

namespace App\Support;

/**
 * CSV / Excel formula-injection protection (roadmap Phase 10, risk R-09).
 * A value a spreadsheet could run as a formula gets a leading apostrophe;
 * control characters are removed. Plain international phone numbers
 * ("+919876543210") cannot do anything and stay readable.
 */
final class SpreadsheetSafe
{
    public static function text(mixed $value): string
    {
        $raw = (string) $value;
        $text = (string) preg_replace('/[^\P{Cc}\n]/u', '', $raw);

        // Judge the original too: a leading tab / carriage return is itself a trigger.
        $dangerous = preg_match('/^[=+\-@\t\r\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}]/u', $raw) === 1
            || preg_match('/^[=+\-@\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}]/u', ltrim($text)) === 1;

        return $dangerous && preg_match('/^\+\d{7,15}$/', $text) !== 1 ? "'".$text : $text;
    }
}
