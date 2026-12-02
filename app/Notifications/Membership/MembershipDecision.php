<?php

namespace App\Notifications\Membership;

use App\Enums\MembershipStatus;
use App\Enums\NotificationChannel;
use App\Models\Member;
use App\Models\User;
use App\Notifications\ChannelNotification;
use App\Notifications\WhatsApp\PendingWhatsAppMessage;
use App\Notifications\WhatsApp\WhatsAppManager;
use App\Notifications\WhatsApp\WhatsAppMessage;
use App\Services\Otp\OtpRecipient;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * SRS §13 "Membership Decision" — WhatsApp / Email.
 *
 * Email always; WhatsApp only with the member's consent, an approved template
 * and a driver that really delivers (Official Business API, BD-34). The
 * WhatsApp text carries no rejection reason.
 */
class MembershipDecision extends ChannelNotification
{
    public function __construct(public readonly Member $member, public readonly ?string $reason = null) {}

    protected function channels(object $notifiable): array
    {
        $channels = [NotificationChannel::Email];

        if ($notifiable instanceof User
            && filled(config('eams.membership.decision_whatsapp_template'))
            && OtpRecipient::forUser($notifiable)->whatsappConsent
            && app(WhatsAppManager::class)->driver()->deliversRealMessages()) {
            $channels[] = NotificationChannel::WhatsApp;
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $approved = $this->member->status === MembershipStatus::Approved;
        $key = $approved ? 'approved' : 'rejected';

        return (new MailMessage)
            ->subject(__("verification.notifications.{$key}.subject"))
            ->line(__("verification.notifications.{$key}.line"))
            ->lineIf($approved && $this->member->membership_id !== null, __('verification.notifications.membership_id', ['id' => (string) $this->member->membership_id]))
            ->lineIf($this->reason !== null, __('verification.notifications.reason', ['reason' => (string) $this->reason]))
            ->line(__('verification.notifications.reference', ['reference' => (string) $this->member->registration_reference]))
            ->action(__('verification.notifications.view'), route('member.application.show'));
    }

    public function toWhatsApp(object $notifiable): PendingWhatsAppMessage
    {
        return WhatsAppMessage::template(
            (string) config('eams.membership.decision_whatsapp_template'),
            $notifiable->preferredLocale(),
            [$this->member->status->label(), (string) ($this->member->membership_id ?? $this->member->registration_reference)],
        );
    }
}
