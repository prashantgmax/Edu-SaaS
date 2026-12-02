<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown at boot when production configuration is unsafe (ProductionGuard).
 */
class InsecureConfigurationException extends RuntimeException
{
    /**
     * @param  list<string>  $violations
     */
    public function __construct(public readonly array $violations)
    {
        parent::__construct('Insecure production configuration: '.implode(' ', $violations));
    }
}
