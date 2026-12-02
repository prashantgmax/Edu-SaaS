<?php

namespace App\Notifications\WhatsApp\Drivers;

use App\Notifications\WhatsApp\WhatsAppDriver;
use App\Notifications\WhatsApp\WhatsAppMessage;
use App\Notifications\WhatsApp\WhatsAppSendResult;
use Closure;

/**
 * In-memory driver for automated tests (WHATSAPP_DRIVER=fake).
 * Never allowed in production (App\Support\ProductionGuard).
 */
final class FakeWhatsAppDriver implements WhatsAppDriver
{
    /** @var list<WhatsAppMessage> */
    private array $sent = [];

    private ?string $failWith = null;

    private bool $simulateRealDelivery = false;

    public function send(WhatsAppMessage $message): WhatsAppSendResult
    {
        if ($this->failWith !== null) {
            return WhatsAppSendResult::rejected($this->failWith);
        }

        $this->sent[] = $message;

        return WhatsAppSendResult::accepted('fake-'.count($this->sent));
    }

    public function deliversRealMessages(): bool
    {
        return $this->simulateRealDelivery;
    }

    /**
     * Tests only: behave like a real provider so WhatsApp-only paths
     * (e.g. OTP over WhatsApp) can be exercised. ProductionGuard still
     * forbids the fake driver in production.
     */
    public function simulateRealDelivery(bool $enabled = true): self
    {
        $this->simulateRealDelivery = $enabled;

        return $this;
    }

    /**
     * Make every subsequent send() fail with the given provider error.
     */
    public function failWith(string $error): self
    {
        $this->failWith = $error;

        return $this;
    }

    /**
     * @param  (Closure(WhatsAppMessage): bool)|null  $filter
     * @return list<WhatsAppMessage>
     */
    public function sent(?Closure $filter = null): array
    {
        return $filter === null
            ? $this->sent
            : array_values(array_filter($this->sent, $filter));
    }
}
