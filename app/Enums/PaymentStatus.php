<?php

namespace App\Enums;

use App\Enums\Concerns\HasTranslatedLabel;

/**
 * Internal payment transaction states (technical — the SRS does not define
 * payment statuses). A payment becomes Paid only after server-side signature
 * and gateway verification (Phase 7), never from a client response.
 */
enum PaymentStatus: string
{
    use HasTranslatedLabel;

    case Created = 'created';
    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';
    case Expired = 'expired';
    case Refunded = 'refunded';
    case PartiallyRefunded = 'partially_refunded';

    public static function translationGroup(): string
    {
        return 'payment_status';
    }
}
