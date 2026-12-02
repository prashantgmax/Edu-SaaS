<?php

namespace App\Notifications\Voting;

use App\Enums\NotificationChannel;
use App\Models\Election;
use App\Notifications\ChannelNotification;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * SRS §13 "Voting Confirmation" — Website / Email where appropriate. Says that
 * a vote was recorded; never the choice, the post or the confirmation
 * reference (shown once, C-14). This class is not given any of them.
 */
class VoteRecorded extends ChannelNotification
{
    public function __construct(public readonly Election $election) {}

    protected function channels(object $notifiable): array
    {
        return config('voting.confirmation_email') === true
            ? [NotificationChannel::Website, NotificationChannel::Email]
            : [NotificationChannel::Website];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $election = ['election' => (string) $this->election->localized('name')];

        return (new MailMessage)
            ->subject(__('voting.notifications.recorded.subject', $election))
            ->line(__('voting.notifications.recorded.line', $election))
            ->line(__('voting.notifications.recorded.secret'))
            ->line(__('voting.notifications.recorded.not_you'))
            ->action(__('voting.notifications.recorded.view'), route('member.voting.index'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return ['event' => 'vote_recorded', 'election_id' => $this->election->getKey()];
    }
}
