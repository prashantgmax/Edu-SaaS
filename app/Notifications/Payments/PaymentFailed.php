<?php

namespace App\Notifications\Payments;

use App\Enums\NotificationChannel;
use App\Models\PaymentTransaction;
use App\Notifications\ChannelNotification;
use App\Support\Money;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * SRS §13 "Payment Failure" — WhatsApp / Email. Email now; WhatsApp in Phase 20.
 * No gateway error details are sent (they may be technical); the member can
 * simply try again.
 */
class PaymentFailed extends ChannelNotification
{
    public function __construct(public readonly PaymentTransaction $transaction) {}

    protected function channels(object $notifiable): array
    {
        return [NotificationChannel::Email];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('payments.notifications.failed.subject'))
            ->line(__('payments.notifications.failed.line', [
                'amount' => Money::format((string) $this->transaction->amount, $this->transaction->currency),
                'purpose' => __('payments.purposes.'.$this->transaction->purpose),
            ]))
            ->line(__('payments.notifications.reference', ['reference' => $this->transaction->reference]))
            ->action(__('payments.notifications.retry'), route($this->transaction->retryRoute()));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'event' => 'payment_failed',
            'reference' => $this->transaction->reference,
            'purpose' => $this->transaction->purpose,
            'amount' => (string) $this->transaction->amount,
            'currency' => $this->transaction->currency,
        ];
    }
}
