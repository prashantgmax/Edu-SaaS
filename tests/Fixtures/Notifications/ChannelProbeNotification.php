<?php

namespace Tests\Fixtures\Notifications;

use App\Enums\NotificationChannel;
use App\Notifications\ChannelNotification;
use App\Notifications\WhatsApp\PendingWhatsAppMessage;
use App\Notifications\WhatsApp\WhatsAppMessage;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Test-only notification exercising all three business channels.
 */
class ChannelProbeNotification extends ChannelNotification
{
    /**
     * @param  list<NotificationChannel>  $use
     */
    public function __construct(private readonly array $use) {}

    protected function channels(object $notifiable): array
    {
        return $this->use;
    }

    public function toWhatsApp(object $notifiable): PendingWhatsAppMessage
    {
        $locale = method_exists($notifiable, 'preferredLocale') ? $notifiable->preferredLocale() : 'en';

        return WhatsAppMessage::template('channel_probe', $locale, ['482913']);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Channel probe')->line('Probe');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return ['type' => 'channel_probe'];
    }
}
