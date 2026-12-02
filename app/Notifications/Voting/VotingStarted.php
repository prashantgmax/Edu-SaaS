<?php

namespace App\Notifications\Voting;

use App\Enums\NotificationChannel;
use App\Models\Election;
use App\Models\User;
use App\Notifications\ChannelNotification;
use App\Notifications\WhatsApp\PendingWhatsAppMessage;
use App\Notifications\WhatsApp\WhatsAppManager;
use App\Notifications\WhatsApp\WhatsAppMessage;
use App\Services\Otp\OtpRecipient;
use App\Support\DateTimeDisplay;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * SRS §13 "Voting Started" — WhatsApp / WhatsApp / Website. Website always;
 * WhatsApp only with consent, an approved template and a driver that really
 * delivers (BD-34); Email stays off until C-04 is confirmed.
 */
class VotingStarted extends ChannelNotification
{
    public function __construct(public readonly Election $election) {}

    protected function channels(object $notifiable): array
    {
        $channels = [NotificationChannel::Website];
        if (config('voting.started_email') === true) {
            $channels[] = NotificationChannel::Email;
        }
        if ($notifiable instanceof User
            && filled(config('voting.started_whatsapp_template'))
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
            ->subject(__('voting.notifications.started.subject', $election))
            ->line(__('voting.notifications.started.line', $election))
            ->line(__('voting.notifications.started.until', ['until' => DateTimeDisplay::format($this->election->voting_ends_at)]))
            ->line(__('voting.notifications.started.sign_in'));
    }

    public function toWhatsApp(object $notifiable): PendingWhatsAppMessage
    {
        return WhatsAppMessage::template(
            (string) config('voting.started_whatsapp_template'),
            $notifiable->preferredLocale(),
            [(string) $this->election->localized('name', $notifiable->preferredLocale()), DateTimeDisplay::format($this->election->voting_ends_at)],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return ['event' => 'voting_started', 'election_id' => $this->election->getKey()];
    }
}
