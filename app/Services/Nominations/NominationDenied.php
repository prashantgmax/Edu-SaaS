<?php

namespace App\Services\Nominations;

use RuntimeException;

/**
 * A nomination that a rule does not allow. The key is translated for the user.
 */
final class NominationDenied extends RuntimeException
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
