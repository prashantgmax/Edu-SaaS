<?php

namespace App\Services\Otp;

use RuntimeException;

/**
 * Why an OTP could not be issued or verified. Messages are translated and
 * deliberately generic (they never say whether an account exists).
 */
final class OtpException extends RuntimeException
{
    public const COOLDOWN = 'cooldown';

    public const DAILY_LIMIT = 'daily_limit';

    public const DELIVERY_FAILED = 'delivery_failed';

    public const INVALID = 'invalid';

    public const TOO_MANY_ATTEMPTS = 'too_many_attempts';

    private function __construct(public readonly string $reason, public readonly int $retryAfterSeconds = 0)
    {
        parent::__construct($reason);
    }

    public static function cooldown(int $seconds): self
    {
        return new self(self::COOLDOWN, max(1, $seconds));
    }

    public static function dailyLimit(): self
    {
        return new self(self::DAILY_LIMIT);
    }

    public static function deliveryFailed(): self
    {
        return new self(self::DELIVERY_FAILED);
    }

    /** Wrong, expired, consumed or unknown code — callers cannot tell which. */
    public static function invalid(): self
    {
        return new self(self::INVALID);
    }

    public static function tooManyAttempts(): self
    {
        return new self(self::TOO_MANY_ATTEMPTS);
    }

    public function userMessage(): string
    {
        return __('otp.errors.'.$this->reason, ['seconds' => $this->retryAfterSeconds]);
    }
}
