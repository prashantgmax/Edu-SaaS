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
use App\Support\DateTimeDisplay;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * SRS §13 "Election Announcement" — WhatsApp / WhatsApp. WhatsApp only with
 * consent, an approved template and a driver that really delivers (BD-34).
 * Email is the proposed second channel and stays switched off until C-04 is
 * confirmed.
 */
class ElectionAnnouncement extends ChannelNotification
{
    public function __construct(public readonly Election $election) {}

    protected function channels(object $notifiable): array
    {
        $channels = self::emailOn() ? [NotificationChannel::Email] : [];

        if ($notifiable instanceof User && self::whatsappOn() && OtpRecipient::forUser($notifiable)->whatsappConsent) {
            $channels[] = NotificationChannel::WhatsApp;
        }

        return $channels;
    }

    /**
     * Is there any way to announce an election at the moment?
     */
    public static function possible(): bool
    {
        return self::emailOn() || self::whatsappOn();
    }

    private static function emailOn(): bool
    {
        return config('elections.announcement_email') === true;
    }

    private static function whatsappOn(): bool
    {
        return filled(config('elections.announcement_whatsapp_template'))
            && app(WhatsAppManager::class)->driver()->deliversRealMessages();
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('elections.notifications.announcement.subject', ['election' => (string) $this->election->localized('name')]))
            ->line(__('elections.notifications.announcement.line', ['election' => (string) $this->election->localized('name')]))
            ->line(__('elections.notifications.announcement.nominations', $this->window('nomination')))
            ->line(__('elections.notifications.announcement.voting', $this->window('voting')))
            ->action(__('elections.notifications.announcement.view'), route('elections.show', $this->election->code));
    }

    public function toWhatsApp(object $notifiable): PendingWhatsAppMessage
    {
        return WhatsAppMessage::template(
            (string) config('elections.announcement_whatsapp_template'),
            $notifiable->preferredLocale(),
            [(string) $this->election->localized('name', $notifiable->preferredLocale()), DateTimeDisplay::format($this->election->nomination_starts_at), DateTimeDisplay::format($this->election->voting_starts_at)],
        );
    }

    /**
     * @return array{from: string, to: string}
     */
    private function window(string $window): array
    {
        return [
            'from' => DateTimeDisplay::format($this->election->getAttribute($window.'_starts_at')),
            'to' => DateTimeDisplay::format($this->election->getAttribute($window.'_ends_at')),
        ];
    }
}
