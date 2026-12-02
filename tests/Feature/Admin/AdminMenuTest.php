<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * "Each role sees only permitted menus and routes" and "Member cannot access
 * admin routes" (roadmap Phase 4).
 */
class AdminMenuTest extends TestCase
{
    use CreatesAdmins, RefreshDatabase;

    private const ROUTES = [
        'users' => '/admin/users',
        'roles' => '/admin/roles',
        'elections' => '/admin/elections',
        'settings' => '/admin/settings',
        'plans' => '/admin/plans',
        'masters' => '/admin/masters',
        'locations' => '/admin/locations',
        'verification' => '/admin/verification',
        'members' => '/admin/members',
        'approvals' => '/admin/approvals',
        'nominations' => '/admin/nominations',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRbac();
    }

    /**
     * @param  list<string>  $allowed
     */
    private function assertAccess(\App\Models\User $user, array $allowed): void
    {
        $dashboard = $this->actingAs($user, 'admin')->get('/admin')->assertOk();

        foreach (self::ROUTES as $key => $path) {
            $link = 'href="'.url($path).'"';
            if (in_array($key, $allowed, true)) {
                $dashboard->assertSee($link, false)->assertSee(__("admin.menu.{$key}"));
                $this->get($path)->assertOk();
            } else {
                $dashboard->assertDontSee($link, false);
                $this->get($path)->assertForbidden();
            }
        }
    }

    public function test_super_admin_sees_everything(): void
    {
        $this->assertAccess($this->superAdmin(), array_keys(self::ROUTES));
    }

    public function test_election_officer_sees_only_elections_nominations_and_approvals(): void
    {
        $this->assertAccess($this->electionOfficer(), ['elections', 'nominations', 'approvals']);
    }

    public function test_verification_officer_sees_only_the_verification_queue_and_assigned_members(): void
    {
        $this->assertAccess($this->verificationOfficer(), ['verification', 'members', 'nominations']);
    }

    public function test_members_cannot_reach_any_admin_route(): void
    {
        $member = $this->member();

        foreach (array_merge(['/admin'], array_values(self::ROUTES)) as $path) {
            $this->actingAs($member, 'web')->get($path)->assertRedirect(route('admin.login'));
        }

        // Even if a member session were placed on the admin guard, it is rejected.
        $this->actingAs($member, 'admin')->get('/admin/users')->assertRedirect(route('admin.login'));
        $this->assertGuest('admin');
    }

    public function test_guests_are_sent_to_the_admin_login(): void
    {
        foreach (self::ROUTES as $path) {
            $this->get($path)->assertRedirect(route('admin.login'));
        }
    }
}
