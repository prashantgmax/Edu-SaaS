<?php

namespace App\Services\Payments;

use RuntimeException;

/**
 * A payment action was refused (not available, already paid, ...).
 * Carries a translation key shown to the user.
 */
final class PaymentDenied extends RuntimeException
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
