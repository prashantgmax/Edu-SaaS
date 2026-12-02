<?php

namespace App\Services\Auth;

use RuntimeException;

/**
 * The mobile number or email can no longer be used (e.g. registered by
 * someone else while this registration was pending). Deliberately vague.
 */
final class RegistrationUnavailable extends RuntimeException
{
    public function userMessage(): string
    {
        return __('auth.register.unavailable');
    }
}
