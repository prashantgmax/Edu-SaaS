<?php

namespace App\Notifications;

use App\Enums\NotificationChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Base class for every EAMS notification.
 *
 * Subclasses declare WHICH business channels they use (Email, WhatsApp,
 * Website) via channels(); this class maps them to Laravel channel drivers.
 * Notifications are queued (Laravel Queue, database driver) with retries.
 *
 * Phase 20 extends channels() resolution with the admin-managed event ×
 * channel matrix (SRS §13, C-04) and WhatsApp consent (C-15).
 *
 * Rules: never put an OTP into a Website (database) notification, and never
 * put a vote choice into any notification.
 */
abstract class ChannelNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> seconds between retries */
    public array $backoff = [30, 120, 600];

    /**
     * @return list<NotificationChannel>
     */
    abstract protected function channels(object $notifiable): array;

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return array_values(array_unique(array_map(
            fn (NotificationChannel $channel): string => $channel->driver(),
            $this->channels($notifiable),
        )));
    }
}
