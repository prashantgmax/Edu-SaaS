<?php

namespace Tests\Feature\Auth;

use App\Enums\OtpPurpose;
use App\Models\LoginLog;
use App\Models\Role;
use App\Models\User;
use App\Services\Otp\Channels\FakeOtpChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * Separate admin login with mandatory multi-factor authentication (SRS §20).
 */
class AdminAuthTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->withRole(Role::SUPER_ADMIN)->withMobile()->create([
            'name' => 'Chief Admin',
            'email' => 'admin@example.org',
            'password' => 'Admin-pass-2026',
        ]);
    }

    private function passPasswordStep(): void
    {
        $this->post('/admin/login', ['identifier' => 'admin@example.org', 'password' => 'Admin-pass-2026'])
            ->assertRedirect(route('admin.mfa'));
    }

    public function test_password_alone_does_not_sign_an_administrator_in(): void
    {
        $this->passPasswordStep();

        $this->assertGuest('admin');
        $this->get('/admin')->assertRedirect(route('admin.login'));
        $this->get('/admin/mfa')->assertOk()->assertSee(__('auth.admin.mfa_heading'));
        $this->assertTrue(LoginLog::query()->where('user_id', $this->admin->id)->where('event', 'mfa_challenge')->exists());
    }

    public function test_correct_mfa_code_signs_in_to_the_admin_panel(): void
    {
        $this->passPasswordStep();

        $this->post('/admin/mfa', ['code' => FakeOtpChannel::lastCode(OtpPurpose::AdminMfa)])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($this->admin, 'admin');
        $this->assertGuest('web');
        $this->get('/admin')->assertOk()->assertSee('Chief Admin')->assertSee(__('rbac.roles.super_admin'));
        $this->assertTrue(LoginLog::query()->where('user_id', $this->admin->id)->where('event', 'mfa_success')->exists());
        $this->assertTrue(LoginLog::query()->where('user_id', $this->admin->id)->where('guard', 'admin')->where('event', 'success')->exists());
    }

    public function test_wrong_mfa_code_is_rejected_and_too_many_restart_the_login(): void
    {
        $this->passPasswordStep();
        $code = FakeOtpChannel::lastCode(OtpPurpose::AdminMfa);
        $wrong = $code === '000000' ? '111111' : '000000';

        $this->from('/admin/mfa')->post('/admin/mfa', ['code' => $wrong])
            ->assertRedirect('/admin/mfa')->assertSessionHasErrors('code');
        $this->assertGuest('admin');
        $this->assertTrue(LoginLog::query()->where('event', 'mfa_failure')->exists());

        for ($i = 2; $i <= (int) config('otp.max_attempts'); $i++) {
            $response = $this->post('/admin/mfa', ['code' => $wrong]);
        }
        $response->assertRedirect(route('admin.login'));

        // The pending login is gone: even the right code no longer works.
        $this->post('/admin/mfa', ['code' => $code])->assertRedirect(route('admin.login'));
        $this->assertGuest('admin');
    }

    public function test_pending_mfa_step_expires(): void
    {
        $this->passPasswordStep();
        $code = FakeOtpChannel::lastCode(OtpPurpose::AdminMfa);

        $this->travel(11)->minutes();

        $this->post('/admin/mfa', ['code' => $code])->assertRedirect(route('admin.login'));
        $this->assertGuest('admin');
    }

    public function test_mfa_page_without_password_step_redirects_to_login(): void
    {
        $this->get('/admin/mfa')->assertRedirect(route('admin.login'));
        $this->post('/admin/mfa', ['code' => '123456'])->assertRedirect(route('admin.login'));
    }

    public function test_member_accounts_cannot_use_the_admin_login(): void
    {
        User::factory()->create(['email' => 'member@example.org', 'password' => 'Teacher2026pass']);

        $this->post('/admin/login', ['identifier' => 'member@example.org', 'password' => 'Teacher2026pass'])
            ->assertSessionHasErrors(['identifier' => __('auth.failed')]);

        $this->assertSame([], FakeOtpChannel::sent(), 'No MFA code is sent for a non-admin.');
        $this->assertSame('not_an_administrator', LoginLog::query()->where('event', 'failure')->value('reason'));
    }

    public function test_wrong_admin_password_sends_no_code(): void
    {
        $this->post('/admin/login', ['identifier' => 'admin@example.org', 'password' => 'wrong'])
            ->assertSessionHasErrors(['identifier' => __('auth.failed')]);

        $this->assertSame([], FakeOtpChannel::sent());
    }

    public function test_administrators_never_get_a_remember_me_cookie(): void
    {
        $this->passPasswordStep();

        $this->post('/admin/mfa', ['code' => FakeOtpChannel::lastCode(OtpPurpose::AdminMfa), 'remember' => '1'])
            ->assertCookieMissing(Auth::guard('admin')->getRecallerName());
    }

    public function test_session_ends_when_admin_role_is_removed_or_account_deactivated(): void
    {
        $this->actingAs($this->admin, 'admin')->get('/admin')->assertOk();

        $this->admin->forceFill(['role_id' => null])->save();
        $this->get('/admin')->assertRedirect(route('admin.login'));
        $this->assertGuest('admin');

        $officer = User::factory()->withRole(Role::ELECTION_OFFICER)->create();
        $this->actingAs($officer, 'admin')->get('/admin')->assertOk();
        $officer->forceFill(['account_status' => User::STATUS_INACTIVE])->save();
        $this->get('/admin')->assertRedirect(route('admin.login'));
    }

    public function test_admin_logout(): void
    {
        $this->passPasswordStep();
        $this->post('/admin/mfa', ['code' => FakeOtpChannel::lastCode(OtpPurpose::AdminMfa)]);

        $this->post('/admin/logout')->assertRedirect(route('admin.login'));

        $this->assertGuest('admin');
        $this->assertTrue(LoginLog::query()->where('guard', 'admin')->where('event', 'logout')->exists());
    }

    public function test_member_session_cannot_reach_the_admin_panel(): void
    {
        $this->actingAs(User::factory()->create(), 'web')->get('/admin')->assertRedirect(route('admin.login'));
    }
}
