<?php

namespace Tests\Unit\Rbac;

use App\Support\Rbac\PermissionCatalog;
use Tests\TestCase;

/**
 * The permission catalog is exactly the roadmap Phase 4 list; roles are
 * exactly the five SRS roles; there are no location / level based roles.
 */
class PermissionCatalogTest extends TestCase
{
    private const ROADMAP_PERMISSIONS = [
        'members.view', 'members.search', 'members.verify', 'members.approve', 'members.reject', 'members.suspend',
        'members.reactivate', 'members.edit', 'members.import', 'members.export',
        'cards.generate', 'cards.revoke', 'plans.manage',
        'payments.view', 'payments.reconcile', 'payments.refund_record',
        'locations.manage', 'masters.manage',
        'elections.view', 'elections.create', 'elections.update', 'elections.publish', 'elections.assign_officers',
        'positions.manage', 'election_rules.manage',
        'nominations.view', 'nominations.review', 'nominations.approve', 'nominations.reject',
        'candidates.publish',
        'voters.generate', 'voters.approve', 'voters.publish', 'voters.freeze', 'voters.amend', 'voters.export',
        'voting.monitor',
        'results.count', 'results.verify', 'results.approve', 'results.publish', 'results.resolve_tie',
        'approvals.check',
        'notifications.templates', 'notifications.channels', 'notifications.send',
        'website.manage', 'support.view', 'support.reply', 'reports.view', 'reports.export',
        'audit.view', 'settings.manage', 'admins.manage', 'roles.manage',
    ];

    public function test_catalog_matches_the_roadmap_list(): void
    {
        $this->assertEqualsCanonicalizing(self::ROADMAP_PERMISSIONS, PermissionCatalog::all());
        $this->assertCount(55, PermissionCatalog::all());
    }

    public function test_roles_are_exactly_the_five_srs_roles(): void
    {
        $this->assertSame(
            ['super_admin', 'election_officer', 'verification_officer', 'member', 'candidate'],
            array_keys((array) config('rbac.roles')),
        );

        foreach (array_keys((array) config('rbac.roles')) as $slug) {
            $this->assertDoesNotMatchRegularExpression('/state|district|block|national_admin/', $slug);
        }
    }

    public function test_default_grants_reference_only_catalog_permissions(): void
    {
        foreach ((array) config('rbac.default_grants') as $role => $grants) {
            foreach ($grants as $slug) {
                $this->assertTrue($slug === '*' || PermissionCatalog::has($slug), "{$role}: unknown permission {$slug}");
            }
        }

        $this->assertSame(PermissionCatalog::all(), PermissionCatalog::defaultGrants('super_admin'));
        $this->assertSame([], PermissionCatalog::defaultGrants('member'));
        $this->assertSame([], PermissionCatalog::defaultGrants('candidate'));
    }

    public function test_officers_do_not_get_global_or_escalation_permissions_by_default(): void
    {
        foreach (['election_officer', 'verification_officer'] as $role) {
            $grants = PermissionCatalog::defaultGrants($role);
            foreach (['admins.manage', 'roles.manage', 'settings.manage', 'elections.create', 'elections.assign_officers', 'audit.view'] as $sensitive) {
                $this->assertNotContains($sensitive, $grants, "{$role} must not get {$sensitive} by default");
            }
        }
    }

    public function test_every_permission_and_group_has_labels_in_both_languages(): void
    {
        foreach (['en', 'hi'] as $locale) {
            app()->setLocale($locale);
            foreach (PermissionCatalog::grouped() as $group => $slugs) {
                $this->assertNotSame("rbac.groups.{$group}", __("rbac.groups.{$group}"));
                foreach ($slugs as $slug) {
                    $this->assertNotSame("rbac.permissions.{$slug}", __("rbac.permissions.{$slug}"), "{$locale}: {$slug}");
                }
            }
        }
    }
}
