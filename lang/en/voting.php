<?php

return [

    'title' => 'Online voting',
    'vote_now' => 'Vote now',
    'open_for_you' => 'Voting is open: :election',
    'starts_at' => 'Voting starts on :time.',
    'ended_at' => 'Voting ended on :time.',
    'until' => 'You can vote until :time.',
    'all_voted' => 'You have voted for every post of this election.',
    'verified' => 'Your identity has been verified.',
    'to_ballot' => 'Go to the ballot',
    'left' => 'You have left voting.',
    'session_opened' => 'Your identity has been verified. You can vote now.',

    'rules' => [
        'one_vote' => 'You have one vote for each post.',
        'secret' => 'Your vote is secret. It is stored without your name; nobody can see whom you chose, not even the association.',
        'final' => 'A vote that has been submitted cannot be changed or cast again.',
        'private_place' => 'Vote alone, where nobody can see your screen.',
    ],

    'verify' => [
        'title' => 'Verify your identity',
        'intro' => 'Before voting we send you a one-time code.',
        'send' => 'Send code',
        'sent_to' => 'The code was sent to :destination.',
        'submit' => 'Verify',
    ],

    'session' => [
        'note' => 'For your safety voting ends after :minutes minutes without activity.',
        'warning' => 'Your voting session ends in less than a minute. Please continue now, otherwise you have to verify yourself again.',
        'leave' => 'Leave voting',
    ],

    'ballot' => [
        'title' => 'Ballot',
        'intro' => 'Choose one candidate for each post. Nothing is recorded until you submit on the next page.',
        'not_now' => 'Do not vote for this post now (possible later, while voting is open)',
        'continue' => 'Continue',
        'next' => 'On the next page you can check your choice before you submit it.',
    ],

    'confirm' => [
        'title' => 'Check your vote',
        'warning' => 'Please check your choice. After you submit, it cannot be changed.',
        'skipped' => 'You are not voting for this post now.',
        'submit' => 'Submit my vote',
        'change' => 'Change',
        'change_note' => 'For secrecy your choice is not kept. If you change it, the ballot starts empty again.',
    ],

    'done' => [
        'title' => 'Your vote has been recorded',
        'recorded' => 'Thank you. Your vote has been recorded.',
        'references' => 'Vote confirmation reference',
        'note' => 'The reference is shown only now. Please write it down. It proves that you voted, never whom you chose.',
        'print' => 'Print',
        'more' => 'Vote for the other posts',
    ],

    'notifications' => [
        'started' => [
            'subject' => 'Voting has started: :election',
            'line' => 'Voting for “:election” has started.',
            'until' => 'You can vote until :until.',
            'sign_in' => 'Please sign in to the website of the association and open “My Voting”.',
        ],
        'recorded' => [
            'subject' => 'Your vote has been recorded: :election',
            'line' => 'A vote from your account for “:election” has been recorded.',
            'secret' => 'This message does not say whom you chose: your vote is stored without your name.',
            'not_you' => 'If you did not vote yourself, please inform the association immediately.',
            'view' => 'My Voting',
        ],
    ],

    'errors' => [
        'not_open' => 'Voting is not open.',
        'not_eligible' => 'You are not on the final voter list of this election.',
        'nothing_left' => 'You have already voted for every post.',
        'step_up' => 'Please verify yourself again with a new code.',
        'session' => 'Your voting session has ended. Please verify yourself again.',
        'already_voted' => 'You have already voted for this post.',
        'invalid_choice' => 'This choice is not on the ballot.',
        'nothing_chosen' => 'Please choose a candidate.',
        'not_confirmed' => 'Please check your choice again before you submit it.',
        'multi_selection' => 'Voting for this post is not available yet.',
        'not_stored' => 'Your vote could not be stored. Nothing was recorded. Please try again.',
    ],

];
