<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A display label typed by an administrator (master values, place names,
 * plan names): no control characters, and it may not start with a character
 * spreadsheets treat as a formula (= + - @) or with whitespace — so the value
 * stays safe when it is later exported to CSV / Excel.
 *
 * Devanagari combining marks and ZWJ / ZWNJ are allowed (Hindi text).
 * multiline: line breaks are allowed inside (addresses).
 */
class SafeLabel implements ValidationRule
{
    public const PATTERN = '/^[^=+\-@\s\p{Cc}][^\p{Cc}]*$/u';

    private const MULTILINE_PATTERN = '/^[^=+\-@\s\p{Cc}](?:[^\p{Cc}]|\n)*$/u';

    public function __construct(private readonly bool $multiline = false) {}

    public static function passes(mixed $value): bool
    {
        return is_string($value) && preg_match(self::PATTERN, $value) === 1;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $ok = $this->multiline
            ? is_string($value) && preg_match(self::MULTILINE_PATTERN, $value) === 1
            : self::passes($value);

        if (! $ok) {
            $fail('validation.safe_label')->translate();
        }
    }
}
