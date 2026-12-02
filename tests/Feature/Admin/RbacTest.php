<?php

namespace Tests\Feature\Admin;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\Rbac\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Permissions come from the role; only active administrators hold any;
 * there is no blanket Super Admin bypass.
 */
class RbacTest extends TestCase
{
    use CreatesAdmins, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRbac();
    }

    public function test_super_admin_holds_every_permission(): void
    {
        $admin = $this->superAdmin();

        foreach (PermissionCatalog::all() as $slug) {
            $this->assertTrue(Gate::forUser($admin)->allows($slug), $slug);
        }
    }

    public function test_officers_hold_only_their_role_grants(): void
    {
        $officer = $this->electionOfficer();
        $verifier = $this->verificationOfficer();

        $this->assertTrue(Gate::forUser($officer)->allows('elections.update'));
        $this->assertFalse(Gate::forUser($officer)->allows('members.approve'));
        $this->assertFalse(Gate::forUser($officer)->allows('admins.manage'));

        $this->assertTrue(Gate::forUser($verifier)->allows('members.approve'));
        $this->assertFalse(Gate::forUser($verifier)->allows('elections.view'));
        $this->assertFalse(Gate::forUser($verifier)->allows('roles.manage'));
    }

    public function test_members_hold_no_permissions(): void
    {
        $member = $this->member();

        foreach (PermissionCatalog::all() as $slug) {
            $this->assertFalse(Gate::forUser($member)->allows($slug), $slug);
        }

        // Even a member-type role with a stray grant gets nothing.
        $memberRole = Role::query()->where('slug', Role::MEMBER)->firstOrFail();
        $memberRole->permissions()->attach(Permission::query()->where('slug', 'members.view')->value('id'));
        $withRole = User::factory()->create(['role_id' => $memberRole->id]);
        $this->assertFalse(Gate::forUser($withRole)->allows('members.view'));
    }

    public function test_inactive_administrators_hold_no_permissions(): void
    {
        $admin = $this->superAdmin(['account_status' => User::STATUS_INACTIVE]);

        $this->assertFalse(Gate::forUser($admin)->allows('admins.manage'));
    }

    public function test_removing_a_grant_takes_effect(): void
    {
        $officer = $this->electionOfficer();
        $role = $officer->role;

        $role->permissions()->detach(Permission::query()->where('slug', 'elections.update')->value('id'));
        $officer->flushPermissionCache();

        $this->assertFalse(Gate::forUser($officer)->allows('elections.update'));
    }

    public function test_unknown_abilities_are_not_granted_to_anyone(): void
    {
        $this->assertFalse(Gate::forUser($this->superAdmin())->allows('elections.delete_everything'));
    }
}
