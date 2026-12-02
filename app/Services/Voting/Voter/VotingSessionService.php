<?php

namespace App\Services\Voting\Voter;

use App\Enums\OtpPurpose;
use App\Models\Election;
use App\Models\Member;
use App\Models\OtpVerification;
use App\Models\User;
use App\Models\VotingSession;
use App\Services\Elections\ElectionLifecycle;
use App\Services\Voting\VotingDenied;
use App\Support\Hmac;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * VOTER SIDE. Short voting session after a step-up code (SRS §11.1 step 1).
 * Only the hash of its token is stored; a new session ends the earlier ones.
 * The session is checked when a vote is cast and goes no further: the other
 * side never receives it.
 */
final class VotingSessionService
{
    /** Scope of the step-up code (StepUpVerificationService); its id is the election's. */
    public const SCOPE = 'election';

    private const TOKEN_DOMAIN = 'voting-session';

    /** Marks a step-up code that has already opened a session. */
    private const USED = 'voting_session_opened';

    public function __construct(private readonly VoterEligibilityService $eligibility) {}

    /**
     * @param  OtpVerification  $stepUp  the verified step-up challenge of this user for this election
     * @return array{session: VotingSession, token: string} the token is never available again
     *
     * @throws VotingDenied
     */
    public function open(User $user, Member $member, Election $election, OtpVerification $stepUp, ?string $ip = null, ?string $userAgent = null): array
    {
        return DB::transaction(function () use ($user, $member, $election, $stepUp, $ip, $userAgent): array {
            $locked = Election::query()->whereKey($election->getKey())->sharedLock()->firstOrFail();
            if (! ElectionLifecycle::votingOpen($locked)) {
                throw new VotingDenied('voting.errors.not_open');
            }
            if ($member->user_id !== $user->getKey() || ! $user->isActive() || $this->eligibility->lockEntry($locked, $member) === null) {
                throw new VotingDenied('voting.errors.not_eligible');
            }

            $challenge = OtpVerification::query()->whereKey($stepUp->getKey())->lockForUpdate()->firstOrFail();
            if (! $this->isFreshStepUp($challenge, $user, $locked)) {
                throw new VotingDenied('voting.errors.step_up');
            }
            $challenge->forceFill(['context' => [self::USED => true] + (array) $challenge->context])->save();

            // By primary key: no gap is locked, so voters do not wait for each other.
            $earlier = VotingSession::query()->where('election_id', $locked->getKey())->where('member_id', $member->getKey())->whereNull('ended_at')->pluck('id');
            VotingSession::query()->whereKey($earlier)->update(['ended_at' => now()]);

            $token = bin2hex(random_bytes(32));
            $session = (new VotingSession)->forceFill([
                'election_id' => $locked->getKey(),
                'member_id' => $member->getKey(),
                'user_id' => $user->getKey(),
                'session_token_hash' => Hmac::hash(self::TOKEN_DOMAIN, $token),
                'step_up_verified_at' => $challenge->verified_at,
                'expires_at' => now()->addMinutes(max(1, (int) config('voting.session_minutes', 15)))->min($locked->voting_ends_at),
                'ip_address' => $ip,
                'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 500),
            ]);
            $session->save();

            return ['session' => $session, 'token' => $token];
        });
    }

    /**
     * The running session of exactly this member, user and election; locked
     * until the transaction ends.
     *
     * @throws VotingDenied
     */
    public function requireValid(#[SensitiveParameter] string $token, User $user, Member $member, Election $election): VotingSession
    {
        $session = VotingSession::query()->where('session_token_hash', Hmac::hash(self::TOKEN_DOMAIN, $token))->lockForUpdate()->first();

        if ($session === null
            || (int) $session->election_id !== $election->getKey()
            || (int) $session->member_id !== $member->getKey()
            || (int) $session->user_id !== $user->getKey()
            || $session->step_up_verified_at === null
            || $session->ended_at !== null
            || $this->secondsLeft($session) <= 0) {
            throw new VotingDenied('voting.errors.session');
        }

        return $session;
    }

    /**
     * Used just now: not idle.
     */
    public function touch(VotingSession $session): void
    {
        $session->forceFill(['updated_at' => now()])->save();
    }

    /**
     * Until the session ends, or until it goes idle if it is not used.
     */
    public function secondsLeft(VotingSession $session): int
    {
        $idle = $session->updated_at->addMinutes(max(1, (int) config('voting.idle_minutes', 5)));

        return max(0, (int) floor(now()->diffInSeconds($session->expires_at->min($idle), false)));
    }

    /**
     * Every running session of an account (sign-out).
     */
    public function endAllOf(User $user): void
    {
        $running = VotingSession::query()->where('user_id', $user->getKey())->whereNull('ended_at')->pluck('id');
        VotingSession::query()->whereKey($running)->update(['ended_at' => now()]);
    }

    public function end(VotingSession $session): void
    {
        VotingSession::query()->whereKey($session->getKey())->whereNull('ended_at')->update(['ended_at' => now()]);
    }

    private function isFreshStepUp(OtpVerification $challenge, User $user, Election $election): bool
    {
        return $challenge->purpose === OtpPurpose::VotingStepUp->value
            && (int) $challenge->user_id === $user->getKey()
            && ($challenge->context['scope'] ?? null) === self::SCOPE
            && (string) ($challenge->context['scope_id'] ?? '') === (string) $election->getKey()
            && ! isset($challenge->context[self::USED])
            && $challenge->verified_at !== null
            && $challenge->consumed_at !== null
            && $challenge->verified_at->greaterThan(now()->subMinutes(max(1, (int) config('voting.step_up_max_age_minutes', 5))));
    }
}
