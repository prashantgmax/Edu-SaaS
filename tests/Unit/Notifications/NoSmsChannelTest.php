<?php

namespace Tests\Unit\Notifications;

use App\Enums\NotificationChannel;
use App\Notifications\Channels\WhatsAppChannel;
use PHPUnit\Framework\TestCase;

/**
 * R-CN-01: communication only via WhatsApp, Email and Website. No SMS, no voice.
 */
class NoSmsChannelTest extends TestCase
{
    public function test_channels_are_exactly_email_whatsapp_and_website(): void
    {
        $values = array_map(fn (NotificationChannel $c): string => $c->value, NotificationChannel::cases());

        $this->assertSame(['email', 'whatsapp', 'website'], $values);
    }

    public function test_no_sms_or_voice_channel_exists(): void
    {
        foreach (['sms', 'voice', 'call', 'vonage', 'nexmo', 'twilio'] as $forbidden) {
            $this->assertNull(NotificationChannel::tryFrom($forbidden), "Channel [{$forbidden}] must not exist.");
        }
    }

    public function test_channels_map_to_laravel_drivers(): void
    {
        $this->assertSame('mail', NotificationChannel::Email->driver());
        $this->assertSame('database', NotificationChannel::Website->driver());
        $this->assertSame(WhatsAppChannel::class, NotificationChannel::WhatsApp->driver());
    }
}
