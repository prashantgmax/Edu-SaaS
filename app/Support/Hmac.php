<?php

namespace App\Support;

use RuntimeException;
use SensitiveParameter;

/**
 * Keyed hashing (HMAC-SHA256 with the application key) for values that must
 * be comparable but never stored in clear: OTP codes, OTP destinations,
 * login identifiers in login_logs. Each use has its own domain label so a
 * hash from one context is useless in another.
 */
final class Hmac
{
    public static function hash(string $domain, #[SensitiveParameter] string $value): string
    {
        $key = (string) config('app.key');

        if ($key === '') {
            throw new RuntimeException('APP_KEY must be set.');
        }

        return hash_hmac('sha256', $domain."\x1F".$value, $key);
    }

    public static function equals(string $knownHash, string $domain, #[SensitiveParameter] string $value): bool
    {
        return hash_equals($knownHash, self::hash($domain, $value));
    }
}
