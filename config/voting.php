<?php

/*
|--------------------------------------------------------------------------
| Voting and ballot secrecy (SRS §11, Phase 17)
|--------------------------------------------------------------------------
|
| Design and residual risks: docs/VOTING_AND_BALLOT_SECRECY.md.
|
*/

return [

    // Technical limits. A voting session never outlives the voting end.
    'session_minutes' => (int) env('VOTING_SESSION_MINUTES', 15),

    // A voting session that is not used ends earlier.
    'idle_minutes' => (int) env('VOTING_IDLE_MINUTES', 5),

    // A step-up code must have been verified this recently to open a session.
    'step_up_max_age_minutes' => 5,

    // C-14: random characters of the confirmation reference (5 bits each).
    'reference_length' => 16,

    // Key of the integrity hash of every ballot. Set it once per installation
    // and never change it: ballots could no longer be verified. Empty = the
    // application key is used (then APP_KEY must never be rotated).
    'integrity_key' => env('VOTING_INTEGRITY_KEY'),

    // BD-24 (secure default, to be confirmed): counts per candidate stay hidden
    // until voting is closed and the ballot box is sealed.
    'live_tallies' => (bool) env('VOTING_LIVE_TALLIES', false),

    // SRS §13 "Voting Confirmation — Website / Email where appropriate". The
    // website notification is always made; neither ever contains the choice or
    // the confirmation reference.
    'confirmation_email' => (bool) env('VOTING_CONFIRMATION_EMAIL', true),

    // SRS §13 "Voting Started — WhatsApp / WhatsApp / Website" (C-04). Website
    // always; WhatsApp with an approved template, consent and a real driver
    // (BD-34); Email stays off until C-04 is confirmed.
    'started_email' => (bool) env('VOTING_STARTED_EMAIL', false),
    'started_whatsapp_template' => env('WHATSAPP_VOTING_STARTED_TEMPLATE'),

];
