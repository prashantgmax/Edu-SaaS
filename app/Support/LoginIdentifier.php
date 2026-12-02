<?php

namespace App\Support;

use App\Models\User;

/**
 * A login identifier typed by the user: an email address or a mobile number
 * (C-20). Unparseable input resolves to no user — callers respond with the
 * same generic message either way (no account enumeration).
 */
final class LoginIdentifier
{
    private function __construct(
        public readonly string $type,     // email | mobile | invalid
        public readonly string $value,    // normalized
        public readonly string $raw,
    ) {}

    public static function parse(?string $input): self
    {
        $raw = trim((string) $input);

        if (str_contains($raw, '@')) {
            $email = mb_strtolower($raw);

            return filter_var($email, FILTER_VALIDATE_EMAIL) !== false
                ? new self('email', $email, $raw)
                : new self('invalid', $email, $raw);
        }

        $mobile = PhoneNumber::normalize($raw);

        return $mobile !== null ? new self('mobile', $mobile, $raw) : new self('invalid', mb_strtolower($raw), $raw);
    }

    public function isValid(): bool
    {
        return $this->type !== 'invalid';
    }

    public function findUser(): ?User
    {
        return match ($this->type) {
            'email' => User::query()->where('email', $this->value)->first(),
            'mobile' => User::query()->where('mobile', $this->value)->first(),
            default => null,
        };
    }

    /**
     * Stable keyed hash for throttling keys and login_logs (no raw PII stored).
     */
    public function hash(): string
    {
        return Hmac::hash('login-identifier', $this->value);
    }
}
