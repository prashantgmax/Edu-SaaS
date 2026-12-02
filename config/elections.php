<?php

/*
|--------------------------------------------------------------------------
| Election management (SRS §8, roadmap Phase 13)
|--------------------------------------------------------------------------
|
| Interim answers to open questions — see docs/SRS_CLARIFICATIONS.md §E before
| changing anything here.
|
*/

return [

    // From which status on a part of the election can no longer be changed.
    // Roadmap: posts / seats at the latest when nominations open, voting dates
    // at the latest when voting opens. Interim, stricter: everything the second
    // person approved is fixed from publication, because a change after
    // publication is undecided (BD-28). A later value than the roadmap's is
    // ignored (App\Support\Elections\ElectionLocks).
    'locks' => [
        'details' => 'published',
        'schedule' => 'published',
        'fees' => 'published',
        'positions' => 'published',
        'candidate_rules' => 'nomination_open',
        'ballot_rules' => 'final_candidates_published',
        'voter_rules' => 'voting_open',
        'tie_breaking' => 'voting_open',
    ],

    // Candidate nomination (SRS §9, Phase 14).
    'nomination' => [
        // BD-52 (undecided): which of the six fields must be filled. Interim: all
        // (the fee, where one applies, is always due).
        'required_fields' => ['manifesto', 'candidate_introduction', 'documents'],

        // Technical limits (readable characters).
        'manifesto_max_characters' => 10000,
        'introduction_max_characters' => 2000,

        // BD-04 (format awaiting the organization): PREFIX-XXXXXXXXXX, random.
        'id_prefix' => env('EAMS_NOMINATION_ID_PREFIX', 'NOM'),
        'id_random_length' => 10,

        // Approved WhatsApp template (BD-34, Phase 20). Empty = Email only.
        'submitted_whatsapp_template' => env('WHATSAPP_NOMINATION_SUBMITTED_TEMPLATE'),
        'decision_whatsapp_template' => env('WHATSAPP_NOMINATION_DECISION_TEMPLATE'),
    ],

    // Scrutiny (SRS §9.2 step 6, Phase 15): the documents must have been
    // recorded as in order before a nomination can be approved (C-06).
    'scrutiny' => [
        'approval_requires_checked_documents' => true,
    ],

    // Final candidate list (SRS §8.1). BD-54: publishing it after the voting
    // start would shorten the voting period, which is undecided (BD-29).
    'final_list' => [
        'allow_after_voting_start' => false,
    ],

    // Voter lists (SRS §10, Phase 16). BD-62: freezing or amending a list after
    // the voting start is undecided (BD-29). The rest are technical limits.
    'voter_list' => [
        'allow_changes_after_voting_start' => false,
        'generate_sync_max_members' => 2000,
        'export_sync_max_rows' => 1000,
        'pdf_max_rows' => 1000,
    ],

    // BD-09: what the public candidate list shows besides the name. Possible:
    // membership_id, photo, designation, institution, introduction, manifesto.
    // Contact data, address and documents can never be shown.
    'public_candidate_fields' => array_values(array_filter(array_map('trim', explode(',', (string) env('EAMS_PUBLIC_CANDIDATE_FIELDS', 'name,membership_id'))))),

    // C-10: contests with more than one seat or selection can be prepared but
    // not published until the rules are confirmed.
    'multi_seat_confirmed' => (bool) env('EAMS_ELECTION_MULTI_SEAT_CONFIRMED', false),

    // Approved WhatsApp template for the election announcement (SRS §13,
    // BD-34, Phase 20). Empty = no WhatsApp announcement.
    'announcement_whatsapp_template' => env('WHATSAPP_ELECTION_ANNOUNCEMENT_TEMPLATE'),

    // C-04: Email for announcements stays off until it is confirmed.
    'announcement_email' => (bool) env('EAMS_ELECTION_ANNOUNCEMENT_EMAIL', false),

];
