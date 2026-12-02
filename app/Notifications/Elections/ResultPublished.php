<?php

namespace App\Notifications\Elections;

use App\Enums\NotificationChannel;
use App\Models\Election;
use App\Models\User;
use App\Notifications\ChannelNotification;
use App\Notifications\WhatsApp\PendingWhatsAppMessage;
use App\Notifications\WhatsApp\WhatsAppManager;
use App\Notifications\WhatsApp\WhatsAppMessage;
use App\Services\Otp\OtpRecipient;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * SRS §13 "Result Published" — WhatsApp / WhatsApp / Website. Website always;
 * WhatsApp only with consent, an approved template and a driver that really
 * delivers (BD-34); Email stays off until C-04 is confirmed. Only a link to
 * the public result, which may be read by anybody.
 */
class ResultPublished extends ChannelNotification
{
    public function __construct(public readonly Election $election) {}

    protected function channels(object $notifiable): array
    {
        $channels = [NotificationChannel::Website];
        if (config('results.published_email') === true) {
            $channels[] = NotificationChannel::Email;
        }
        if ($notifiable instanceof User
            && filled(config('results.published_whatsapp_template'))
            && OtpRecipient::forUser($notifiable)->whatsappConsent
            && app(WhatsAppManager::class)->driver()->deliversRealMessages()) {
            $channels[] = NotificationChannel::WhatsApp;
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $election = ['election' => (string) $this->election->localized('name')];

        return (new MailMessage)
            ->subject(__('election_results.notifications.published.subject', $election))
            ->line(__('election_results.notifications.published.line', $election))
            ->action(__('election_results.notifications.published.view'), route('results.show', $this->election->code));
    }

    public function toWhatsApp(object $notifiable): PendingWhatsAppMessage
    {
        return WhatsAppMessage::template(
            (string) config('results.published_whatsapp_template'),
            $notifiable->preferredLocale(),
            [(string) $this->election->localized('name', $notifiable->preferredLocale()), route('results.show', $this->election->code)],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return ['event' => 'result_published', 'election_id' => $this->election->getKey()];
    }
}
