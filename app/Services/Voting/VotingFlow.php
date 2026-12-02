<?php

namespace App\Services\Voting;

use App\Models\Candidate;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\Member;
use App\Models\User;
use App\Models\VotingSession;
use App\Notifications\Voting\VoteRecorded;
use App\Services\Auth\StepUpVerificationService;
use App\Services\Elections\ElectionLifecycle;
use App\Services\Otp\OtpException;
use App\Services\Otp\OtpIssueResult;
use App\Services\Voting\Voter\ParticipationLedger;
use App\Services\Voting\Voter\VoterEligibilityService;
use App\Services\Voting\Voter\VotingSessionService;
use App\Support\Elections\CandidateList;
use Illuminate\Support\Collection;
use SensitiveParameter;
use Throwable;

/**
 * The steps of SRS §11.1 for the website and the API: code, eligibility,
 * ballot by post, confirmation, submission. Holds no state of its own: the
 * choices arrive with each request and leave with the answer. What finally
 * decides is always BallotCastService.
 */
final class VotingFlow
{
    public function __construct(
        private readonly VoterEligibilityService $eligibility,
        private readonly VotingSessionService $sessions,
        private readonly ParticipationLedger $ledger,
        private readonly StepUpVerificationService $stepUp,
        private readonly BallotCastService $casting,
    ) {}

    /**
     * Why this member cannot vote now; null if they can.
     */
    public function obstacle(User $user, Member $member, Election $election): ?string
    {
        if ($member->user_id !== $user->getKey() || ! $user->isActive() || $this->eligibility->entry($election, $member) === null) {
            return 'voting.errors.not_eligible';
        }
        if (! ElectionLifecycle::votingOpen($election)) {
            return 'voting.errors.not_open';
        }
        if ($this->openContests($member, $election)->isEmpty()) {
            return 'voting.errors.nothing_left';
        }

        return null;
    }

    /**
     * Send the step-up code (SRS §11.1 step 1). The sending limits are those of
     * the account: voters at one school share an internet address.
     *
     * @throws VotingDenied
     * @throws OtpException
     */
    public function sendCode(User $user, Member $member, Election $election): OtpIssueResult
    {
        $this->assertNoObstacle($user, $member, $election);

        return $this->stepUp->start($user, VotingSessionService::SCOPE, $election->getKey(), null);
    }

    /**
     * @return array{session: VotingSession, token: string}
     *
     * @throws VotingDenied
     * @throws OtpException
     */
    public function openSession(User $user, Member $member, Election $election, #[SensitiveParameter] string $code, ?string $ip, ?string $userAgent): array
    {
        $this->assertNoObstacle($user, $member, $election);

        return $this->sessions->open($user, $member, $election, $this->stepUp->verify($user, $code, VotingSessionService::SCOPE, $election->getKey()), $ip, $userAgent);
    }

    /**
     * The running session; using it keeps it from going idle.
     *
     * @throws VotingDenied
     */
    public function session(User $user, Member $member, Election $election, #[SensitiveParameter] string $token): VotingSession
    {
        $session = $this->sessions->requireValid($token, $user, $member, $election);
        $this->sessions->touch($session);

        return $session;
    }

    /**
     * The contests that are still open for this member, with their candidates
     * in the order of the ballot (SRS §11.1 step 3).
     *
     * @return Collection<int, array{contest: ElectionPosition, candidates: Collection<int, Candidate>}>
     *
     * @throws VotingDenied
     */
    public function ballot(User $user, Member $member, Election $election, #[SensitiveParameter] string $token): Collection
    {
        $this->assertNoObstacle($user, $member, $election);
        $this->session($user, $member, $election, $token);

        return $this->openContests($member, $election);
    }

    /**
     * Confirmation screen (SRS §11.1 step 4). Stores nothing.
     *
     * @param  array<int|string, mixed>  $choices
     * @return array{chosen: list<array{contest: ElectionPosition, candidate: Candidate}>, skipped: list<ElectionPosition>, confirmation: string}
     *
     * @throws VotingDenied
     */
    public function confirm(User $user, Member $member, Election $election, #[SensitiveParameter] string $token, #[SensitiveParameter] array $choices): array
    {
        $this->assertNoObstacle($user, $member, $election);
        $session = $this->session($user, $member, $election, $token);
        $paper = new BallotPaper($choices);
        $open = $this->openContests($member, $election)->keyBy(fn (array $row): int => (int) $row['contest']->getKey());
        $voted = $this->ledger->votedContests($election, $member);

        $chosen = [];
        foreach ($paper->contests() as $contestId) {
            if (in_array($contestId, $voted, true)) {
                throw new VotingDenied('voting.errors.already_voted');
            }
            $row = $open->get($contestId) ?? throw new VotingDenied('voting.errors.invalid_choice');
            $candidate = $row['candidates']->first(fn (Candidate $candidate): bool => (int) $candidate->ballotOption?->getKey() === $paper->optionFor($contestId));
            $chosen[$contestId] = ['contest' => $row['contest'], 'candidate' => $candidate ?? throw new VotingDenied('voting.errors.invalid_choice')];
        }

        return [
            // In the order of the ballot.
            'chosen' => $open->keys()->filter(fn (int $id): bool => isset($chosen[$id]))->map(fn (int $id): array => $chosen[$id])->values()->all(),
            'skipped' => $open->reject(fn (array $row, int $id): bool => isset($chosen[$id]))->pluck('contest')->values()->all(),
            'confirmation' => BallotConfirmation::issue($session, $paper),
        ];
    }

    /**
     * Final submission (SRS §11.1 step 5).
     *
     * @param  array<int|string, mixed>  $choices
     *
     * @throws VotingDenied
     */
    public function cast(User $user, Member $member, Election $election, #[SensitiveParameter] string $token, #[SensitiveParameter] array $choices, #[SensitiveParameter] string $confirmation): VoteReceipt
    {
        $session = $this->session($user, $member, $election, $token);
        $paper = new BallotPaper($choices);
        $receipt = $this->casting->cast($election, $member, $user, $token, $paper, BallotConfirmation::open($confirmation, $session, $paper));

        if (! $receipt->repeated) {
            $this->notify($user, $election);
        }

        return $receipt;
    }

    /**
     * SRS §13 "Voting Confirmation". The vote stands whatever happens here.
     */
    private function notify(User $user, Election $election): void
    {
        try {
            $user->notify(new VoteRecorded($election));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * @return Collection<int, array{contest: ElectionPosition, candidates: Collection<int, Candidate>}>
     */
    private function openContests(Member $member, Election $election): Collection
    {
        $voted = $this->ledger->votedContests($election, $member);

        return CandidateList::contests($election)
            ->filter(fn (array $row): bool => ! in_array((int) $row['contest']->getKey(), $voted, true) && $row['contest']->max_selections === 1 && $row['candidates']->isNotEmpty())
            ->map(fn (array $row): array => ['contest' => $row['contest'], 'candidates' => $row['candidates']])
            ->values();
    }

    /**
     * @throws VotingDenied
     */
    private function assertNoObstacle(User $user, Member $member, Election $election): void
    {
        $obstacle = $this->obstacle($user, $member, $election);
        if ($obstacle !== null) {
            throw new VotingDenied($obstacle);
        }
    }
}
