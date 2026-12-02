<?php

namespace Tests\Feature\Auth;

use App\Enums\OtpPurpose;
use App\Models\CommunicationConsent;
use App\Models\LoginLog;
use App\Models\OtpVerification;
use App\Models\User;
use App\Services\Otp\Channels\FakeOtpChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Account creation (C-13): details → mobile OTP → account created.
 */
class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function details(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Sunita Sharma',
            'mobile' => '98765 43210',
            'email' => 'Sunita@Example.org',
            'password' => 'Teacher2026pass',
            'password_confirmation' => 'Teacher2026pass',
            'accept_terms' => '1',
            'whatsapp_opt_in' => '1',
        ], $overrides);
    }

    public function test_registration_page_renders_in_both_languages(): void
    {
        $this->get('/register')->assertOk()->assertSee(__('auth.register.heading'));

        $this->withSession(['locale' => 'hi'])->get('/register')->assertOk()->assertSee('अपना खाता बनाएँ');
    }

    public function test_full_registration_creates_a_verified_account_and_signs_in(): void
    {
        $this->post('/register', $this->details())->assertRedirect(route('register.verify'));

        $this->assertSame(0, User::query()->count(), 'Nothing is created before the OTP is verified.');
        $this->get('/register/verify')->assertOk()->assertSee('+91******3210');

        $code = FakeOtpChannel::lastCode(OtpPurpose::Registration);
        $this->post('/register/verify', ['code' => $code])->assertRedirect(route('member.dashboard'));

        $user = User::query()->sole();
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertSame('+919876543210', $user->mobile);
        $this->assertSame('sunita@example.org', $user->email);
        $this->assertTrue(Hash::check('Teacher2026pass', $user->password));
        $this->assertNotNull($user->mobile_verified_at, 'OTP delivered to the mobile verifies it (C-01).');
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertNull($user->role_id);
        $this->assertSame(CommunicationConsent::OPTED_IN, CommunicationConsent::query()->where('user_id', $user->id)->value('status'));
        $this->assertTrue(LoginLog::query()->where('user_id', $user->id)->where('event', 'registered')->exists());

        $this->get('/member')->assertOk()->assertSee('Sunita Sharma');
    }

    public function test_pending_registration_never_stores_the_plain_password(): void
    {
        $this->post('/register', $this->details());

        $raw = (string) OtpVerification::query()->sole()->getRawOriginal('context');
        $this->assertStringNotContainsString('Teacher2026pass', $raw);
        $this->assertStringContainsString('password_hash', $raw);
    }

    public function test_email_fallback_verifies_email_not_mobile_and_no_consent_row_without_opt_in(): void
    {
        FakeOtpChannel::deliverAsEmail();

        $this->post('/register', $this->details(['whatsapp_opt_in' => null]));
        $this->post('/register/verify', ['code' => FakeOtpChannel::lastCode(OtpPurpose::Registration)]);

        $user = User::query()->sole();
        $this->assertNull($user->mobile_verified_at);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame(0, CommunicationConsent::query()->count());
    }

    public function test_duplicate_mobile_or_email_is_refused_with_a_generic_message(): void
    {
        User::factory()->create(['email' => 'sunita@example.org', 'mobile' => '+919876543210']);

        $this->from('/register')->post('/register', $this->details())
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['mobile' => __('auth.register.unavailable'), 'email' => __('auth.register.unavailable')]);

        $this->post('/register', $this->details(['email' => 'other@example.org']))->assertSessionHasErrors('mobile');
        $this->post('/register', $this->details(['mobile' => '9123456789']))->assertSessionHasErrors('email');
        $this->assertSame(0, OtpVerification::query()->count());
    }

    public function test_account_cannot_be_created_if_details_are_taken_while_pending(): void
    {
        $this->post('/register', $this->details());
        User::factory()->create(['email' => 'sunita@example.org']);

        $this->post('/register/verify', ['code' => FakeOtpChannel::lastCode(OtpPurpose::Registration)])
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors('mobile');

        $this->assertGuest('web');
        $this->assertSame(1, User::query()->count());
    }

    public function test_validation_rules(): void
    {
        $this->post('/register', $this->details(['accept_terms' => null]))->assertSessionHasErrors('accept_terms');
        $this->post('/register', $this->details(['mobile' => '12345']))->assertSessionHasErrors('mobile');
        $this->post('/register', $this->details(['email' => 'not-an-email']))->assertSessionHasErrors('email');
        $this->post('/register', $this->details(['password' => 'short1', 'password_confirmation' => 'short1']))->assertSessionHasErrors('password');
        $this->post('/register', $this->details(['password' => 'onlyletterspassword', 'password_confirmation' => 'onlyletterspassword']))->assertSessionHasErrors('password');
        $this->post('/register', $this->details(['password_confirmation' => 'Different2026pass']))->assertSessionHasErrors('password');
        $this->post('/register', $this->details(['name' => '']))->assertSessionHasErrors('name');

        $this->assertSame(0, OtpVerification::query()->count());
    }

    public function test_wrong_code_does_not_create_the_account(): void
    {
        $this->post('/register', $this->details());
        $code = FakeOtpChannel::lastCode(OtpPurpose::Registration);
        $wrong = $code === '000000' ? '111111' : '000000';

        $this->from('/register/verify')->post('/register/verify', ['code' => $wrong])
            ->assertRedirect('/register/verify')
            ->assertSessionHasErrors(['code' => __('otp.errors.invalid')]);

        $this->assertSame(0, User::query()->count());
        $this->assertGuest('web');
    }

    public function test_verify_page_without_a_pending_registration_restarts(): void
    {
        $this->get('/register/verify')->assertRedirect(route('register'));
    }

    public function test_resend_respects_the_cooldown(): void
    {
        $this->post('/register', $this->details());

        $this->from('/register/verify')->post('/register/resend')->assertSessionHasErrors('code');

        $this->travel((int) config('otp.resend_cooldown_seconds') + 1)->seconds();
        $this->from('/register/verify')->post('/register/resend')->assertSessionHasNoErrors();
        $this->assertCount(2, FakeOtpChannel::sent());
    }

    public function test_signed_in_member_is_redirected_away_from_registration(): void
    {
        $this->actingAs(User::factory()->create(), 'web')->get('/register')->assertRedirect(route('member.dashboard'));
    }
}
