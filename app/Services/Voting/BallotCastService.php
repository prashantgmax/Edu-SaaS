<?php

namespace App\Services\Voting;

use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\Member;
use App\Models\User;
use App\Services\Elections\ElectionLifecycle;
use App\Services\Voting\Ballot\AnonymousBallotStore;
use App\Services\Voting\Ballot\BallotStoreFailed;
use App\Services\Voting\Voter\ParticipationLedger;
use App\Services\Voting\Voter\VoterEligibilityService;
use App\Services\Voting\Voter\VotingSessionService;
use Illuminate\Database\ConcurrencyErrorDetector;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;
use SensitiveParameterValue;
use Throwable;

/**
 * The one place where a voter and a choice meet — for the length of one
 * database transaction, in memory only (SRS §11.2).
 *
 *  - Synchronous, never queued; nothing here is logged, audited or announced.
 *  - Participation and ballot are written together or not at all.
 *  - The election row is held (shared), so voting cannot close, and the ballot
 *    box cannot be sealed, while a vote is being cast.
 *  - The voting window is checked at the beginning and again right before the
 *    commit.
 *  - Each contest is independent (C-11); one selection per contest (C-10).
 *  - The same submission sent twice is one vote: the second time nothing is
 *    stored and the same references are returned.
 *
 * Lock order: election (shared), eligibility entry, session, participations.
 */
final class BallotCastService
{
    private const ATTEMPTS = 3;

    public function __construct(
        private readonly VoterEligibilityService $eligibility,
        private readonly VotingSessionService $sessions,
        private readonly ParticipationLedger $ledger,
        private readonly AnonymousBallotStore $store,
    ) {}

    /**
     * @param  string  $submissionKey  random key of this submission (BallotConfirmation)
     *
     * @throws VotingDenied
     * @throws BallotStoreFailed
     */
    public function cast(Election $election, Member $member, User $user, #[SensitiveParameter] string $sessionToken, #[SensitiveParameter] BallotPaper $paper, #[SensitiveParameter] string $submissionKey): VoteReceipt
    {
        $token = new SensitiveParameterValue($sessionToken);
        $key = new SensitiveParameterValue($submissionKey);
        // A deadlock ends every open transaction. Trying again is safe only if this is the outermost one.
        $attempts = DB::transactionLevel() === 0 ? self::ATTEMPTS : 1;

        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(fn (): VoteReceipt => $this->record($election, $member, $user, $token->getValue(), $paper, $key->getValue()));
            } catch (Throwable $e) {
                // Nothing was stored. Two voters in each other's way are tried again.
                $retryable = $e instanceof BallotStoreFailed ? $e->retryable : (new ConcurrencyErrorDetector)->causedByConcurrencyError($e);
                if (! $retryable || $attempt >= $attempts) {
                    throw $e;
                }
            }
        }
    }

    private function record(Election $election, Member $member, User $user, #[SensitiveParameter] string $sessionToken, #[SensitiveParameter] BallotPaper $paper, #[SensitiveParameter] string $submissionKey): VoteReceipt
    {
        $locked = Election::query()->whereKey($election->getKey())->sharedLock()->firstOrFail();
        $this->assertOpen($locked);

        if ($member->user_id !== $user->getKey() || ! $user->isActive()) {
            throw new VotingDenied('voting.errors.not_eligible');
        }
        $entry = $this->eligibility->lockEntry($locked, $member) ?? throw new VotingDenied('voting.errors.not_eligible');
        $this->sessions->requireValid($sessionToken, $user, $member, $locked);

        // Everything is checked before anything is written.
        $contests = ElectionPosition::query()->where('election_id', $locked->getKey())->whereIn('id', $paper->contests())->orderBy('id')->get();
        if ($contests->count() !== count($paper->contests())) {
            throw new VotingDenied('voting.errors.invalid_choice');
        }
        foreach ($contests as $contest) {
            if ($contest->max_selections !== 1) {
                throw new VotingDenied('voting.errors.multi_selection');
            }
            if ($this->store->isSealed($contest->getKey())) {
                throw new VotingDenied('voting.errors.not_open');
            }
            if (! $this->store->offers($locked->getKey(), $contest->getKey(), $paper->optionFor($contest->getKey()))) {
                throw new VotingDenied('voting.errors.invalid_choice');
            }
        }

        $participations = [];
        $repeated = [];
        foreach ($contests as $contest) {
            $row = $this->ledger->lock($locked, $contest->getKey(), $member, $entry);
            if (! $row->has_voted) {
                $participations[$contest->getKey()] = $row;
            } elseif (($reference = $this->ledger->referenceOf($row, $submissionKey)) !== null) {
                $repeated[$contest->getKey()] = $reference;
            } else {
                throw new VotingDenied('voting.errors.already_voted');
            }
        }
        if ($repeated !== []) {
            // A submission is stored as a whole: either all of it is here already, or it is another one.
            return $participations === [] ? new VoteReceipt($repeated, true) : throw new VotingDenied('voting.errors.already_voted');
        }

        $references = [];
        foreach ($participations as $contestId => $participation) {
            $references[$contestId] = $this->ledger->markVoted($participation, $submissionKey);
            $this->store->put($locked->getKey(), $contestId, $paper->optionFor($contestId));
        }

        // Checked at commit: time passes while a vote is cast.
        $this->assertOpen($locked);

        return new VoteReceipt($references);
    }

    private function assertOpen(Election $locked): void
    {
        if (! ElectionLifecycle::votingOpen($locked)) {
            throw new VotingDenied('voting.errors.not_open');
        }
    }
}
