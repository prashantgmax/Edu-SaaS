<?php

namespace App\Notifications\WhatsApp;

/**
 * A WhatsApp template message whose recipient is not yet known.
 *
 * Returned by a notification's toWhatsApp(); WhatsAppChannel resolves the
 * recipient from the notifiable and turns it into a WhatsAppMessage.
 */
final class PendingWhatsAppMessage
{
    /**
     * @param  list<string>  $parameters
     */
    public function __construct(
        public readonly string $template,
        public readonly string $language,
        public readonly array $parameters = [],
    ) {}

    public function to(string $recipient): WhatsAppMessage
    {
        return new WhatsAppMessage($recipient, $this->template, $this->language, $this->parameters);
    }
}
