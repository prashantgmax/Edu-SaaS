<?php

return [

    // SRS §3 roles.
    'roles' => [
        'super_admin' => 'Super Admin',
        'election_officer' => 'Election Officer',
        'verification_officer' => 'Verification Officer',
        'member' => 'Member',
        'candidate' => 'Candidate',
    ],

    'role_descriptions' => [
        'super_admin' => 'Complete control of the software, users, settings, membership and elections.',
        'election_officer' => 'Configuration and operational management of assigned elections only.',
        'verification_officer' => 'Member and nomination document verification — assigned tasks only.',
        'member' => 'Own profile, membership, eligible elections and voting.',
        'candidate' => 'Nomination submission and candidate information (a member with a nomination).',
    ],

    'groups' => [
        'members' => 'Members',
        'cards' => 'ID cards',
        'plans' => 'Membership plans',
        'payments' => 'Payments',
        'locations' => 'Location Master',
        'masters' => 'Masters',
        'elections' => 'Elections',
        'positions' => 'Positions',
        'election_rules' => 'Election rules',
        'nominations' => 'Nominations',
        'candidates' => 'Candidates',
        'voters' => 'Voter lists',
        'voting' => 'Voting',
        'results' => 'Results',
        'approvals' => 'Maker-checker',
        'notifications' => 'Notifications',
        'website' => 'Website',
        'support' => 'Support',
        'reports' => 'Reports',
        'audit' => 'Audit',
        'settings' => 'Settings',
        'admins' => 'Administrators',
        'roles' => 'Roles',
    ],

    'permissions' => [
        'members' => [
            'view' => 'View members',
            'search' => 'Search members',
            'verify' => 'Verify applications and documents',
            'approve' => 'Approve membership',
            'reject' => 'Reject membership',
            'suspend' => 'Suspend members',
            'reactivate' => 'Reactivate members',
            'edit' => 'Correct member profiles',
            'import' => 'Import members (Excel)',
            'export' => 'Export members',
        ],
        'cards' => [
            'generate' => 'Generate ID cards',
            'revoke' => 'Revoke ID cards',
        ],
        'plans' => [
            'manage' => 'Manage membership plans and fees',
        ],
        'payments' => [
            'view' => 'View payments',
            'reconcile' => 'Reconcile payments',
            'refund_record' => 'Record refunds',
        ],
        'locations' => [
            'manage' => 'Manage the Location Master',
        ],
        'masters' => [
            'manage' => 'Manage dropdown masters',
        ],
        'elections' => [
            'view' => 'View elections',
            'create' => 'Create elections',
            'update' => 'Configure elections',
            'publish' => 'Publish elections',
            'assign_officers' => 'Assign election officers',
        ],
        'positions' => [
            'manage' => 'Manage positions and seats',
        ],
        'election_rules' => [
            'manage' => 'Manage election rules',
        ],
        'nominations' => [
            'view' => 'View nominations',
            'review' => 'Review nominations',
            'approve' => 'Approve nominations',
            'reject' => 'Reject nominations',
        ],
        'candidates' => [
            'publish' => 'Publish the candidate list',
        ],
        'voters' => [
            'generate' => 'Generate voter lists',
            'approve' => 'Approve voter lists',
            'publish' => 'Publish voter lists',
            'freeze' => 'Freeze voter lists',
            'amend' => 'Amend frozen voter lists',
            'export' => 'Export voter lists',
        ],
        'voting' => [
            'monitor' => 'Monitor voting',
        ],
        'results' => [
            'count' => 'Run the vote count',
            'verify' => 'Verify results',
            'approve' => 'Approve results',
            'publish' => 'Publish results',
            'resolve_tie' => 'Resolve ties',
        ],
        'approvals' => [
            'check' => 'Approve maker-checker requests',
        ],
        'notifications' => [
            'templates' => 'Manage notification templates',
            'channels' => 'Manage notification channels',
            'send' => 'Send notifications',
        ],
        'website' => [
            'manage' => 'Manage website content',
        ],
        'support' => [
            'view' => 'View support tickets',
            'reply' => 'Reply to support tickets',
        ],
        'reports' => [
            'view' => 'View reports',
            'export' => 'Export reports',
        ],
        'audit' => [
            'view' => 'View audit logs',
        ],
        'settings' => [
            'manage' => 'Manage settings',
        ],
        'admins' => [
            'manage' => 'Manage administrator accounts',
        ],
        'roles' => [
            'manage' => 'Manage roles and permissions',
        ],
    ],

];
