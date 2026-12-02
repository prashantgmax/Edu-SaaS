<?php

namespace App\Enums;

use App\Enums\Concerns\HasTranslatedLabel;

/**
 * Nomination statuses — exactly the six defined in SRS §9.3.
 * Do not add cases without approval.
 */
enum NominationStatus: string
{
    use HasTranslatedLabel;

    case Submitted = 'submitted';
    case PaymentPending = 'payment_pending';
    case UnderReview = 'under_review';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';

    public static function translationGroup(): string
    {
        return 'nomination_status';
    }
}
