<?php

namespace App\Enums;

use App\Enums\Concerns\HasTranslatedLabel;

/**
 * Support ticket statuses — PROPOSED (BD-35, roadmap Phase 22).
 * The SRS (§17) does not define ticket statuses. Awaiting confirmation.
 */
enum TicketStatus: string
{
    use HasTranslatedLabel;

    case Open = 'open';
    case InProgress = 'in_progress';
    case Resolved = 'resolved';
    case Closed = 'closed';

    public static function translationGroup(): string
    {
        return 'ticket_status';
    }
}
