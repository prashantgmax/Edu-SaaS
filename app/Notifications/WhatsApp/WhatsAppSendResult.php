<?php

namespace App\Notifications\WhatsApp;

/**
 * Outcome of handing a message to the WhatsApp provider.
 *
 * "accepted" means the provider accepted the request; delivery/read status
 * arrives later through provider webhooks (Phase 20, notification_logs).
 */
final class WhatsAppSendResult
{
    private function __construct(
        public readonly bool $accepted,
        public readonly ?string $providerMessageId,
        public readonly ?string $error,
    ) {}

    public static function accepted(string $providerMessageId): self
    {
        return new self(true, $providerMessageId, null);
    }

    public static function rejected(string $error): self
    {
        return new self(false, null, $error);
    }
}
