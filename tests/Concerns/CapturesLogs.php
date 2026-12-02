<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;

/**
 * Captures everything written to the application's log channels, so tests can
 * assert that secrets (OTP codes, passwords) never reach a log.
 */
trait CapturesLogs
{
    private ?TestHandler $logCapture = null;

    protected function captureLogs(): TestHandler
    {
        $this->logCapture = new TestHandler;

        foreach (['stack', 'app', 'security', 'payment', 'election', 'mail_local'] as $channel) {
            Log::channel($channel)->getLogger()->pushHandler($this->logCapture);
        }

        return $this->logCapture;
    }

    protected function assertLogsDoNotContain(string $needle): void
    {
        $this->assertNotNull($this->logCapture, 'Call captureLogs() first.');

        foreach ($this->logCapture->getRecords() as $record) {
            $this->assertStringNotContainsString($needle, json_encode($record->toArray()) ?: '', 'A secret was written to a log.');
        }
    }
}
