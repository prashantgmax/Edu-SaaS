<?php

namespace App\Services\Auth;

use RuntimeException;

/**
 * Generic login failure. Unknown account, wrong password, inactive account and
 * wrong audience (admin at member login and vice versa) are indistinguishable.
 */
final class AuthenticationFailed extends RuntimeException
{
    public function userMessage(): string
    {
        return __('auth.failed');
    }
}
