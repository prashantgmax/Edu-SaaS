<?php

namespace App\Notifications\Payments;

use App\Enums\NotificationChannel;
use App\Models\PaymentTransaction;
use App\Notifications\ChannelNotification;
use App\Support\Money;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * SRS §13 "Payment Success" — WhatsApp / Email. Email now; WhatsApp joins with
 * the approved templates and consent handling in Phase 20.
 */
class PaymentSucceeded extends ChannelNotification
{
    public function __construct(public readonly PaymentTransaction $transaction) {}

    protected function channels(object $notifiable): array
    {
        return [NotificationChannel::Email];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $receipt = $this->transaction->receipt;

        return (new MailMessage)
            ->subject(__('payments.notifications.succeeded.subject'))
            ->line(__('payments.notifications.succeeded.line', [
                'amount' => Money::format((string) $this->transaction->amount, $this->transaction->currency),
                'purpose' => __('payments.purposes.'.$this->transaction->purpose),
            ]))
            ->line(__('payments.notifications.reference', ['reference' => $this->transaction->reference]))
            ->lineIf($receipt !== null, $receipt ? __('payments.notifications.receipt', ['number' => $receipt->receipt_number]) : '')
            ->action(__('payments.notifications.view'), route('member.payments.index'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'event' => 'payment_succeeded',
            'reference' => $this->transaction->reference,
            'purpose' => $this->transaction->purpose,
            'amount' => (string) $this->transaction->amount,
            'currency' => $this->transaction->currency,
            'receipt_number' => $this->transaction->receipt?->receipt_number,
        ];
    }
}
