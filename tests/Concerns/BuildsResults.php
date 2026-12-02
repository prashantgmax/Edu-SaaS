<?php

namespace Tests\Concerns;

use App\Models\ApprovalRequest;
use App\Models\BallotOption;
use App\Models\ElectionResult;
use App\Models\User;
use App\Services\Approvals\ApprovalActions;
use App\Services\Approvals\ApprovalService;
use App\Services\Results\ApproveResultAction;
use App\Services\Results\PublishResultAction;
use App\Services\Results\ResolveTieAction;
use App\Services\Results\ResultService;

/**
 * An election whose votes are cast and whose voting has closed, and the
 * result steps through the real services. Use with BuildsElections,
 * BuildsVoting and CreatesAdmins.
 */
trait BuildsResults
{
    protected User $maker;

    protected User $checker;

    /**
     * Votes per option index, e.g. ['president' => [3, 1, 0], 'secretary' => [0, 2, 2]].
     *
     * @param  array{president?: list<int>, secretary?: list<int>}  $votes
     */
    protected function votedAndClosed(array $votes): void
    {
        $this->seedRbac();
        [$this->maker, $this->checker] = [$this->superAdmin(), $this->superAdmin()];
        $needed = max(1, array_sum($votes['president'] ?? []), array_sum($votes['secretary'] ?? []));
        $this->openVoting(voters: $needed);

        foreach (['president' => $this->president, 'secretary' => $this->secretary] as $key => $contest) {
            $voter = 0;
            foreach ($votes[$key] ?? [] as $option => $count) {
                for ($i = 0; $i < $count; $i++) {
                    $this->castVote($this->voters[$voter++], [$contest->id => $this->options[$contest->id][$option]]);
                }
            }
        }
        $this->closeVoting();
    }

    protected function countVotes(): void
    {
        app(ResultService::class)->count($this->election, $this->maker);
        $this->election->refresh();
    }

    protected function verifyResult(): bool
    {
        $same = app(ResultService::class)->verify($this->election, $this->checker);
        $this->election->refresh();

        return $same;
    }

    /**
     * Requested by the maker, approved by the checker.
     *
     * @param  array<string, mixed>  $proposed
     */
    protected function twoPeople(string $key, array $proposed = []): ApprovalRequest
    {
        $approvals = app(ApprovalService::class);
        $request = $approvals->submit($key, $this->election->fresh(), $proposed, 'Committee decision', $this->maker);
        $approvals->approve($request, $this->checker, 'Checked');
        $this->election->refresh();

        return $request->fresh();
    }

    /**
     * @param  list<int>  $optionIndexes
     */
    protected function decide(int $contestId, array $optionIndexes): void
    {
        $this->twoPeople(ResolveTieAction::KEY, ['contest' => $contestId, 'winners' => $this->candidatesOf($contestId, $optionIndexes)]);
    }

    /**
     * @param  list<int>  $optionIndexes
     * @return list<int>
     */
    protected function candidatesOf(int $contestId, array $optionIndexes): array
    {
        return array_map(fn (int $i): int => (int) BallotOption::query()->findOrFail($this->options[$contestId][$i])->candidate_id, $optionIndexes);
    }

    /**
     * What the second person is shown: label => new value.
     *
     * @return array<string, ?string>
     */
    protected function shownTo(ApprovalRequest $request): array
    {
        $handler = app(ApprovalActions::class)->get($request->action_key);

        return collect($handler->changes((array) ($request->payload['before'] ?? []), (array) ($request->payload['proposed'] ?? [])))->pluck('new', 'label')->all();
    }

    protected function approveAndPublish(): void
    {
        $this->twoPeople(ApproveResultAction::KEY);
        $this->travelTo($this->election->result_at);
        $this->twoPeople(PublishResultAction::KEY);
    }

    /**
     * @return array<int, array{0: int, 1: int, 2: bool, 3: ?string}> option index => [votes, rank, winner, tie]
     */
    protected function resultOf(int $contestId): array
    {
        $rows = ElectionResult::query()->where('election_position_id', $contestId)->get()->keyBy('ballot_option_id');
        $result = [];
        foreach ($this->options[$contestId] as $i => $option) {
            $row = $rows->get($option);
            $result[$i] = [$row->votes, $row->rank, $row->is_winner, $row->tie_status];
        }

        return $result;
    }
}
