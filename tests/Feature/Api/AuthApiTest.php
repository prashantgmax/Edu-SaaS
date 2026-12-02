<?php

namespace Tests\Feature\Api;

use App\Enums\OtpPurpose;
use App\Models\Role;
use App\Models\User;
use App\Services\Otp\Channels\FakeOtpChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * /api/v1/auth — same rules as the web flows, JSON envelope, tokens,
 * OTP codes never in responses.
 */
class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    private function registration(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ravi Kumar',
            'mobile' => '9812345678',
            'email' => 'ravi@example.org',
            'password' => 'Teacher2026pass',
            'password_confirmation' => 'Teacher2026pass',
            'accept_terms' => true,
            'whatsapp_opt_in' => false,
        ], $overrides);
    }

    public function test_register_then_verify_returns_a_token_and_never_the_code(): void
    {
        $response = $this->postJson('/api/v1/auth/register', $this->registration())
            ->assertStatus(202)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.mobile', '+91******5678')
            ->assertJsonPath('data.otp.destination', '+91******5678')
            ->assertJsonStructure(['data' => ['otp' => ['channel', 'destination', 'expires_in', 'resend_in']]]);

        $code = (string) FakeOtpChannel::lastCode(OtpPurpose::Registration);
        $this->assertStringNotContainsString($code, $response->getContent());

        $verified = $this->postJson('/api/v1/auth/verify-otp', [
            'mobile' => '+919812345678', 'code' => $code, 'device_name' => 'Pixel 8',
        ])->assertCreated()
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.email', 'ravi@example.org')
            ->assertJsonPath('data.user.mobile_verified', true);

        $this->assertStringNotContainsString('password', $verified->getContent());
        $user = User::query()->sole();
        $this->assertSame(1, $user->tokens()->count());
        $this->assertSame('Pixel 8', $user->tokens()->value('name'));
    }

    public function test_register_validation_errors_use_the_envelope(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registration(['accept_terms' => false, 'mobile' => '123']))
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['accept_terms', 'mobile']);
    }

    public function test_login_logout_and_token_revocation(): void
    {
        User::factory()->create(['email' => 'ravi@example.org', 'mobile' => '+919812345678', 'password' => 'Teacher2026pass']);

        $token = $this->postJson('/api/v1/auth/login', [
            'identifier' => '9812345678', 'password' => 'Teacher2026pass', 'device_name' => 'Pixel 8',
        ])->assertOk()->json('data.token');

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertUnauthorized();
    }

    public function test_login_failures_are_generic_and_admins_get_no_token(): void
    {
        User::factory()->withRole(Role::SUPER_ADMIN)->create(['email' => 'admin@example.org', 'password' => 'Admin-pass-2026']);

        foreach ([['admin@example.org', 'Admin-pass-2026'], ['ghost@example.org', 'whatever']] as [$identifier, $password]) {
            $this->postJson('/api/v1/auth/login', ['identifier' => $identifier, 'password' => $password, 'device_name' => 'x'])
                ->assertUnprocessable()
                ->assertJsonPath('errors.identifier.0', __('auth.failed'));
        }
    }

    public function test_forgot_and_reset_password(): void
    {
        $user = User::factory()->create(['email' => 'ravi@example.org', 'password' => 'Teacher2026pass']);
        $user->createToken('old-device');

        $this->postJson('/api/v1/auth/forgot-password', ['identifier' => 'ghost@example.org'])->assertStatus(202);
        $this->postJson('/api/v1/auth/forgot-password', ['identifier' => 'ravi@example.org'])
            ->assertStatus(202)->assertJsonPath('message', __('auth.passwords.sent_generic'));

        $this->postJson('/api/v1/auth/reset-password', [
            'identifier' => 'ravi@example.org',
            'code' => FakeOtpChannel::lastCode(OtpPurpose::PasswordReset),
            'password' => 'NewSecret2027pass',
            'password_confirmation' => 'NewSecret2027pass',
        ])->assertOk();

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_resend_registration_otp_respects_cooldown_with_retry_after(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registration())->assertStatus(202);

        $this->postJson('/api/v1/auth/send-otp', ['purpose' => 'registration', 'identifier' => '9812345678'])
            ->assertStatus(429)
            ->assertHeader('Retry-After');
    }

    public function test_messages_follow_accept_language(): void
    {
        $this->postJson('/api/v1/auth/login', ['identifier' => 'ghost@example.org', 'password' => 'x', 'device_name' => 'x'], ['Accept-Language' => 'hi'])
            ->assertJsonPath('errors.identifier.0', 'ये विवरण हमारे रिकॉर्ड से मेल नहीं खाते।');
    }

    public function test_auth_endpoints_are_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/auth/login', ['identifier' => "ghost{$i}@example.org", 'password' => 'x', 'device_name' => 'x']);
        }

        $this->postJson('/api/v1/auth/login', ['identifier' => 'ghost@example.org', 'password' => 'x', 'device_name' => 'x'])
            ->assertStatus(429)
            ->assertJsonPath('success', false);
    }
}
