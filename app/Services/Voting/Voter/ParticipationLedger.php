<?php

namespace App\Services\Voting\Voter;

use App\Models\Election;
use App\Models\Member;
use App\Models\VoterEligibility;
use App\Models\VoterParticipation;
use Illuminate\Support\Facades\DB;
use LogicException;
use SensitiveParameter;

/**
 * VOTER SIDE. Who has voted in which contest — once, and never what. Written
 * only inside the cast transaction.
 */
class ParticipationLedger
{
    /**
     * The member's row of this contest, created if it is the first time, and
     * locked. Inserting before locking keeps the lock to this one row: locking
     * a row that does not exist yet would make other voters wait.
     */
    public function lock(Election $election, int $contestId, Member $member, VoterEligibility $entry): VoterParticipation
    {
        $this->assertTransaction();
        $key = ['election_id' => $election->getKey(), 'election_position_id' => $contestId, 'member_id' => $member->getKey()];

        VoterParticipation::query()->toBase()->insertOrIgnore($key + ['voter_eligibility_id' => $entry->getKey(), 'has_voted' => false, 'created_at' => now()]);

        return VoterParticipation::query()->where($key)->lockForUpdate()->firstOrFail();
    }

    /**
     * @return string the confirmation reference, available only here
     */
    public function markVoted(VoterParticipation $locked, #[SensitiveParameter] string $submissionKey): string
    {
        $this->assertTransaction();
        $reference = ConfirmationReference::of($submissionKey, (int) $locked->member_id, (int) $locked->election_position_id);
        $locked->forceFill(['has_voted' => true, 'voted_at' => now(), 'confirmation_reference_hash' => ConfirmationReference::hash($reference)])->save();

        return $reference;
    }

    /**
     * The reference, if this row was recorded by exactly this submission.
     */
    public function referenceOf(VoterParticipation $row, #[SensitiveParameter] string $submissionKey): ?string
    {
        $reference = ConfirmationReference::of($submissionKey, (int) $row->member_id, (int) $row->election_position_id);

        return $row->has_voted && hash_equals((string) $row->confirmation_reference_hash, ConfirmationReference::hash($reference)) ? $reference : null;
    }

    /**
     * Contests this member has voted in.
     *
     * @return list<int>
     */
    public function votedContests(Election $election, Member $member): array
    {
        return VoterParticipation::query()->where('election_id', $election->getKey())->where('member_id', $member->getKey())
            ->where('has_voted', true)->pluck('election_position_id')->map(fn ($id): int => (int) $id)->values()->all();
    }

    /**
     * Turnout of one contest (SRS §14): a number, nobody's name.
     */
    public function count(int $contestId): int
    {
        return VoterParticipation::query()->where('election_position_id', $contestId)->where('has_voted', true)->count();
    }

    private function assertTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Participation is recorded only inside the cast transaction.');
        }
    }
}
