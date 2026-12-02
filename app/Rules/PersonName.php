<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A person's name in any script (English, Hindi, ...): letters and combining
 * marks, with spaces, dots, apostrophes and hyphens between them. Must start
 * with a letter. ZWJ / ZWNJ are allowed for Devanagari.
 */
class PersonName implements ValidationRule
{
    public const PATTERN = "/^\\p{L}[\\p{L}\\p{M}\\x{200C}\\x{200D} .'’-]*$/u";

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match(self::PATTERN, $value) !== 1) {
            $fail('validation.person_name')->translate();
        }
    }
}
