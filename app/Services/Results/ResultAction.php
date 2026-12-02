<?php

namespace App\Services\Results;

use App\Models\Candidate;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\ElectionResult;
use Illuminate\Database\Eloquent\Model;

/**
 * What the result actions share: the subject is the election, and the state
 * a second person approves is the result itself — if anything in it changes,
 * the request can no longer be approved.
 */
abstract class ResultAction
{
    public function subjectClass(): string
    {
        return Election::class;
    }

    public function electionId(Model $subject): ?int
    {
        return $subject->getKey();
    }

    public function label(Model $subject): string
    {
        return $subject->code.' — '.$subject->localized('name');
    }

    /**
     * @return array<string, mixed>
     */
    public function state(Model $subject): array
    {
        /** @var Election $subject */
        return [
            'status' => $subject->status,
            'result_at' => $subject->result_at,
            'result_digest' => ResultService::resultDigest($subject),
            'verified' => ResultService::isVerified($subject),
            'results' => ElectionResult::query()->where('election_id', $subject->getKey())->orderBy('election_position_id')->orderBy('rank')->orderBy('ballot_option_id')->get()
                ->map(fn (ElectionResult $r): array => ['post' => $r->election_position_id, 'candidate' => $r->candidate_id, 'votes' => $r->votes, 'rank' => $r->rank, 'winner' => $r->is_winner, 'tie' => $r->tie_status])->all(),
        ];
    }

    /**
     * The result as the checker reads it: post by post, winners marked.
     *
     * @param  array<string, mixed>  $before
     * @return list<array{label: string, old: ?string, new: ?string}>
     */
    protected function resultLines(array $before, ?array $only = null): array
    {
        $rows = collect((array) ($before['results'] ?? []))->groupBy('post');
        $contests = ElectionPosition::query()->with('position')->whereIn('id', $rows->keys())->get()->keyBy('id');
        $candidates = Candidate::query()->with('nomination')->whereIn('id', collect((array) ($before['results'] ?? []))->pluck('candidate'))->get()->keyBy('id');

        $lines = [];
        foreach ($rows as $post => $results) {
            if ($only !== null && ! in_array((int) $post, $only, true)) {
                continue;
            }
            $lines[] = [
                'label' => (string) $contests->get($post)?->position?->localized('name'),
                'old' => null,
                'new' => collect($results)->map(fn (array $r): string => $r['rank'].'. '.($candidates->get($r['candidate'])?->nomination?->snapshot_member_name ?? '—').' — '
                    .trans_choice('election_results.votes_count', (int) $r['votes'], ['count' => $r['votes']])
                    .($r['winner'] ? ' — '.__('election_results.winner').($r['tie'] === ElectionResult::TIE_RESOLVED ? ' ('.__('election_results.by_decision').')' : '') : '').($r['tie'] === ElectionResult::TIE_PENDING ? ' — '.__('election_results.pending') : ''))->implode("\n"),
            ];
        }

        return $lines;
    }
}
