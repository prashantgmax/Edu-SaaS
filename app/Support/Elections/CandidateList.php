<?php

namespace App\Support\Elections;

use App\Enums\ElectionStatus;
use App\Enums\MembershipStatus;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\ElectionPosition;
use Illuminate\Support\Collection;

/**
 * Candidates of an election, post by post. Before the final list is published
 * they are in alphabetical order; afterwards in the order of the ballot.
 *
 * Public pages see published candidates only, and of those only the fields on
 * the allow-list (SRS §9.3, BD-09).
 */
final class CandidateList
{
    /** Everything that can be put on the public list. Never contact data, address or documents. */
    public const FIELDS = ['name', 'membership_id', 'photo', 'designation', 'institution', 'introduction', 'manifesto'];

    /**
     * @return Collection<int, array{contest: ElectionPosition, candidates: Collection<int, Candidate>, empty: bool, uncontested: bool}>
     */
    public static function contests(Election $election): Collection
    {
        $candidates = Candidate::query()->where('election_id', $election->getKey())->where('status', Candidate::STATUS_APPROVED)
            ->with(['nomination', 'member', 'ballotOption'])->get()->groupBy('election_position_id');

        return $election->positions()->with('position')->orderBy('id')->get()->toBase()->map(function (ElectionPosition $contest) use ($candidates, $election): array {
            $own = collect($candidates->get($contest->getKey())?->all() ?? []);
            $own = self::isPublished($election)
                ? $own->filter(fn (Candidate $c): bool => $c->published_at !== null && $c->ballotOption !== null)->sortBy(fn (Candidate $c): int => $c->ballotOption->display_order)->values()
                : self::alphabetical($own);

            return [
                'contest' => $contest,
                'candidates' => $own,
                'empty' => $own->isEmpty(),
                // BD-17: only shown; nobody is declared elected by this.
                'uncontested' => $own->isNotEmpty() && $own->count() <= $contest->seats,
            ];
        });
    }

    /**
     * By the name on the nomination; same names by membership number.
     *
     * @param  Collection<int, Candidate>  $candidates
     * @return Collection<int, Candidate>
     */
    public static function alphabetical(Collection $candidates): Collection
    {
        return $candidates->sort(fn (Candidate $a, Candidate $b): int => [self::sortName($a), (string) $a->nomination?->snapshot_membership_id, $a->getKey()]
            <=> [self::sortName($b), (string) $b->nomination?->snapshot_membership_id, $b->getKey()])->values();
    }

    public static function isPublished(Election $election): bool
    {
        return $election->status->reached(ElectionStatus::FinalCandidatesPublished);
    }

    /**
     * Candidates whose membership is no longer Approved (BD-56: shown, not
     * removed automatically).
     */
    public static function isFlagged(Candidate $candidate): bool
    {
        return $candidate->member?->status !== MembershipStatus::Approved;
    }

    /**
     * The name is always shown; the rest only if it is on the allow-list.
     *
     * @return list<string>
     */
    public static function publicFields(): array
    {
        $configured = array_map('strval', (array) config('elections.public_candidate_fields', []));

        return array_values(array_filter(self::FIELDS, fn (string $field): bool => $field === 'name' || in_array($field, $configured, true)));
    }

    /**
     * @return list<string> statuses with a published final list
     */
    public static function publishedStatuses(): array
    {
        return array_values(array_map(fn (ElectionStatus $s): string => $s->value,
            array_filter(ElectionStatus::cases(), fn (ElectionStatus $s): bool => $s->reached(ElectionStatus::FinalCandidatesPublished))));
    }

    private static function sortName(Candidate $candidate): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $candidate->nomination?->snapshot_member_name)));
    }
}
