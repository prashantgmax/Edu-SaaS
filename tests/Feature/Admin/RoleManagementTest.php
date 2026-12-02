<?php

namespace Tests\Feature\Admin;

use App\Models\AdminActivityLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Admin\AdminActionDenied;
use App\Services\Admin\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Role permission editing and its privilege-escalation guards.
 */
class RoleManagementTest extends TestCase
{
    use CreatesAdmins, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRbac();
        $this->admin = $this->superAdmin();
    }

    private function role(string $slug): Role
    {
        return Role::query()->where('slug', $slug)->firstOrFail();
    }

    /**
     * @return list<string>
     */
    private function grants(string $slug): array
    {
        return $this->role($slug)->permissions()->orderBy('slug')->pluck('slug')->all();
    }

    private function grantTo(string $roleSlug, string $permission): void
    {
        $this->role($roleSlug)->permissions()->attach(Permission::query()->where('slug', $permission)->value('id'), ['created_at' => now()]);
    }

    public function test_super_admin_changes_officer_permissions_and_the_change_is_audited(): void
    {
        $before = $this->grants(Role::ELECTION_OFFICER);
        $new = array_values(array_diff($before, ['voters.freeze']));
        $new[] = 'reports.export';

        $this->actingAs($this->admin, 'admin')
            ->put('/admin/roles/'.$this->role(Role::ELECTION_OFFICER)->id, ['permissions' => $new])
            ->assertRedirect(route('admin.roles.index'))
            ->assertSessionHas('status');

        $after = $this->grants(Role::ELECTION_OFFICER);
        $this->assertNotContains('voters.freeze', $after);
        $this->assertContains('reports.export', $after);

        $log = AdminActivityLog::query()->where('action', 'role.permissions_changed')->firstOrFail();
        $this->assertSame('roles', $log->module);
        $this->assertSame($before, $log->old_value['permissions']);
        $this->assertSame($after, $log->new_value['permissions']);
        $this->assertSame(['reports.export'], $log->new_value['added']);
        $this->assertSame(['voters.freeze'], $log->new_value['removed']);
    }

    public function test_changes_apply_to_signed_in_officers_on_their_next_request(): void
    {
        $officer = $this->electionOfficer();
        $this->actingAs($officer, 'admin')->get('/admin/elections')->assertOk();

        app(RoleService::class)->updatePermissions($this->role(Role::ELECTION_OFFICER), [], $this->admin);

        // Fresh request → fresh permission lookup.
        $this->actingAs($officer->fresh(), 'admin')->get('/admin/elections')->assertForbidden();
    }

    public function test_an_unchecked_form_removes_every_permission(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->put('/admin/roles/'.$this->role(Role::VERIFICATION_OFFICER)->id, [])
            ->assertRedirect(route('admin.roles.index'));

        $this->assertSame([], $this->grants(Role::VERIFICATION_OFFICER));
    }

    public function test_super_admin_and_member_roles_cannot_be_edited(): void
    {
        foreach ([Role::SUPER_ADMIN, Role::MEMBER, Role::CANDIDATE] as $slug) {
            $before = $this->grants($slug);

            $this->actingAs($this->admin, 'admin')
                ->put('/admin/roles/'.$this->role($slug)->id, ['permissions' => ['members.view']])
                ->assertSessionHas('error', __('admin.errors.role_not_editable'));

            $this->assertSame($before, $this->grants($slug), $slug);
        }
    }

    public function test_nobody_can_edit_their_own_role(): void
    {
        $this->grantTo(Role::VERIFICATION_OFFICER, 'roles.manage');
        $verifier = $this->verificationOfficer();
        $before = $this->grants(Role::VERIFICATION_OFFICER);

        $this->actingAs($verifier, 'admin')
            ->put('/admin/roles/'.$this->role(Role::VERIFICATION_OFFICER)->id, ['permissions' => array_merge($before, ['admins.manage'])])
            ->assertSessionHas('error', __('admin.errors.own_role'));

        $this->assertSame($before, $this->grants(Role::VERIFICATION_OFFICER));
    }

    public function test_nobody_can_grant_a_permission_they_do_not_hold(): void
    {
        $this->grantTo(Role::VERIFICATION_OFFICER, 'roles.manage');
        $verifier = $this->verificationOfficer();
        $before = $this->grants(Role::ELECTION_OFFICER);

        $this->actingAs($verifier, 'admin')
            ->put('/admin/roles/'.$this->role(Role::ELECTION_OFFICER)->id, ['permissions' => array_merge($before, ['admins.manage'])])
            ->assertSessionHas('error', __('admin.errors.escalation'));
        $this->assertSame($before, $this->grants(Role::ELECTION_OFFICER));

        // Granting something they do hold is allowed.
        $this->put('/admin/roles/'.$this->role(Role::ELECTION_OFFICER)->id, ['permissions' => array_merge($before, ['members.approve'])])
            ->assertSessionHas('status');
        $this->assertContains('members.approve', $this->grants(Role::ELECTION_OFFICER));
        $this->assertSame(0, AdminActivityLog::query()->where('action', 'role.permissions_changed')->where('actor_user_id', '!=', $verifier->id)->count());
    }

    public function test_unknown_permissions_are_rejected(): void
    {
        $before = $this->grants(Role::ELECTION_OFFICER);

        $this->actingAs($this->admin, 'admin')
            ->put('/admin/roles/'.$this->role(Role::ELECTION_OFFICER)->id, ['permissions' => ['elections.view', 'system.root']])
            ->assertSessionHasErrors('permissions.1');
        $this->assertSame($before, $this->grants(Role::ELECTION_OFFICER));

        $this->expectExceptionObject(new AdminActionDenied('admin.errors.unknown_permission'));
        app(RoleService::class)->updatePermissions($this->role(Role::ELECTION_OFFICER), ['system.root'], $this->admin);
    }

    public function test_officers_cannot_open_role_management(): void
    {
        foreach ([$this->electionOfficer(), $this->verificationOfficer()] as $officer) {
            $this->actingAs($officer, 'admin');
            $this->get('/admin/roles')->assertForbidden();
            $this->put('/admin/roles/'.$this->role(Role::ELECTION_OFFICER)->id, ['permissions' => []])->assertForbidden();
        }

        $this->assertNotSame([], $this->grants(Role::ELECTION_OFFICER));
    }

    public function test_saving_without_changes_writes_no_audit_entry(): void
    {
        app(RoleService::class)->updatePermissions($this->role(Role::ELECTION_OFFICER), $this->grants(Role::ELECTION_OFFICER), $this->admin);

        $this->assertSame(0, AdminActivityLog::query()->where('action', 'role.permissions_changed')->count());
    }

    public function test_role_screens_render_in_both_languages(): void
    {
        foreach (['en', 'hi'] as $locale) {
            $this->admin->forceFill(['locale' => $locale])->save();
            $this->actingAs($this->admin, 'admin');

            $this->get('/admin/roles')->assertOk()->assertSee(__('rbac.roles.election_officer', [], $locale));
            $this->get('/admin/roles/'.$this->role(Role::ELECTION_OFFICER)->id.'/edit')
                ->assertOk()
                ->assertSee(__('rbac.permissions.voters.freeze', [], $locale));
        }
    }
}
