<?php

namespace App\Notifications\Nominations;

use App\Enums\NominationStatus;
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
 * SRS §13 "Nomination Decision" — WhatsApp / Email. Email always; WhatsApp
 * only with consent, an approved template and a driver that really delivers.
 * The WhatsApp text carries no rejection reason.
 */
class NominationDecision extends ChannelNotification
{
    public function __construct(public readonly Nomination $nomination, public readonly ?string $reason = null) {}

    protected function channels(object $notifiable): array
    {
        $channels = [NotificationChannel::Email];

        if ($notifiable instanceof User
            && filled(config('elections.nomination.decision_whatsapp_template'))
            && OtpRecipient::forUser($notifiable)->whatsappConsent
            && app(WhatsAppManager::class)->driver()->deliversRealMessages()) {
            $channels[] = NotificationChannel::WhatsApp;
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $this->nomination->loadMissing(['election', 'electionPosition.position']);
        $key = $this->nomination->status === NominationStatus::Approved ? 'approved' : 'rejected';

        return (new MailMessage)
            ->subject(__("nominations.notifications.{$key}.subject"))
            ->line(__("nominations.notifications.{$key}.line", [
                'election' => (string) $this->nomination->election?->localized('name'),
                'post' => (string) $this->nomination->electionPosition?->position?->localized('name'),
            ]))
            ->lineIf($this->reason !== null, __('nominations.notifications.reason', ['reason' => (string) $this->reason]))
            ->line(__('nominations.notifications.submitted.number', ['number' => (string) $this->nomination->nomination_id]))
            ->action(__('nominations.notifications.submitted.view'), route('member.nominations.show', $this->nomination->getKey()));
    }

    public function toWhatsApp(object $notifiable): PendingWhatsAppMessage
    {
        return WhatsAppMessage::template(
            (string) config('elections.nomination.decision_whatsapp_template'),
            $notifiable->preferredLocale(),
            [$this->nomination->status->label(), (string) $this->nomination->nomination_id],
        );
    }
}
