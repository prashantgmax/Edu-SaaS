<?php

/*
|--------------------------------------------------------------------------
| Maker-checker / two-person approval (SRS §14, roadmap Phase 12)
|--------------------------------------------------------------------------
|
| Which actions need a second person is business decision BD-27. Interim:
| every action below needs one. An action is switched off by naming it in
| EAMS_APPROVAL_SWITCHED_OFF — deliberately in the server configuration and
| not in the admin panel, so that no single administrator can switch the
| second person off from there.
|
| available = false: the action itself is not decided (BD-28, BD-29), so no
| handler may be registered for it.
|
| permission: needed by the maker AND by the checker (who also needs
| approvals.check) — BD-49.
|
*/

return [

    'actions' => [
        'election_schedule_publish' => ['permission' => 'elections.publish', 'available' => true],
        'election_schedule_change' => ['permission' => 'elections.publish', 'available' => false], // after publication: BD-28
        'election_cancel' => ['permission' => 'elections.publish', 'available' => false],          // BD-28
        'candidates_final_publish' => ['permission' => 'candidates.publish', 'available' => true],
        'voter_list_approve' => ['permission' => 'voters.approve', 'available' => true],
        'voter_list_publish' => ['permission' => 'voters.publish', 'available' => true],
        'voter_list_freeze' => ['permission' => 'voters.freeze', 'available' => true],
        'voter_list_amend' => ['permission' => 'voters.amend', 'available' => true],               // after freeze
        'voting_window_change' => ['permission' => 'elections.publish', 'available' => false],     // BD-29
        'result_approve' => ['permission' => 'results.approve', 'available' => true],
        'result_publish' => ['permission' => 'results.publish', 'available' => true],
        'tie_resolve' => ['permission' => 'results.resolve_tie', 'available' => true],
    ],

    // Comma-separated action keys that may run without a second person.
    'switched_off' => array_values(array_filter(array_map('trim', explode(',', (string) env('EAMS_APPROVAL_SWITCHED_OFF', ''))))),

    // Hours until an undecided request expires; null = no limit (BD-49).
    'expires_after_hours' => is_numeric(env('EAMS_APPROVAL_EXPIRES_AFTER_HOURS')) && (int) env('EAMS_APPROVAL_EXPIRES_AFTER_HOURS') > 0
        ? (int) env('EAMS_APPROVAL_EXPIRES_AFTER_HOURS') : null,

];
