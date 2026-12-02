<?php

namespace Tests\Feature\Auth;

use App\Models\LoginLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * Member login (mobile or email + password, C-20), logout, remember me,
 * throttling / lockout, generic errors, login_logs.
 */
class LoginTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->member = User::factory()->create([
            'email' => 'member@example.org',
            'mobile' => '+919876543210',
            'password' => 'Teacher2026pass',
        ]);
    }

    public function test_login_with_mobile_number_in_any_common_format(): void
    {
        foreach (['9876543210', '+91 98765 43210', '09876543210'] as $identifier) {
            $this->post('/login', ['identifier' => $identifier, 'password' => 'Teacher2026pass'])
                ->assertRedirect(route('member.dashboard'));
            $this->assertAuthenticatedAs($this->member, 'web');
            $this->post('/logout');
        }
    }

    public function test_login_with_email_is_case_insensitive(): void
    {
        $this->post('/login', ['identifier' => 'MEMBER@example.org', 'password' => 'Teacher2026pass'])
            ->assertRedirect(route('member.dashboard'));

        $this->assertAuthenticatedAs($this->member, 'web');
        $this->assertNotNull($this->member->fresh()->last_login_at);
    }

    public function test_wrong_password_and_unknown_account_get_the_same_generic_error(): void
    {
        $wrong = $this->from('/login')->post('/login', ['identifier' => 'member@example.org', 'password' => 'nope'])
            ->assertRedirect('/login')->assertSessionHasErrors(['identifier' => __('auth.failed')]);
        $unknown = $this->from('/login')->post('/login', ['identifier' => 'ghost@example.org', 'password' => 'nope'])
            ->assertRedirect('/login')->assertSessionHasErrors(['identifier' => __('auth.failed')]);

        $this->assertGuest('web');
        $this->assertSame(2, LoginLog::query()->where('event', 'failure')->count());
        $this->assertSame('wrong_password', LoginLog::query()->where('user_id', $this->member->id)->value('reason'));
        $this->assertSame('unknown_identifier', LoginLog::query()->whereNull('user_id')->value('reason'));
    }

    public function test_inactive_account_cannot_log_in(): void
    {
        $this->member->forceFill(['account_status' => User::STATUS_INACTIVE])->save();

        $this->post('/login', ['identifier' => 'member@example.org', 'password' => 'Teacher2026pass'])
            ->assertSessionHasErrors(['identifier' => __('auth.failed')]);
        $this->assertGuest('web');
    }

    public function test_administrators_cannot_use_the_member_login(): void
    {
        $admin = User::factory()->withRole(Role::SUPER_ADMIN)->create(['email' => 'admin@example.org', 'password' => 'Admin-pass-2026']);

        $this->post('/login', ['identifier' => 'admin@example.org', 'password' => 'Admin-pass-2026'])
            ->assertSessionHasErrors(['identifier' => __('auth.failed')]);

        $this->assertGuest('web');
        $this->assertSame('administrator_at_member_login', LoginLog::query()->where('user_id', $admin->id)->value('reason'));
    }

    public function test_session_is_regenerated_on_login(): void
    {
        $this->get('/login');
        $before = session()->getId();

        $this->post('/login', ['identifier' => 'member@example.org', 'password' => 'Teacher2026pass']);

        $this->assertNotSame($before, session()->getId());
    }

    public function test_remember_me_sets_the_recaller_cookie_only_when_asked(): void
    {
        $recaller = Auth::guard('web')->getRecallerName();

        $this->post('/login', ['identifier' => 'member@example.org', 'password' => 'Teacher2026pass'])
            ->assertCookieMissing($recaller);
        $this->post('/logout');

        $this->post('/login', ['identifier' => 'member@example.org', 'password' => 'Teacher2026pass', 'remember' => '1'])
            ->assertCookie($recaller);
    }

    public function test_logout_ends_the_session_and_is_logged(): void
    {
        $this->post('/login', ['identifier' => 'member@example.org', 'password' => 'Teacher2026pass']);

        $this->post('/logout')->assertRedirect(route('home'));

        $this->assertGuest('web');
        $this->get('/member')->assertRedirect(route('login'));
        $this->assertTrue(LoginLog::query()->where('user_id', $this->member->id)->where('event', 'logout')->exists());
        $this->assertTrue(LoginLog::query()->where('user_id', $this->member->id)->where('event', 'success')->exists());
    }

    public function test_repeated_failures_from_one_ip_are_throttled(): void
    {
        for ($i = 0; $i < (int) config('eams.login.max_attempts_per_minute'); $i++) {
            $this->post('/login', ['identifier' => 'member@example.org', 'password' => 'wrong']);
        }

        $response = $this->post('/login', ['identifier' => 'member@example.org', 'password' => 'Teacher2026pass']);
        $response->assertSessionHasErrors('identifier');
        $this->assertStringContainsString('seconds', (string) session('errors')->first('identifier'));
        $this->assertGuest('web');
        $this->assertTrue(LoginLog::query()->where('event', 'lockout')->exists());
    }

    public function test_account_is_locked_after_failures_from_many_ips(): void
    {
        $threshold = (int) config('eams.login.lockout_threshold');

        for ($i = 1; $i <= $threshold; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "198.51.100.{$i}"])
                ->post('/login', ['identifier' => 'member@example.org', 'password' => 'wrong']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.99'])
            ->post('/login', ['identifier' => 'member@example.org', 'password' => 'Teacher2026pass'])
            ->assertSessionHasErrors('identifier');
        $this->assertGuest('web');

        $this->travel((int) config('eams.login.lockout_minutes') + 1)->minutes();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.99'])
            ->post('/login', ['identifier' => 'member@example.org', 'password' => 'Teacher2026pass'])
            ->assertRedirect(route('member.dashboard'));
    }

    public function test_guest_is_sent_to_login_and_back_to_the_intended_page(): void
    {
        $this->get('/member')->assertRedirect(route('login'));

        $this->post('/login', ['identifier' => 'member@example.org', 'password' => 'Teacher2026pass'])
            ->assertRedirect(route('member.dashboard'));
    }

    public function test_deactivated_member_is_signed_out_on_the_next_request(): void
    {
        $this->actingAs($this->member, 'web')->get('/member')->assertOk();

        $this->member->forceFill(['account_status' => User::STATUS_INACTIVE])->save();

        $this->get('/member')->assertRedirect(route('login'));
        $this->assertGuest('web');
    }
}
