<?php

namespace App\Services\Files;

use RuntimeException;

/**
 * An uploaded file was refused after validation (content did not match an
 * allowed type, image could not be read, ...). Carries a translation key.
 */
final class UploadRejected extends RuntimeException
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
