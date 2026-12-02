<?php

namespace App\Support\Elections;

use App\Enums\ElectionStatus;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\ElectionResult;
use App\Models\VoterListVersion;
use App\Services\Voting\Voter\ParticipationLedger;
use App\Support\Organization;
use App\Support\Pdf\PdfText;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Results and turnout as they are shown (SRS §12): post by post, candidates
 * in the order of their votes. Numbers only — nothing about single ballots
 * or about who voted.
 */
final class ElectionResults
{
    /**
     * Elections with a published result, newest first (Election History).
     *
     * @return Builder<Election>
     */
    public static function published(): Builder
    {
        return Election::query()
            ->whereIn('status', [ElectionStatus::ResultPublished, ElectionStatus::Archived])
            ->whereHas('results', fn (Builder $results) => $results->whereNotNull('published_at'))
            ->withMax('results', 'published_at')
            ->orderByDesc('results_max_published_at')->orderByDesc('id');
    }

    /**
     * When the result was really published — the Result Date (SRS §8.1) is
     * only the earliest moment for it.
     */
    public static function publishedAt(Election $election): ?CarbonImmutable
    {
        $value = $election->getAttributes()['results_max_published_at']
            ?? ElectionResult::query()->where('election_id', $election->getKey())->max('published_at');

        return $value === null ? null : CarbonImmutable::parse((string) $value, 'UTC');
    }

    /**
     * @return Collection<int, array{contest: ElectionPosition, results: Collection<int, ElectionResult>, voted: int, pending: bool}>
     */
    public static function contests(Election $election): Collection
    {
        $results = ElectionResult::query()->where('election_id', $election->getKey())->with(['candidate.nomination', 'ballotOption'])
            ->orderBy('rank')->orderBy('ballot_option_id')->get()->groupBy('election_position_id');
        $ledger = app(ParticipationLedger::class);

        return $election->positions()->with('position')->orderBy('sort_order')->orderBy('id')->get()->toBase()
            ->map(fn (ElectionPosition $contest): array => [
                'contest' => $contest,
                'results' => collect($results->get($contest->getKey())?->all() ?? []),
                'voted' => $ledger->count((int) $contest->getKey()),
                'pending' => (bool) $results->get($contest->getKey())?->contains('tie_status', ElectionResult::TIE_PENDING),
            ]);
    }

    /**
     * Members on the frozen voter list who may vote (the base of the turnout).
     */
    public static function eligible(Election $election): int
    {
        return (int) VoterListVersion::query()->where('election_id', $election->getKey())->where('status', VoterListVersion::STATUS_FROZEN)->value('eligible_count');
    }

    public static function turnout(int $voted, int $eligible): ?string
    {
        return $eligible > 0 ? number_format(100 * $voted / $eligible, 1).' %' : null;
    }

    /**
     * Every text of the result PDF can be printed (C-08: no Hindi in PDFs yet).
     */
    public static function pdfPossible(Election $election): bool
    {
        $texts = [Organization::name(), (string) $election->name_en];
        foreach (self::contests($election) as $row) {
            $texts[] = (string) $row['contest']->position?->name_en;
            foreach ($row['results'] as $result) {
                $texts[] = (string) $result->candidate?->nomination?->snapshot_member_name;
            }
        }

        return collect($texts)->every(fn (string $text): bool => PdfText::printable($text));
    }
}
