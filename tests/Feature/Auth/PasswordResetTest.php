<?php

namespace Tests\Feature\Auth;

use App\Enums\OtpPurpose;
use App\Models\LoginLog;
use App\Models\OtpVerification;
use App\Models\User;
use App\Services\Otp\Channels\FakeOtpChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Forgot / reset password with an OTP; generic responses; every other
 * session, remember-me cookie and API token ends.
 */
class PasswordResetTest extends TestCase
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

    public function test_response_is_identical_for_known_and_unknown_accounts(): void
    {
        $known = $this->post('/forgot-password', ['identifier' => 'member@example.org']);
        $unknown = $this->post('/forgot-password', ['identifier' => 'ghost@example.org']);

        $known->assertRedirect(route('password.reset'))->assertSessionHas('status', __('auth.passwords.sent_generic'));
        $unknown->assertRedirect(route('password.reset'))->assertSessionHas('status', __('auth.passwords.sent_generic'));

        $this->assertSame(1, OtpVerification::query()->count(), 'Only the real account gets a code.');
        $this->assertCount(1, FakeOtpChannel::sent());
    }

    public function test_cooldown_is_not_revealed(): void
    {
        $this->post('/forgot-password', ['identifier' => 'member@example.org']);

        $this->post('/forgot-password', ['identifier' => 'member@example.org'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', __('auth.passwords.sent_generic'));
    }

    public function test_reset_with_the_code_changes_the_password_and_ends_other_sessions(): void
    {
        $oldRememberToken = $this->member->remember_token;
        $this->member->createToken('android');

        $this->post('/forgot-password', ['identifier' => '9876543210']);
        $code = FakeOtpChannel::lastCode(OtpPurpose::PasswordReset);

        $this->post('/reset-password', [
            'code' => $code,
            'password' => 'NewSecret2027pass',
            'password_confirmation' => 'NewSecret2027pass',
        ])->assertRedirect(route('login'))->assertSessionHas('status', __('auth.passwords.reset_done'));

        $fresh = $this->member->fresh();
        $this->assertTrue(Hash::check('NewSecret2027pass', $fresh->password));
        $this->assertNotNull($fresh->password_changed_at);
        $this->assertNotSame($oldRememberToken, $fresh->remember_token);
        $this->assertSame(0, $fresh->tokens()->count(), 'API tokens are revoked.');
        $this->assertTrue(LoginLog::query()->where('user_id', $fresh->id)->where('event', 'password_reset')->exists());

        $this->post('/login', ['identifier' => 'member@example.org', 'password' => 'Teacher2026pass'])->assertSessionHasErrors('identifier');
        $this->post('/login', ['identifier' => 'member@example.org', 'password' => 'NewSecret2027pass'])->assertRedirect(route('member.dashboard'));
    }

    public function test_an_existing_session_is_ended_after_the_password_changes(): void
    {
        $this->actingAs($this->member, 'web')->get('/member')->assertOk();

        $this->member->forceFill(['password' => 'Changed2027pass'])->save();

        $this->get('/member')->assertRedirect(route('login'));
        $this->assertGuest('web');
    }

    public function test_wrong_code_or_unknown_account_cannot_reset(): void
    {
        $this->post('/forgot-password', ['identifier' => 'member@example.org']);
        $code = FakeOtpChannel::lastCode(OtpPurpose::PasswordReset);
        $wrong = $code === '000000' ? '111111' : '000000';

        $this->post('/reset-password', ['code' => $wrong, 'password' => 'NewSecret2027pass', 'password_confirmation' => 'NewSecret2027pass'])
            ->assertSessionHasErrors(['code' => __('otp.errors.invalid')]);

        $this->withSession(['password_reset.identifier' => 'ghost@example.org'])
            ->post('/reset-password', ['code' => $code, 'password' => 'NewSecret2027pass', 'password_confirmation' => 'NewSecret2027pass'])
            ->assertSessionHasErrors(['code' => __('otp.errors.invalid')]);

        $this->assertTrue(Hash::check('Teacher2026pass', $this->member->fresh()->password));
    }

    public function test_new_password_must_follow_the_policy(): void
    {
        $this->post('/forgot-password', ['identifier' => 'member@example.org']);

        $this->post('/reset-password', [
            'code' => FakeOtpChannel::lastCode(OtpPurpose::PasswordReset),
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertSessionHasErrors('password');
    }

    public function test_reset_page_requires_a_started_request(): void
    {
        $this->get('/reset-password')->assertRedirect(route('password.request'));
    }
}
