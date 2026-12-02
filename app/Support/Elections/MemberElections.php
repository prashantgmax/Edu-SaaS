<?php

namespace App\Support\Elections;

use App\Enums\ElectionStatus;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\Member;
use App\Models\VoterEligibility;
use App\Models\VoterListVersion;
use App\Models\VoterParticipation;
use App\Services\Elections\ElectionLifecycle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Elections as a member sees them (SRS §6).
 *
 * VOTER SIDE ONLY: whether the member voted in a contest — never what was
 * chosen. Nothing here reads the ballot box.
 */
final class MemberElections
{
    /** Voting has begun (or is over): "voted / not voted" means something. */
    public const VOTING_STARTED = [
        ElectionStatus::VotingOpen, ElectionStatus::VotingClosed, ElectionStatus::Counting,
        ElectionStatus::ResultPendingApproval, ElectionStatus::ResultPublished, ElectionStatus::Archived,
    ];

    /**
     * Announced elections that are not over (interim: the SRS does not define
     * "available"; eligibility is shown from Phase 16).
     *
     * @return Builder<Election>
     */
    public static function available(): Builder
    {
        return Election::query()
            ->whereNotIn('status', [ElectionStatus::Draft, ElectionStatus::ResultPublished, ElectionStatus::Archived])
            ->orderByRaw('voting_starts_at is null')->orderBy('voting_starts_at')->orderBy('id');
    }

    /**
     * Elections whose result was published. The figures themselves are shown
     * from Phase 19.
     *
     * @return Builder<Election>
     */
    public static function withPublishedResult(): Builder
    {
        return ElectionResults::published();
    }

    /**
     * The contests this member may vote in (frozen voter list) or voted in.
     *
     * @return Collection<int, array{election: Election, position: ElectionPosition, voted: bool}>
     */
    public static function voting(Member $member): Collection
    {
        $eligibleElections = VoterEligibility::query()
            ->where('member_id', $member->getKey())
            ->where('is_eligible', true)
            ->whereHas('voterListVersion', fn (Builder $list) => $list->where('status', VoterListVersion::STATUS_FROZEN))
            ->with('voterListVersion:id,election_id')
            ->get()->pluck('voterListVersion.election_id')->unique();

        $voted = VoterParticipation::query()
            ->where('member_id', $member->getKey())
            ->where('has_voted', true)
            ->pluck('election_position_id');

        return ElectionPosition::query()
            ->where(fn (Builder $contests) => $contests->whereIn('election_id', $eligibleElections)->orWhereIn('id', $voted))
            ->whereHas('election', fn (Builder $election) => $election->whereIn('status', self::VOTING_STARTED))
            ->with(['election', 'position'])
            ->orderByDesc('election_id')->orderBy('sort_order')->orderBy('id')
            ->get()
            ->map(fn (ElectionPosition $contest): array => [
                'election' => $contest->election,
                'position' => $contest,
                'voted' => $voted->contains($contest->getKey()),
            ])->toBase();
    }

    /**
     * Elections with open voting in which this member has not voted everywhere.
     *
     * @return Collection<int, Election>
     */
    public static function toVote(Member $member): Collection
    {
        return self::voting($member)
            ->filter(fn (array $row): bool => ! $row['voted'] && ElectionLifecycle::votingOpen($row['election']))
            ->map(fn (array $row): Election => $row['election'])
            ->unique(fn (Election $election): int => $election->getKey())->values();
    }
}
