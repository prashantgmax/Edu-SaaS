<?php

namespace App\Notifications\Nominations;

use App\Enums\NotificationChannel;
use App\Models\Nomination;
use App\Models\User;
use App\Notifications\ChannelNotification;
use App\Notifications\WhatsApp\PendingWhatsAppMessage;
use App\Notifications\WhatsApp\WhatsAppManager;
use App\Notifications\WhatsApp\WhatsAppMessage;
use App\Services\Otp\OtpRecipient;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * SRS §13 "Nomination Submitted" — WhatsApp / Email. Email always; WhatsApp
 * only with consent, an approved template and a driver that really delivers.
 */
class NominationSubmitted extends ChannelNotification
{
    public function __construct(public readonly Nomination $nomination) {}

    protected function channels(object $notifiable): array
    {
        $channels = [NotificationChannel::Email];

        if ($notifiable instanceof User
            && filled(config('elections.nomination.submitted_whatsapp_template'))
            && OtpRecipient::forUser($notifiable)->whatsappConsent
            && app(WhatsAppManager::class)->driver()->deliversRealMessages()) {
            $channels[] = NotificationChannel::WhatsApp;
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $this->nomination->loadMissing(['election', 'electionPosition.position']);

        return (new MailMessage)
            ->subject(__('nominations.notifications.submitted.subject'))
            ->line(__('nominations.notifications.submitted.line', [
                'election' => (string) $this->nomination->election?->localized('name'),
                'post' => (string) $this->nomination->electionPosition?->position?->localized('name'),
            ]))
            ->line(__('nominations.notifications.submitted.number', ['number' => (string) $this->nomination->nomination_id]))
            ->action(__('nominations.notifications.submitted.view'), route('member.nominations.show', $this->nomination->getKey()));
    }

    public function toWhatsApp(object $notifiable): PendingWhatsAppMessage
    {
        return WhatsAppMessage::template(
            (string) config('elections.nomination.submitted_whatsapp_template'),
            $notifiable->preferredLocale(),
            [(string) $this->nomination->nomination_id],
        );
    }
}
