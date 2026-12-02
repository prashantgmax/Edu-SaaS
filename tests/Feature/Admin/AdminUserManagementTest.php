<?php

namespace Tests\Feature\Admin;

use App\Enums\OtpPurpose;
use App\Models\AdminActivityLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Admin\AdminActionDenied;
use App\Services\Admin\AdminUserService;
use App\Services\Auth\AdminMfaService;
use App\Services\Otp\Channels\FakeOtpChannel;
use App\Services\Otp\OtpService;
use App\Support\LoginIdentifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Administrator accounts: create / update / deactivate / reactivate / reset
 * MFA, self-action guards and the "last active Super Admin" rule.
 */
class AdminUserManagementTest extends TestCase
{
    use CreatesAdmins, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRbac();
        $this->admin = $this->superAdmin(['name' => 'Chief Admin']);
    }

    public function test_super_admin_creates_an_officer_account_without_a_known_password(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->post('/admin/users', [
                'name' => '  Ritu Sharma ', 'email' => ' Ritu.Sharma@Example.org ',
                'mobile' => '98765 43210', 'role' => Role::ELECTION_OFFICER,
            ])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('status');

        $user = User::query()->where('email', 'ritu.sharma@example.org')->firstOrFail();
        $this->assertSame('Ritu Sharma', $user->name);
        $this->assertSame('+919876543210', $user->mobile);
        $this->assertSame(Role::ELECTION_OFFICER, $user->role->slug);
        $this->assertTrue($user->isActive());
        $this->assertFalse(Hash::check('password', $user->password));

        $log = AdminActivityLog::query()->where('action', 'admin.created')->firstOrFail();
        $this->assertSame($this->admin->id, $log->actor_user_id);
        $this->assertSame(Role::SUPER_ADMIN, $log->actor_role);
        $this->assertSame('election_officer', $log->new_value['role']);
        $this->assertArrayNotHasKey('password', $log->new_value);
    }

    public function test_a_new_administrator_sets_their_own_first_password_and_lands_on_the_admin_login(): void
    {
        $this->actingAs($this->admin, 'admin')->post('/admin/users', [
            'name' => 'New Officer', 'email' => 'new.officer@example.org', 'role' => Role::ELECTION_OFFICER,
        ]);
        auth('admin')->logout();

        $this->get('/admin/login')->assertOk()->assertSee('href="'.route('password.request').'"', false);

        $this->post('/forgot-password', ['identifier' => 'new.officer@example.org'])->assertRedirect(route('password.reset'));
        $this->post('/reset-password', [
            'code' => FakeOtpChannel::lastCode(OtpPurpose::PasswordReset),
            'password' => 'Officer2027chosen',
            'password_confirmation' => 'Officer2027chosen',
        ])->assertRedirect(route('admin.login'))->assertSessionHas('status', __('auth.passwords.reset_done'));

        // Password accepted at the admin login → mandatory MFA step next.
        $this->post('/admin/login', ['identifier' => 'new.officer@example.org', 'password' => 'Officer2027chosen'])
            ->assertRedirect(route('admin.mfa'));
    }

    public function test_only_admin_roles_can_be_given_and_identifiers_are_unique(): void
    {
        $this->actingAs($this->admin, 'admin');

        $this->post('/admin/users', ['name' => 'X', 'email' => 'x@example.org', 'role' => Role::MEMBER])
            ->assertSessionHasErrors('role');
        $this->post('/admin/users', ['name' => 'X', 'email' => $this->admin->email, 'role' => Role::ELECTION_OFFICER])
            ->assertSessionHasErrors('email');
        $this->post('/admin/users', ['name' => 'X', 'email' => 'y@example.org', 'mobile' => $this->admin->mobile, 'role' => Role::ELECTION_OFFICER])
            ->assertSessionHasErrors('mobile');

        $this->assertSame(1, User::query()->count());
    }

    public function test_officers_cannot_manage_administrators(): void
    {
        foreach ([$this->electionOfficer(), $this->verificationOfficer()] as $officer) {
            $this->actingAs($officer, 'admin');
            $this->post('/admin/users', ['name' => 'X', 'email' => 'x@example.org', 'role' => Role::SUPER_ADMIN])->assertForbidden();
            $this->post("/admin/users/{$this->admin->id}/deactivate")->assertForbidden();
            $this->put("/admin/users/{$this->admin->id}", ['name' => 'X', 'role' => Role::VERIFICATION_OFFICER])->assertForbidden();
        }

        $this->assertSame(Role::SUPER_ADMIN, $this->admin->fresh()->role->slug);
        $this->assertTrue($this->admin->fresh()->isActive());
    }

    public function test_changing_a_role_is_audited_and_takes_effect(): void
    {
        $officer = $this->electionOfficer(['name' => 'Officer One']);

        $this->actingAs($this->admin, 'admin')
            ->put("/admin/users/{$officer->id}", ['name' => 'Officer One', 'mobile' => $officer->mobile, 'role' => Role::VERIFICATION_OFFICER])
            ->assertRedirect(route('admin.users.index'));

        $officer->refresh();
        $this->assertSame(Role::VERIFICATION_OFFICER, $officer->role->slug);
        $this->assertTrue($officer->hasPermission('members.approve'));
        $this->assertFalse($officer->hasPermission('elections.update'));

        $log = AdminActivityLog::query()->where('action', 'admin.role_changed')->firstOrFail();
        // MySQL's JSON type re-orders object keys, so compare without order.
        $this->assertEquals(['name' => 'Officer One', 'mobile' => $officer->mobile, 'role' => 'election_officer'], $log->old_value);
        $this->assertSame('verification_officer', $log->new_value['role']);
        $this->assertSame($officer->id, $log->subject_id);
    }

    public function test_administrators_cannot_change_their_own_role_or_deactivate_themselves(): void
    {
        $this->superAdmin(); // a second Super Admin exists, so only the self rule applies

        $this->actingAs($this->admin, 'admin')
            ->from("/admin/users/{$this->admin->id}/edit")
            ->put("/admin/users/{$this->admin->id}", ['name' => 'Chief Admin', 'role' => Role::ELECTION_OFFICER])
            ->assertRedirect("/admin/users/{$this->admin->id}/edit")
            ->assertSessionHas('error', __('admin.errors.self_action'));

        $this->post("/admin/users/{$this->admin->id}/deactivate")->assertSessionHas('error', __('admin.errors.self_action'));

        $this->assertSame(Role::SUPER_ADMIN, $this->admin->fresh()->role->slug);
        $this->assertTrue($this->admin->fresh()->isActive());
    }

    public function test_the_last_active_super_admin_cannot_be_deactivated_or_demoted(): void
    {
        // A delegate with admins.manage (granted by the Super Admin) is the only
        // way someone other than the sole Super Admin could act on that account.
        $delegateRole = Role::query()->where('slug', Role::VERIFICATION_OFFICER)->firstOrFail();
        $delegateRole->permissions()->attach(Permission::query()->where('slug', 'admins.manage')->value('id'), ['created_at' => now()]);
        $delegate = $this->verificationOfficer();
        $this->superAdmin(['account_status' => User::STATUS_INACTIVE]); // inactive ones do not count

        $service = app(AdminUserService::class);

        foreach ([
            fn () => $service->deactivate($this->admin, $delegate),
            fn () => $service->update($this->admin, ['name' => 'Chief Admin', 'mobile' => null, 'role' => Role::ELECTION_OFFICER], $delegate),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('The last active Super Admin must be protected.');
            } catch (AdminActionDenied $e) {
                $this->assertSame('admin.errors.last_super_admin', $e->messageKey);
            }
        }

        $this->actingAs($delegate, 'admin')
            ->post("/admin/users/{$this->admin->id}/deactivate")
            ->assertSessionHas('error', __('admin.errors.last_super_admin'));

        $this->admin->refresh();
        $this->assertTrue($this->admin->isActive());
        $this->assertSame(Role::SUPER_ADMIN, $this->admin->role->slug);
    }

    public function test_a_super_admin_can_be_deactivated_while_another_remains(): void
    {
        $second = $this->superAdmin();

        $this->actingAs($this->admin, 'admin')
            ->post("/admin/users/{$second->id}/deactivate", ['reason' => 'Left the association'])
            ->assertSessionHas('status');

        $this->assertFalse($second->fresh()->isActive());
        $log = AdminActivityLog::query()->where('action', 'admin.deactivated')->firstOrFail();
        $this->assertSame('Left the association', $log->reason);
    }

    public function test_deactivation_ends_every_session_and_token_and_reactivation_restores_access(): void
    {
        $officer = $this->electionOfficer();
        $officer->createToken('stray');
        $rememberToken = $officer->remember_token;

        app(AdminUserService::class)->deactivate($officer, $this->admin);

        $officer->refresh();
        $this->assertFalse($officer->isActive());
        $this->assertNotNull($officer->deactivated_at);
        $this->assertSame(0, $officer->tokens()->count());
        $this->assertNotSame($rememberToken, $officer->remember_token);

        // A session that was already open is ended on its next request.
        $this->actingAs($officer, 'admin')->get('/admin/elections')->assertRedirect(route('admin.login'));
        $this->assertGuest('admin');

        app(AdminUserService::class)->reactivate($officer, $this->admin);
        $this->assertTrue($officer->fresh()->isActive());
        $this->assertNull($officer->fresh()->deactivated_at);
        $this->assertSame(1, AdminActivityLog::query()->where('action', 'admin.reactivated')->count());
    }

    public function test_reset_mfa_cancels_open_codes_and_clears_lockouts(): void
    {
        $officer = $this->electionOfficer();
        app(AdminMfaService::class)->challenge($officer, request());
        $lockKey = 'login-lock:admin:'.LoginIdentifier::parse($officer->email)->hash();
        RateLimiter::hit($lockKey, 900);

        $this->assertNotNull(app(OtpService::class)->activeChallenge(OtpPurpose::AdminMfa, AdminMfaService::identifier($officer)));

        $this->actingAs($this->admin, 'admin')
            ->post("/admin/users/{$officer->id}/reset-mfa")
            ->assertSessionHas('status', __('admin.users.mfa_reset'));

        $this->assertNull(app(OtpService::class)->activeChallenge(OtpPurpose::AdminMfa, AdminMfaService::identifier($officer)));
        $this->assertSame(0, RateLimiter::attempts($lockKey));
        $this->assertSame(1, AdminActivityLog::query()->where('action', 'admin.mfa_reset')->where('subject_id', $officer->id)->count());
    }

    public function test_member_accounts_are_not_managed_here(): void
    {
        $member = $this->member();

        $this->actingAs($this->admin, 'admin');
        $this->get("/admin/users/{$member->id}/edit")->assertNotFound();
        $this->post("/admin/users/{$member->id}/deactivate")->assertSessionHas('error', __('admin.errors.not_admin_account'));
        $this->get('/admin/users')->assertOk()->assertDontSee($member->email);

        $this->assertTrue($member->fresh()->isActive());
    }

    public function test_the_email_cannot_be_changed_on_update(): void
    {
        $officer = $this->electionOfficer();
        $email = $officer->email;

        $this->actingAs($this->admin, 'admin')
            ->put("/admin/users/{$officer->id}", ['name' => 'Renamed', 'email' => 'new@example.org', 'role' => Role::ELECTION_OFFICER]);

        $this->assertSame($email, $officer->fresh()->email);
        $this->assertSame('Renamed', $officer->fresh()->name);
    }
}
