<?php

return [

    'title' => 'Candidates',
    'intro' => 'Scrutiny of the nominations and the final candidate list of this election.',
    'review_nominations' => 'Review nominations',
    'post' => 'Post',
    'seats' => 'Seats',
    'candidates' => 'Approved candidates',
    'none' => 'No approved candidates.',
    'place' => 'Place on the ballot',
    'nominations_by_status' => 'Nominations by status',

    'scrutiny' => [
        'title' => 'Scrutiny',
        'intro' => 'When every nomination is decided, complete the scrutiny. After that no nomination can be submitted or decided any more.',
        'complete' => 'Complete scrutiny',
        'confirm' => 'Complete the scrutiny of this election? This cannot be undone.',
        'blocked' => 'Scrutiny cannot be completed yet:',
        'done' => 'Scrutiny is completed. Withdrawal Date: :time.',
    ],
    'scrutiny_completed' => 'Scrutiny completed.',

    'final' => [
        'title' => 'Final candidate list',
        'intro' => 'The final list is published after a second person approves it. It cannot be changed afterwards, and the ballots are created from it.',
        'blocked' => 'The final list cannot be published yet:',
        'request' => 'Request publication',
        'confirm' => 'Request publication of the final candidate list?',
        'pending' => 'A request is waiting for approval. Any change of a nomination or candidate makes it invalid.',
        'open_request' => 'Open request',
        'order' => 'Order on the ballot: :order',
        'manual_help' => 'Enter the place of every candidate (1, 2, 3 …), each place once per post.',
    ],
    'publish_requested' => 'Publication requested. It takes effect when a second person approves it.',
    'published' => 'Final candidate list published.',
    'random_note' => 'The order is drawn at random when the list is published.',

    'flags' => [
        'empty' => 'No candidate for this post. What happens is not decided yet (BD-17); voting cannot open without a decision.',
        'uncontested' => 'Not more candidates than seats. What happens is not decided yet (BD-17); nobody is declared elected by this list.',
        'membership' => 'membership status now: :status',
    ],

    'blockers' => [
        'not_in_scrutiny' => 'The election is not in the scrutiny phase.',
        'open_nominations' => 'There are nominations without a decision.',
        'payments_open' => 'A nomination fee is being paid at the moment. Please wait until the payment is finished or has expired.',
        'scrutiny_not_completed' => 'Scrutiny is not completed.',
        'withdrawal_open' => 'Candidates can still withdraw.',
        'before_final_date' => 'The Final Candidate Date has not been reached.',
        'voting_started' => 'The voting start has passed (BD-54).',
        'already_published' => 'The final list is already published.',
    ],

    'errors' => [
        'order_incomplete' => 'Every candidate needs a place, and each place may be used only once per post.',
    ],

    'public' => [
        'title' => 'Candidate List',
        'empty' => 'No final candidate list has been published.',
        'view' => 'View candidates',
        'none' => 'There is no candidate for this post.',
        'membership_id' => 'Membership ID',
        'designation' => 'Designation',
        'institution' => 'Institution',
        'introduction' => 'Introduction',
        'manifesto' => 'Manifesto',
        'photo' => 'Photo of :name',
        'election' => 'View election',
    ],

];
