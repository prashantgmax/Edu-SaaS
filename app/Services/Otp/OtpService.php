<?php

namespace App\Services\Otp;

use App\Enums\OtpPurpose;
use App\Models\OtpVerification;
use App\Services\Otp\Channels\OtpChannel;
use App\Support\Hmac;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Issues and verifies one-time passwords (roadmap Phase 3).
 *
 *  - 6-digit codes from random_int(); only an HMAC (keyed with APP_KEY) is stored.
 *  - Single use; expires after otp.ttl_minutes; at most otp.max_attempts tries.
 *  - Bound to a purpose and optional context (e.g. election_id for voting step-up).
 *  - Resend cooldown, daily cap per destination and per IP.
 *  - Never logged, never returned. No master code, no bypass.
 *
 * "identifier" is what the challenge is looked up by: a normalized mobile for
 * registration, "user:{id}" for account-bound purposes.
 */
final class OtpService
{
    public function __construct(private readonly OtpChannelManager $channels) {}

    /**
     * Send a code (or a fresh code for the active challenge, honouring the cooldown).
     *
     * @param  array<string, mixed>  $context  stored on the challenge (hidden from serialization)
     *
     * @throws OtpException
     */
    public function issue(
        OtpPurpose $purpose,
        string $identifier,
        OtpRecipient $recipient,
        ?int $userId = null,
        array $context = [],
        ?string $ip = null,
    ): OtpIssueResult {
        $identifierHash = self::identifierHash($identifier);
        $ipKey = $ip !== null ? 'otp-ip:'.sha1($ip) : null;

        if ($ipKey !== null && RateLimiter::tooManyAttempts($ipKey, (int) config('otp.daily_limit_per_ip'))) {
            throw OtpException::dailyLimit();
        }

        $sentToday = (int) OtpVerification::query()
            ->where('identifier_hash', $identifierHash)
            ->where('created_at', '>=', now()->subDay())
            ->sum('send_count');

        if ($sentToday >= (int) config('otp.daily_limit_per_destination')) {
            throw OtpException::dailyLimit();
        }

        $result = DB::transaction(function () use ($purpose, $identifierHash, $recipient, $userId, $context, $ip): OtpIssueResult {
            $challenge = $this->activeChallengeQuery($purpose, $identifierHash)->lockForUpdate()->first();

            if ($challenge !== null && $challenge->last_sent_at !== null) {
                $nextAllowed = $challenge->last_sent_at->copy()->addSeconds((int) config('otp.resend_cooldown_seconds'));
                if ($nextAllowed->isFuture()) {
                    throw OtpException::cooldown((int) ceil(now()->diffInSeconds($nextAllowed, true)));
                }
            }

            $code = $this->generateCode();
            $ttlMinutes = (int) config('otp.ttl_minutes');
            [$channel, $masked] = $this->deliver($recipient, $code, $purpose, $ttlMinutes);

            $challenge ??= (new OtpVerification)->forceFill(['send_count' => 0]);
            $challenge->forceFill([
                'user_id' => $userId,
                'purpose' => $purpose->value,
                'channel' => $channel->name(),
                'identifier_hash' => $identifierHash,
                'destination_masked' => $masked,
                'code_hash' => self::codeHash($identifierHash, $purpose, $code),
                'attempts' => 0,
                'max_attempts' => (int) config('otp.max_attempts'),
                'send_count' => $challenge->send_count + 1,
                'last_sent_at' => now(),
                'expires_at' => now()->addMinutes($ttlMinutes),
                'ip_address' => $ip,
                'context' => array_merge($context, ['delivered_to_mobile' => $channel->verifiesMobile()]),
            ])->save();

            return new OtpIssueResult(
                challenge: $challenge,
                channel: $channel->name(),
                destinationMasked: $masked,
                expiresInSeconds: $ttlMinutes * 60,
                resendAvailableInSeconds: (int) config('otp.resend_cooldown_seconds'),
            );
        });

        if ($ipKey !== null) {
            RateLimiter::hit($ipKey, 86400);
        }

        return $result;
    }

    /**
     * Verify and CONSUME a code. Wrong / expired / unknown codes all raise the
     * same "invalid" error; the attempt counter is committed before throwing.
     *
     * @param  array<string, scalar>  $expectedContext  values the challenge context must match
     *
     * @throws OtpException
     */
    public function verify(OtpPurpose $purpose, string $identifier, string $code, array $expectedContext = []): OtpVerification
    {
        $identifierHash = self::identifierHash($identifier);

        /** @var array{0: string, 1: ?OtpVerification} $outcome */
        $outcome = DB::transaction(function () use ($purpose, $identifierHash, $code, $expectedContext): array {
            $challenge = OtpVerification::query()
                ->where('identifier_hash', $identifierHash)
                ->where('purpose', $purpose->value)
                ->whereNull('consumed_at')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($challenge === null || $challenge->expires_at->isPast()) {
                return [OtpException::INVALID, null];
            }

            if ($challenge->attempts >= $challenge->max_attempts) {
                return [OtpException::TOO_MANY_ATTEMPTS, null];
            }

            $challenge->attempts++;

            $contextMatches = true;
            foreach ($expectedContext as $key => $value) {
                if ((string) ($challenge->context[$key] ?? '') !== (string) $value) {
                    $contextMatches = false;
                }
            }

            $codeMatches = preg_match('/^\d{'.(int) config('otp.length', 6).'}$/', $code) === 1
                && hash_equals((string) $challenge->code_hash, self::codeHash($identifierHash, $purpose, $code));

            if (! $contextMatches || ! $codeMatches) {
                $challenge->save();

                return [$challenge->attempts >= $challenge->max_attempts ? OtpException::TOO_MANY_ATTEMPTS : OtpException::INVALID, null];
            }

            $challenge->forceFill(['verified_at' => now(), 'consumed_at' => now()])->save();

            return ['ok', $challenge];
        });

        return match ($outcome[0]) {
            'ok' => $outcome[1],
            OtpException::TOO_MANY_ATTEMPTS => throw OtpException::tooManyAttempts(),
            default => throw OtpException::invalid(),
        };
    }

    /**
     * The open challenge for UI hints (masked destination, resend timer).
     */
    public function activeChallenge(OtpPurpose $purpose, string $identifier): ?OtpVerification
    {
        return $this->activeChallengeQuery($purpose, self::identifierHash($identifier))->first();
    }

    /**
     * Cancel any open challenge (e.g. the user abandoned the flow).
     */
    public function cancel(OtpPurpose $purpose, string $identifier): void
    {
        $this->activeChallengeQuery($purpose, self::identifierHash($identifier))->update(['consumed_at' => now()]);
    }

    public static function identifierHash(string $identifier): string
    {
        return Hmac::hash('otp-destination', $identifier);
    }

    private static function codeHash(string $identifierHash, OtpPurpose $purpose, string $code): string
    {
        return Hmac::hash('otp-code', $identifierHash.'|'.$purpose->value.'|'.$code);
    }

    private function generateCode(): string
    {
        $length = (int) config('otp.length', 6);

        return str_pad((string) random_int(0, (10 ** $length) - 1), $length, '0', STR_PAD_LEFT);
    }

    /**
     * Try each configured channel in order; first accepted delivery wins.
     *
     * @return array{0: OtpChannel, 1: string}
     *
     * @throws OtpException
     */
    private function deliver(OtpRecipient $recipient, string $code, OtpPurpose $purpose, int $ttlMinutes): array
    {
        foreach ($this->channels->channels() as $channel) {
            if ($channel->canDeliver($recipient) && $channel->send($recipient, $code, $purpose, $ttlMinutes)) {
                return [$channel, $channel->maskedDestination($recipient)];
            }
        }

        throw OtpException::deliveryFailed();
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<OtpVerification>
     */
    private function activeChallengeQuery(OtpPurpose $purpose, string $identifierHash)
    {
        return OtpVerification::query()
            ->where('identifier_hash', $identifierHash)
            ->where('purpose', $purpose->value)
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->latest('id');
    }
}
