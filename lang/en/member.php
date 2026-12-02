<?php

return [

    // SRS §6 — exactly these fourteen items, in this order.
    'menu' => [
        'profile' => 'My Profile',
        'edit_profile' => 'Edit Profile',
        'membership' => 'My Membership',
        'card' => 'Download ID Card',
        'renewal' => 'Renewal',
        'payments' => 'Payment History',
        'receipts' => 'Receipts',
        'elections' => 'Available Elections',
        'nominations' => 'My Nominations',
        'voting' => 'My Voting',
        'results' => 'Election Results',
        'notifications' => 'Notifications',
        'password' => 'Password Management',
        'support' => 'Support Tickets',
    ],

    'unread' => ':count unread',

    'profile' => [
        'not_started' => 'You have not applied for membership yet.',
        'draft' => 'Your application is not submitted yet. You can still change these details in the application.',
        'documents' => 'Documents',
        'no_document' => 'Not uploaded',
        'saved' => 'Your profile has been updated.',
        'edit_intro' => 'You can change the details below. All other details can be changed only by the association.',
        'edit_closed' => 'Your details can be changed only by the association. If something is wrong, please contact the association.',
    ],

    'membership' => [
        'none' => 'You do not have a membership yet.',
        'periods' => 'Membership periods',
    ],

    'receipts' => [
        'empty' => 'You have no receipts yet.',
    ],

    'elections' => [
        'intro' => 'Elections announced by the association.',
        'empty' => 'There are no elections at the moment.',
        'code' => 'Code',
        'status' => 'Status',
        'positions' => 'Posts',
        'nominations' => 'Nominations',
        'voting' => 'Voting',
        'result' => 'Result',
        'not_set' => 'Not announced yet',
    ],

    'nominations' => [
        'empty' => 'You have not submitted any nominations.',
        'election' => 'Election',
        'position' => 'Post',
        'number' => 'Nomination ID',
        'submitted' => 'Submitted on',
        'reason' => 'Reason',
    ],

    'voting' => [
        'intro' => 'This page shows only whether you voted. Your choice is secret and is not stored with your name, so nobody can show it — not even to you.',
        'empty' => 'There is nothing to show yet.',
        'voted' => 'Voted',
        'not_voted' => 'Not voted',
        'reference_note' => 'The confirmation reference is shown once, right after you vote. It proves that you voted, never what you chose.',
    ],

    'results' => [
        'empty' => 'No election results have been published yet.',
    ],

    'notifications' => [
        'empty' => 'You have no notifications.',
        'new' => 'New',
        'mark_read' => 'Mark as read',
        'mark_all' => 'Mark all as read',
        'all_read' => 'All notifications are marked as read.',
        'events' => [
            'other' => 'Notification from the association',
            'payment_succeeded' => 'Your payment was received.',
            'payment_failed' => 'A payment was not completed.',
            'voting_started' => 'Voting has started. Open “My Voting” to vote.',
            'vote_recorded' => 'Your vote has been recorded.',
            'result_published' => 'An election result has been published.',
        ],
    ],

    'password' => [
        'intro' => 'After the change you are signed out on all other devices.',
        'current' => 'Current password',
        'submit' => 'Change password',
        'changed' => 'Your password has been changed. Other devices have been signed out.',
        'wrong' => 'The current password is not correct.',
        'throttled' => 'Too many wrong attempts. Please try again in :minutes minute(s).',
    ],

    'support' => [
        'empty' => 'You have no support tickets.',
        'number' => 'Ticket number',
        'subject' => 'Subject',
        'category' => 'Category',
        'status' => 'Status',
        'created' => 'Created on',
    ],

];
