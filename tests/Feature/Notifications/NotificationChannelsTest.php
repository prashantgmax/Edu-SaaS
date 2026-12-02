<?php

namespace Tests\Feature\Notifications;

use App\Enums\NotificationChannel;
use App\Models\User;
use App\Notifications\Channels\WhatsAppChannel;
use App\Notifications\WhatsApp\Drivers\FakeWhatsAppDriver;
use App\Notifications\WhatsApp\Drivers\LogWhatsAppDriver;
use App\Notifications\WhatsApp\WhatsAppManager;
use App\Notifications\WhatsApp\WhatsAppMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Monolog\Handler\TestHandler;
use Tests\Fixtures\Notifications\ChannelProbeNotification;
use Tests\TestCase;

/**
 * Phase 1: notification channel abstraction — Email, WhatsApp (driver
 * interface), Website (database / in-app).
 */
class NotificationChannelsTest extends TestCase
{
    use RefreshDatabase;

    private function fakeDriver(): FakeWhatsAppDriver
    {
        $driver = app(WhatsAppManager::class)->driver('fake');
        $this->assertInstanceOf(FakeWhatsAppDriver::class, $driver);

        return $driver;
    }

    public function test_via_maps_business_channels_to_laravel_drivers(): void
    {
        $notification = new ChannelProbeNotification([NotificationChannel::Email, NotificationChannel::WhatsApp, NotificationChannel::Website]);

        $this->assertSame(['mail', WhatsAppChannel::class, 'database'], $notification->via(new AnonymousNotifiable));
    }

    public function test_whatsapp_and_website_channels_deliver(): void
    {
        $user = User::factory()->create(['locale' => 'hi']);

        (new AnonymousNotifiable)
            ->route('whatsapp', '+919876543210')
            ->notify(new ChannelProbeNotification([NotificationChannel::WhatsApp]));

        $user->notify(new ChannelProbeNotification([NotificationChannel::Website]));

        $sent = $this->fakeDriver()->sent();
        $this->assertCount(1, $sent);
        $this->assertSame('+919876543210', $sent[0]->to);
        $this->assertSame('channel_probe', $sent[0]->template);

        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $user->id,
            'type' => ChannelProbeNotification::class,
        ]);
        $this->assertNull($user->notifications()->first()->read_at);
    }

    public function test_whatsapp_is_skipped_when_notifiable_has_no_number(): void
    {
        $user = User::factory()->create();

        $user->notify(new ChannelProbeNotification([NotificationChannel::WhatsApp]));

        $this->assertSame([], $this->fakeDriver()->sent());
    }

    public function test_notifications_are_queued_with_retries(): void
    {
        $notification = new ChannelProbeNotification([NotificationChannel::Email]);

        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertSame(3, $notification->tries);
    }

    public function test_log_driver_never_logs_parameter_values(): void
    {
        $handler = new TestHandler;
        Log::channel('app')->getLogger()->pushHandler($handler);

        (new LogWhatsAppDriver)->send(new WhatsAppMessage('+919876543210', 'otp', 'en', ['482913']));

        $this->assertTrue($handler->hasInfoRecords());
        $logged = json_encode(array_map(fn ($r) => $r->toArray(), $handler->getRecords()));
        $this->assertStringNotContainsString('482913', $logged);
        $this->assertStringNotContainsString('9876543210', $logged);
        $this->assertStringContainsString('+91******3210', $logged);
    }

    public function test_non_production_drivers_do_not_deliver_real_messages(): void
    {
        $this->assertFalse((new LogWhatsAppDriver)->deliversRealMessages());
        $this->assertFalse($this->fakeDriver()->deliversRealMessages());
    }

    public function test_unknown_driver_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(WhatsAppManager::class)->driver('sms');
    }
}
