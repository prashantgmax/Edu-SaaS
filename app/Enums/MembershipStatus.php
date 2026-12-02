<?php

namespace App\Enums;

use App\Enums\Concerns\HasTranslatedLabel;

/**
 * Membership statuses — exactly the seven defined in SRS §4.3.
 *
 * Transition rules are implemented in Phase 6/8/10 (proposed transitions in
 * the roadmap are awaiting confirmation). Do not add cases without approval.
 */
enum MembershipStatus: string
{
    use HasTranslatedLabel;

    case Draft = 'draft';
    case Submitted = 'submitted';
    case PendingVerification = 'pending_verification';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Suspended = 'suspended';
    case Expired = 'expired';

    public static function translationGroup(): string
    {
        return 'membership_status';
    }
}
