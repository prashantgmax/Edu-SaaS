<?php

namespace Tests\Feature\Auth;

use App\Enums\OtpPurpose;
use App\Mail\OtpMail;
use App\Models\OtpVerification;
use App\Models\User;
use App\Notifications\WhatsApp\Drivers\FakeWhatsAppDriver;
use App\Notifications\WhatsApp\WhatsAppManager;
use App\Services\Auth\StepUpVerificationService;
use App\Services\Otp\Channels\FakeOtpChannel;
use App\Services\Otp\OtpException;
use App\Services\Otp\OtpRecipient;
use App\Services\Otp\OtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use LogicException;
use Tests\Concerns\CapturesLogs;
use Tests\TestCase;

/**
 * Roadmap Phase 3 OTP rules: 6 digits, hashed, single use, expiry, max
 * attempts, resend cooldown, daily caps, purpose binding, channels, never
 * logged, fake channel only in local/testing.
 */
class OtpServiceTest extends TestCase
{
    use CapturesLogs, RefreshDatabase;

    private OtpService $otp;

    private OtpRecipient $recipient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->otp = app(OtpService::class);
        $this->recipient = new OtpRecipient('+919876543210', 'member@example.org', false, 'en');
    }

    private function issue(OtpPurpose $purpose = OtpPurpose::Registration, string $identifier = 'mobile:+919876543210', array $context = [], ?string $ip = '203.0.113.5'): string
    {
        $this->otp->issue($purpose, $identifier, $this->recipient, null, $context, $ip);

        return (string) FakeOtpChannel::lastCode($purpose);
    }

    private function assertOtpError(string $reason, callable $callback): void
    {
        try {
            $callback();
            $this->fail("Expected OtpException [{$reason}].");
        } catch (OtpException $e) {
            $this->assertSame($reason, $e->reason);
        }
    }

    public function test_sends_a_six_digit_code_and_verifies_it_once(): void
    {
        $code = $this->issue();

        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);

        $challenge = $this->otp->verify(OtpPurpose::Registration, 'mobile:+919876543210', $code);
        $this->assertNotNull($challenge->verified_at);
        $this->assertNotNull($challenge->consumed_at);

        // Single use.
        $this->assertOtpError(OtpException::INVALID, fn () => $this->otp->verify(OtpPurpose::Registration, 'mobile:+919876543210', $code));
    }

    public function test_only_a_keyed_hash_is_stored(): void
    {
        $code = $this->issue();
        $row = OtpVerification::query()->sole();

        $this->assertSame(64, strlen($row->code_hash));
        $this->assertNotSame($code, $row->code_hash);
        $this->assertNotSame(hash('sha256', $code), $row->code_hash, 'Must be keyed (HMAC), not a plain hash.');
        $this->assertStringNotContainsString('9876543210', $row->identifier_hash);
        $this->assertSame('+91******3210', $row->destination_masked);
        $this->assertArrayNotHasKey('code_hash', $row->toArray());
        $this->assertArrayNotHasKey('context', $row->toArray());
    }

    public function test_code_expires(): void
    {
        $code = $this->issue();

        $this->travel(config('otp.ttl_minutes') + 1)->minutes();

        $this->assertOtpError(OtpException::INVALID, fn () => $this->otp->verify(OtpPurpose::Registration, 'mobile:+919876543210', $code));
    }

    public function test_maximum_attempts_lock_the_challenge_and_are_committed(): void
    {
        $code = $this->issue();
        $wrong = $code === '000000' ? '111111' : '000000';

        $this->assertOtpError(OtpException::INVALID, fn () => $this->otp->verify(OtpPurpose::Registration, 'mobile:+919876543210', $wrong));
        $this->assertSame(1, OtpVerification::query()->sole()->attempts, 'Failed attempt must persist (not rolled back).');

        for ($i = 2; $i < (int) config('otp.max_attempts'); $i++) {
            $this->assertOtpError(OtpException::INVALID, fn () => $this->otp->verify(OtpPurpose::Registration, 'mobile:+919876543210', $wrong));
        }
        $this->assertOtpError(OtpException::TOO_MANY_ATTEMPTS, fn () => $this->otp->verify(OtpPurpose::Registration, 'mobile:+919876543210', $wrong));

        // Even the right code is refused now.
        $this->assertOtpError(OtpException::TOO_MANY_ATTEMPTS, fn () => $this->otp->verify(OtpPurpose::Registration, 'mobile:+919876543210', $code));
    }

    public function test_resend_cooldown(): void
    {
        $first = $this->issue();

        $this->assertOtpError(OtpException::COOLDOWN, fn () => $this->issue());

        $this->travel((int) config('otp.resend_cooldown_seconds') + 1)->seconds();
        $second = $this->issue();

        // Resend replaces the code on the same challenge.
        $this->assertSame(1, OtpVerification::query()->count());
        $this->assertSame(2, OtpVerification::query()->sole()->send_count);
        if ($first !== $second) {
            $this->assertOtpError(OtpException::INVALID, fn () => $this->otp->verify(OtpPurpose::Registration, 'mobile:+919876543210', $first));
        }
    }

    public function test_daily_cap_per_destination(): void
    {
        config(['otp.daily_limit_per_destination' => 3, 'otp.resend_cooldown_seconds' => 0]);

        $this->issue();
        $this->issue();
        $this->issue();

        $this->assertOtpError(OtpException::DAILY_LIMIT, fn () => $this->issue());
    }

    public function test_daily_cap_per_ip(): void
    {
        config(['otp.daily_limit_per_ip' => 2]);

        $this->issue(identifier: 'mobile:+919800000001');
        $this->issue(identifier: 'mobile:+919800000002');

        $this->assertOtpError(OtpException::DAILY_LIMIT, fn () => $this->issue(identifier: 'mobile:+919800000003'));
        // A different IP is not affected.
        $this->issue(identifier: 'mobile:+919800000004', ip: '198.51.100.7');
        $this->addToAssertionCount(1);
    }

    public function test_code_is_bound_to_its_purpose(): void
    {
        $code = $this->issue(OtpPurpose::PasswordReset, 'user:1');

        $this->assertOtpError(OtpException::INVALID, fn () => $this->otp->verify(OtpPurpose::AdminMfa, 'user:1', $code));
        $this->otp->verify(OtpPurpose::PasswordReset, 'user:1', $code);
        $this->addToAssertionCount(1);
    }

    public function test_step_up_code_is_bound_to_the_election(): void
    {
        $user = User::factory()->withMobile()->create();
        $stepUp = app(StepUpVerificationService::class);

        $stepUp->start($user, 'election', 7, '203.0.113.5');
        $code = (string) FakeOtpChannel::lastCode(OtpPurpose::VotingStepUp);

        $this->assertOtpError(OtpException::INVALID, fn () => $stepUp->verify($user, $code, 'election', 8));
        $this->assertNotNull($stepUp->verify($user, $code, 'election', 7)->consumed_at);
    }

    public function test_codes_never_reach_the_logs(): void
    {
        $this->captureLogs();

        $code = $this->issue();
        $this->otp->verify(OtpPurpose::Registration, 'mobile:+919876543210', $code);

        $this->assertLogsDoNotContain($code);
    }

    public function test_email_channel_sends_synchronously_with_the_code(): void
    {
        Mail::fake();
        config(['otp.channels' => ['email']]);

        $this->otp->issue(OtpPurpose::PasswordReset, 'user:5', $this->recipient, null, [], '203.0.113.5');

        Mail::assertSent(OtpMail::class, fn (OtpMail $mail) => $mail->hasTo('member@example.org') && preg_match('/^\d{6}$/', $mail->code) === 1);
        Mail::assertNothingQueued();
        $this->assertSame('email', OtpVerification::query()->sole()->channel);
        $this->assertFalse(OtpVerification::query()->sole()->context['delivered_to_mobile']);
    }

    public function test_whatsapp_is_used_only_with_consent_and_a_real_driver(): void
    {
        Mail::fake();
        config(['otp.channels' => ['whatsapp', 'email']]);
        /** @var FakeWhatsAppDriver $driver */
        $driver = app(WhatsAppManager::class)->driver('fake');

        // No consent → email.
        $this->otp->issue(OtpPurpose::PasswordReset, 'user:1', $this->recipient, null, [], '203.0.113.5');
        $this->assertSame('email', OtpVerification::query()->latest('id')->first()->channel);

        // Consent, but the driver does not deliver real messages (like the local log driver) → email.
        $consenting = new OtpRecipient('+919876543210', 'member@example.org', true, 'hi');
        $this->otp->issue(OtpPurpose::PasswordReset, 'user:2', $consenting, null, [], '203.0.113.5');
        $this->assertSame('email', OtpVerification::query()->latest('id')->first()->channel);

        // Consent + real driver → WhatsApp template with the code; proves the mobile.
        $driver->simulateRealDelivery();
        $this->otp->issue(OtpPurpose::PasswordReset, 'user:3', $consenting, null, [], '203.0.113.5');
        $latest = OtpVerification::query()->latest('id')->first();
        $this->assertSame('whatsapp', $latest->channel);
        $this->assertTrue($latest->context['delivered_to_mobile']);

        $message = $driver->sent()[0];
        $this->assertSame('+919876543210', $message->to);
        $this->assertSame(config('otp.whatsapp_template'), $message->template);
        $this->assertSame('hi', $message->language);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $message->parameters[0]);
    }

    public function test_delivery_failure_saves_nothing(): void
    {
        config(['otp.channels' => ['email']]);
        $noEmail = new OtpRecipient('+919876543210', null, false, 'en');

        $this->assertOtpError(OtpException::DELIVERY_FAILED, fn () => $this->otp->issue(OtpPurpose::Registration, 'mobile:+919876543210', $noEmail));
        $this->assertSame(0, OtpVerification::query()->count());
    }

    public function test_there_is_no_sms_channel_and_fake_is_refused_outside_local_and_testing(): void
    {
        config(['otp.channels' => ['sms']]);
        $this->assertThrows(fn () => $this->issue(), InvalidArgumentException::class);

        $this->app['env'] = 'production';
        try {
            $this->assertThrows(fn () => new FakeOtpChannel, LogicException::class);
        } finally {
            $this->app['env'] = 'testing';
        }
    }
}
