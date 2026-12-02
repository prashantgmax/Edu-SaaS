<?php

/*
|--------------------------------------------------------------------------
| Roles & permissions (SRS §3) — single source of truth for seeding
|--------------------------------------------------------------------------
|
| Roles: exactly the five SRS roles. There is NO National / State /
| District / Block admin level. "candidate" is a capability derived from a
| member having a nomination (C-07); it is listed for the RBAC matrix only.
|
| Permissions: the PROPOSED list from roadmap Phase 4 (editable by Super
| Admin). Default grants for roles other than Super Admin are defined and
| confirmed in Phase 4 (docs/RBAC.md). Seeders create missing rows only and
| never remove or overwrite existing ones.
|
*/

return [

    'roles' => [
        'super_admin' => ['admin_panel' => true],
        'election_officer' => ['admin_panel' => true],
        'verification_officer' => ['admin_panel' => true],
        'member' => ['admin_panel' => false],
        'candidate' => ['admin_panel' => false],
    ],

    'permissions' => [
        'members' => ['view', 'search', 'verify', 'approve', 'reject', 'suspend', 'reactivate', 'edit', 'import', 'export'],
        'cards' => ['generate', 'revoke'],
        'plans' => ['manage'],
        'payments' => ['view', 'reconcile', 'refund_record'],
        'locations' => ['manage'],
        'masters' => ['manage'],
        'elections' => ['view', 'create', 'update', 'publish', 'assign_officers'],
        'positions' => ['manage'],
        'election_rules' => ['manage'],
        'nominations' => ['view', 'review', 'approve', 'reject'],
        'candidates' => ['publish'],
        'voters' => ['generate', 'approve', 'publish', 'freeze', 'amend', 'export'],
        'voting' => ['monitor'],
        'results' => ['count', 'verify', 'approve', 'publish', 'resolve_tie'],
        'approvals' => ['check'],
        'notifications' => ['templates', 'channels', 'send'],
        'website' => ['manage'],
        'support' => ['view', 'reply'],
        'reports' => ['view', 'export'],
        'audit' => ['view'],
        'settings' => ['manage'],
        'admins' => ['manage'],
        'roles' => ['manage'],
    ],

    /*
    | Default grants.
    |
    | super_admin: every permission, always (SRS §3 "complete control"); its
    | grants cannot be edited and new permissions are added automatically.
    |
    | election_officer / verification_officer: PROPOSED defaults (Phase 4,
    | docs/RBAC.md, C-06, C-21) — applied once when the role is first set up
    | and editable afterwards by Super Admin. They take effect only inside the
    | officer's assignments (policies), never globally.
    |
    | member / candidate: no permissions — access to their own records is
    | ownership-based (policies), not permission-based.
    */
    'default_grants' => [
        'super_admin' => ['*'],

        'election_officer' => [
            'elections.view', 'elections.update',
            'positions.manage', 'election_rules.manage',
            'nominations.view', 'nominations.review', 'nominations.approve', 'nominations.reject',
            'candidates.publish',
            'voters.generate', 'voters.approve', 'voters.publish', 'voters.freeze', 'voters.export',
            'voting.monitor',
            'results.count', 'results.verify',
            'approvals.check',
            'reports.view',
        ],

        'verification_officer' => [
            'members.view', 'members.search', 'members.verify', 'members.approve', 'members.reject',
            'nominations.view', 'nominations.review',
        ],
    ],

];
