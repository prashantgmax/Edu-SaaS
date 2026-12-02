<?php

namespace App\Services\Auth;

use App\Enums\OtpPurpose;
use App\Models\CommunicationConsent;
use App\Models\User;
use App\Services\Otp\OtpException;
use App\Services\Otp\OtpIssueResult;
use App\Services\Otp\OtpRecipient;
use App\Services\Otp\OtpService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Account creation (C-13): name, mobile, email, password → mobile OTP →
 * account created. The membership application (Draft) follows in Phase 6.
 *
 * Until the OTP is verified nothing is created: the pending details (with the
 * password already HASHED) live in the OTP challenge context, which is never
 * serialized and expires with the challenge.
 *
 * C-01: mobile_verified_at is set only when the OTP was delivered to the
 * mobile (WhatsApp). If it went by Email (fallback), the email is marked
 * verified instead and the mobile stays unverified.
 */
final class AccountRegistrationService
{
    public function __construct(
        private readonly OtpService $otp,
        private readonly LoginLogger $logger,
    ) {}

    /**
     * @param  array{name: string, mobile: string, email: string, password: string, whatsapp_opt_in?: bool}  $data  validated, normalized
     *
     * @throws OtpException
     */
    public function start(array $data, string $locale, ?string $ip): OtpIssueResult
    {
        $context = [
            'name' => $data['name'],
            'email' => $data['email'],
            'mobile' => $data['mobile'],
            'password_hash' => Hash::make($data['password']),
            'locale' => $locale,
            'whatsapp_consent' => (bool) ($data['whatsapp_opt_in'] ?? false),
        ];

        return $this->otp->issue(
            OtpPurpose::Registration,
            self::identifier($data['mobile']),
            new OtpRecipient($data['mobile'], $data['email'], $context['whatsapp_consent'], $locale),
            context: $context,
            ip: $ip,
        );
    }

    /**
     * @throws OtpException
     */
    public function resend(string $mobile, ?string $ip): OtpIssueResult
    {
        $challenge = $this->otp->activeChallenge(OtpPurpose::Registration, self::identifier($mobile));
        if ($challenge === null) {
            throw OtpException::invalid();
        }

        $context = (array) $challenge->context;
        unset($context['delivered_to_mobile']);

        return $this->otp->issue(
            OtpPurpose::Registration,
            self::identifier($mobile),
            new OtpRecipient($context['mobile'], $context['email'], (bool) $context['whatsapp_consent'], (string) $context['locale']),
            context: $context,
            ip: $ip,
        );
    }

    /**
     * Verify the OTP and create the account.
     *
     * @throws OtpException|RegistrationUnavailable
     */
    public function complete(string $mobile, string $code, Request $request): User
    {
        $challenge = $this->otp->verify(OtpPurpose::Registration, self::identifier($mobile), $code);
        $context = (array) $challenge->context;

        try {
            $user = DB::transaction(function () use ($context, $request): User {
                $taken = User::query()
                    ->where('email', $context['email'])
                    ->orWhere('mobile', $context['mobile'])
                    ->lockForUpdate()
                    ->exists();

                if ($taken) {
                    throw new RegistrationUnavailable;
                }

                $deliveredToMobile = (bool) ($context['delivered_to_mobile'] ?? false);

                $user = new User([
                    'name' => $context['name'],
                    'email' => $context['email'],
                    'mobile' => $context['mobile'],
                    'password' => $context['password_hash'],   // already hashed; the cast keeps it
                ]);
                $user->forceFill([
                    'locale' => $context['locale'],
                    'account_status' => User::STATUS_ACTIVE,
                    'mobile_verified_at' => $deliveredToMobile ? now() : null,
                    'email_verified_at' => $deliveredToMobile ? null : now(),
                    'terms_accepted_at' => now(),
                    'password_changed_at' => now(),
                    'remember_token' => Str::random(60),
                ])->save();

                if ($context['whatsapp_consent'] ?? false) {
                    (new CommunicationConsent)->forceFill([
                        'user_id' => $user->getKey(),
                        'channel' => 'whatsapp',
                        'status' => CommunicationConsent::OPTED_IN,
                        'source' => 'registration_form',
                        'ip_address' => $request->ip(),
                        'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
                    ])->save();
                }

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw new RegistrationUnavailable;
        }

        $this->logger->record('registration', LoginLogger::REGISTERED, $user, $request);

        return $user;
    }

    public static function identifier(string $mobile): string
    {
        return 'mobile:'.$mobile;
    }
}
