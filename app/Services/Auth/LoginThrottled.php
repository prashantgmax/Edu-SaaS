<?php

namespace App\Services\Auth;

use RuntimeException;

/**
 * Too many failed attempts: per identifier + IP (short window) or per
 * identifier from any IP (lockout).
 */
final class LoginThrottled extends RuntimeException
{
    public function __construct(public readonly int $retryAfterSeconds)
    {
        parent::__construct('Login throttled.');
    }

    public function userMessage(): string
    {
        return __('auth.throttle', ['seconds' => max(1, $this->retryAfterSeconds)]);
    }
}
