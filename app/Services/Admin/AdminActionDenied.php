<?php

namespace App\Services\Admin;

use RuntimeException;

/**
 * An administrative action that is not allowed by a business or safety rule
 * (last Super Admin, acting on yourself, privilege escalation, ...).
 * The message key is translated for the user.
 */
final class AdminActionDenied extends RuntimeException
{
    public function __construct(public readonly string $messageKey)
    {
        parent::__construct($messageKey);
    }

    public function userMessage(): string
    {
        return __($this->messageKey);
    }
}
