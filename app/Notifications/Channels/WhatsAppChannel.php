<?php

namespace App\Notifications\Channels;

use App\Notifications\WhatsApp\PendingWhatsAppMessage;
use App\Notifications\WhatsApp\WhatsAppManager;
use App\Notifications\WhatsApp\WhatsAppMessage;
use App\Notifications\WhatsApp\WhatsAppSendResult;
use Illuminate\Notifications\Notification;
use LogicException;

/**
 * Laravel notification channel for WhatsApp (Official Business API).
 *
 * A notification using this channel implements:
 *   public function toWhatsApp(object $notifiable): PendingWhatsAppMessage|WhatsAppMessage|null
 * and the notifiable implements:
 *   public function routeNotificationForWhatsapp(Notification $n): ?string  (E.164)
 *
 * Consent (SRS §13, C-15) is enforced before this channel is selected
 * (Phase 20). The channel itself only delivers.
 */
class WhatsAppChannel
{
    public function __construct(private readonly WhatsAppManager $manager) {}

    public function send(object $notifiable, Notification $notification): ?WhatsAppSendResult
    {
        if (! method_exists($notification, 'toWhatsApp')) {
            throw new LogicException(get_class($notification).' must implement toWhatsApp() to use the WhatsApp channel.');
        }

        $message = $notification->toWhatsApp($notifiable);

        if ($message === null) {
            return null;
        }

        if ($message instanceof PendingWhatsAppMessage) {
            $recipient = method_exists($notifiable, 'routeNotificationFor')
                ? $notifiable->routeNotificationFor('whatsapp', $notification)
                : null;

            if (! is_string($recipient) || $recipient === '') {
                return null;
            }

            $message = $message->to($recipient);
        }

        if (! $message instanceof WhatsAppMessage) {
            throw new LogicException('toWhatsApp() must return a WhatsApp message or null.');
        }

        return $this->manager->driver()->send($message);
    }
}
