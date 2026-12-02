<?php

namespace App\Enums;

use App\Enums\Concerns\HasTranslatedLabel;
use App\Notifications\Channels\WhatsAppChannel;

/**
 * Communication channels (SRS §13 and closing note).
 *
 * Only WhatsApp, Email and Website (in-app). SMS and voice calls are out of
 * scope and must never be added.
 */
enum NotificationChannel: string
{
    use HasTranslatedLabel;

    case Email = 'email';
    case WhatsApp = 'whatsapp';
    case Website = 'website';

    public static function translationGroup(): string
    {
        return 'notification_channel';
    }

    /**
     * The Laravel notification channel that delivers this channel.
     *
     * Email   → Laravel "mail" channel (config/mail.php)
     * Website → Laravel "database" channel (`notifications` table, SRS §18)
     * WhatsApp→ App\Notifications\Channels\WhatsAppChannel (driver-based)
     */
    public function driver(): string
    {
        return match ($this) {
            self::Email => 'mail',
            self::WhatsApp => WhatsAppChannel::class,
            self::Website => 'database',
        };
    }
}
