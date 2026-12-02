<?php

return [

    // SRS §4.3 — exactly these seven.
    'membership_status' => [
        'draft' => 'Draft',
        'submitted' => 'Submitted',
        'pending_verification' => 'Pending Verification',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'suspended' => 'Suspended',
        'expired' => 'Expired',
    ],

    // SRS §9.3 — exactly these six.
    'nomination_status' => [
        'submitted' => 'Submitted',
        'payment_pending' => 'Payment Pending',
        'under_review' => 'Under Review',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'withdrawn' => 'Withdrawn',
    ],

    // Proposed lifecycle (roadmap Phase 13) — awaiting confirmation.
    'election_status' => [
        'draft' => 'Draft',
        'published' => 'Published',
        'nomination_open' => 'Nomination Open',
        'nomination_closed' => 'Nomination Closed',
        'scrutiny' => 'Scrutiny',
        'withdrawal_period' => 'Withdrawal Period',
        'final_candidates_published' => 'Final Candidates Published',
        'voting_open' => 'Voting Open',
        'voting_closed' => 'Voting Closed',
        'counting' => 'Counting',
        'result_pending_approval' => 'Result Pending Approval',
        'result_published' => 'Result Published',
        'archived' => 'Archived',
    ],

    // Technical payment states (not defined by the SRS).
    'payment_status' => [
        'created' => 'Created',
        'pending' => 'Pending',
        'paid' => 'Paid',
        'failed' => 'Failed',
        'expired' => 'Expired',
        'refunded' => 'Refunded',
        'partially_refunded' => 'Partially Refunded',
    ],

    // Proposed (BD-35) — awaiting confirmation.
    'ticket_status' => [
        'open' => 'Open',
        'in_progress' => 'In Progress',
        'resolved' => 'Resolved',
        'closed' => 'Closed',
    ],

    // SRS §13 + closing note: WhatsApp, Email, Website only. No SMS / voice.
    'notification_channel' => [
        'email' => 'Email',
        'whatsapp' => 'WhatsApp',
        'website' => 'Website',
    ],

];
