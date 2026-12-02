<?php

return [

    'title' => 'Voter list',
    'intro' => 'Generate → approve → publish → freeze. Voting uses only the frozen list.',
    'versions' => 'Versions',
    'version' => 'Version',
    'new_version' => 'New version',
    'version_label' => 'Voter list version :number — :election',
    'amendment' => 'Amendment',
    'status' => 'Status',
    'eligible' => 'Eligible',
    'excluded' => 'Not eligible',
    'reason' => 'Reason',
    'generated_at' => 'Generated on',
    'none' => 'No voter list yet.',
    'details' => 'Details',
    'content_hash' => 'Check value of the list',
    'no_longer_approved' => 'Listed as eligible, but no longer an approved member (not removed automatically, BD-63)',
    'by_rules' => 'by the rules: :result',
    'pending' => 'A request for this version is waiting for approval.',
    'requested' => 'Requested. It takes effect when a second person approves it.',
    'done' => 'Done.',

    'statuses' => [
        'draft' => 'Draft',
        'approved' => 'Approved',
        'published' => 'Published',
        'frozen' => 'Frozen',
        'superseded' => 'Replaced',
    ],

    'reasons' => [
        'suspended' => 'Membership suspended',
        'expired' => 'Membership expired',
        'not_approved' => 'Not an approved member',
        'not_member_on_cutoff' => 'Not an approved member on the cut-off date',
        'duration_too_short' => 'Membership too short',
        'validity_ended' => 'Membership validity ended before the cut-off date',
        'fee_not_paid' => 'Membership fee not confirmed as paid',
        'candidate' => 'Candidate (candidates may not vote in this election)',
        'amendment' => 'Removed by an authorized amendment',
    ],

    'rules' => 'Eligibility rules',
    'generate' => 'Generate voter list',
    'generate_intro' => 'Everybody who has ever been a member is checked against the rules. Earlier versions that are not frozen are replaced.',
    'generate_confirm' => 'Generate a new voter list now? Earlier versions that are not frozen are replaced.',
    'generated' => 'Voter list version :number generated.',
    'generation_queued' => 'The voter list is being generated and will appear here.',
    'running' => 'A voter list is being generated. Please reload this page in a moment.',
    'last_problem' => 'The last generation did not finish:',
    'blocked' => 'Not possible yet:',

    'steps' => [
        'approve' => [
            'title' => 'Approval',
            'intro' => 'Review the entries first. A second person has to approve.',
            'confirm' => 'Request approval of this voter list?',
            'request' => 'Request approval',
        ],
        'publish' => [
            'title' => 'Publication',
            'intro' => 'After publication every member sees their own entry. Nobody else’s entry is shown and there is no public list.',
            'confirm' => 'Request publication of this voter list?',
            'request' => 'Request publication',
        ],
        'freeze' => [
            'title' => 'Freeze',
            'intro' => 'Voting uses only the frozen list. Afterwards it changes only through an authorized amendment.',
            'confirm' => 'Request the freeze of this voter list? It cannot be undone.',
            'request' => 'Request freeze',
        ],
    ],

    'events' => [
        'generated' => 'Generated',
        'approved' => 'Approved',
        'published' => 'Published',
        'frozen' => 'Frozen',
    ],

    'amend' => [
        'title' => 'Amendment of the frozen list',
        'intro' => 'Only for authorized corrections. It creates a new version, needs a reason and a second person, and is recorded.',
        'add' => 'Add members',
        'remove' => 'Remove members',
        'help' => 'Membership numbers, separated by commas or lines. Only approved members can be added.',
        'confirm' => 'Request this amendment?',
        'request' => 'Request amendment',
    ],

    'compare' => [
        'title' => 'Compare versions',
        'heading' => 'Version :from → version :to',
        'added' => 'May vote now, could not before',
        'removed' => 'May not vote any more',
        'none' => 'Nobody.',
    ],

    'filter' => [
        'search' => 'Name or Membership number',
        'show' => 'Show',
        'all' => 'All',
        'flagged' => 'No longer approved',
        'empty' => 'No entries.',
    ],

    'export' => [
        'scope' => 'Entries',
        'format' => 'Format',
        'scopes' => [
            'eligible' => 'Eligible voters',
            'excluded' => 'Not eligible',
            'all' => 'All entries',
        ],
        'columns' => [
            'membership_id' => 'Membership number',
            'name' => 'Name',
            'result' => 'Result',
            'reason' => 'Reason',
        ],
    ],

    'own' => [
        'title' => 'Voter list',
        'eligible' => 'You are on the voter list.',
        'eligible_final' => 'You are on the final voter list.',
        'excluded' => 'You are not eligible to vote: :reason.',
        'not_listed' => 'You are not on the voter list.',
        'not_published' => 'The voter list has not been published yet.',
    ],

    'blockers' => [
        'election_status' => 'Voter lists can be changed only between the publication of the election and the opening of voting.',
        'already_frozen' => 'The voter list is frozen. It can only be amended.',
        'rule_missing' => 'Not decided: :rule',
        'cutoff_in_future' => 'The cut-off date has not been reached.',
        'candidates_not_final' => 'Candidates may not vote, so the final candidate list must be published first.',
        'wrong_status' => 'This version is not at the right step.',
        'not_latest' => 'There is a newer version.',
        'rules_changed' => 'The rules have changed since this list was generated. Please generate it again.',
        'empty' => 'Nobody on this list may vote.',
        'voting_started' => 'The voting start has passed (BD-62).',
        'not_frozen' => 'This version is not frozen.',
    ],

    'errors' => [
        'already_generating' => 'A voter list is already being generated.',
        'generation_failed' => 'An error occurred. Please try again.',
        'changed' => 'The stored list does not match its check value. Please inform the technical administrator.',
        'nothing_to_amend' => 'Enter at least one Membership number.',
        'amendment_invalid' => 'A member cannot be added and removed at the same time.',
        'add_not_approved' => 'Only approved members can be added.',
        'add_already_listed' => 'One of these members is already on the list.',
        'remove_not_listed' => 'One of these members is not on the list.',
        'unknown_numbers' => 'Unknown Membership numbers: :numbers',
        'too_many' => 'At most :max members per request.',
    ],

];
