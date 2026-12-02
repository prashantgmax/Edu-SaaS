<?php

namespace App\Notifications\WhatsApp;

use InvalidArgumentException;

/**
 * A business-initiated WhatsApp message based on an approved template.
 *
 * The Official WhatsApp Business API only allows pre-approved templates for
 * business-initiated messages, so free-form text is intentionally unsupported.
 * Parameter values may contain an OTP: drivers must never log them.
 */
final class WhatsAppMessage
{
    /**
     * @param  string  $to  Recipient in E.164 format, e.g. +919876543210
     * @param  string  $template  Approved template name
     * @param  string  $language  Template language code (en, hi)
     * @param  list<string>  $parameters  Ordered body parameters
     */
    public function __construct(
        public readonly string $to,
        public readonly string $template,
        public readonly string $language,
        public readonly array $parameters = [],
    ) {
        if (! preg_match('/^\+[1-9]\d{7,14}$/', $to)) {
            throw new InvalidArgumentException('WhatsApp recipient must be in E.164 format.');
        }

        if (! preg_match('/^[a-z0-9_]{1,512}$/', $template)) {
            throw new InvalidArgumentException('WhatsApp template name is invalid.');
        }
    }

    /**
     * Builder used by notifications: the recipient is filled in by the channel.
     *
     * @param  list<string>  $parameters
     */
    public static function template(string $template, string $language, array $parameters = []): PendingWhatsAppMessage
    {
        return new PendingWhatsAppMessage($template, $language, $parameters);
    }
}
