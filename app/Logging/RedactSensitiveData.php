<?php

namespace App\Logging;

use Illuminate\Log\Logger;

/**
 * Log channel "tap" that installs the redaction processor on a channel.
 *
 * Configured on every channel in config/logging.php.
 */
class RedactSensitiveData
{
    public function __invoke(Logger $logger): void
    {
        $keys = (array) config('logging.redact_keys', []);

        $logger->getLogger()->pushProcessor(new SensitiveDataProcessor($keys));
    }
}
