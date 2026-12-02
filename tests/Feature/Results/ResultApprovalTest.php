<?php

namespace Tests\Feature\Results;

use App\Enums\ElectionStatus;
use App\Models\AdminActivityLog;
use App\Models\ApprovalRequest;
use App\Models\ElectionResult;
use App\Models\ElectionResultLog;
use App\Models\ElectionRule;
use App\Services\Admin\AdminActionDenied;
use App\Services\Admin\AssignmentService;
use App\Services\Approvals\ApprovalService;
use App\Services\Elections\ElectionLifecycle;
use App\Services\Elections\InvalidElectionTransition;
use App\Services\Results\ApproveResultAction;
use App\Services\Results\PublishResultAction;
use App\Services\Results\ResolveTieAction;
use App\Services\Results\ResultService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\Concerns\BuildsElections;
use Tests\Concerns\BuildsResults;
use Tests\Concerns\BuildsVoting;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Roadmap Phase 19: ties are decided by authorized people, the result is
 * approved and published by two people, on or after the Result Date, and
 * cannot change afterwards.
 */
class ResultApprovalTest extends TestCase
{
    use BuildsElections, BuildsResults, BuildsVoting, CreatesAdmins, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 06:00:00');
    }

    private function submit(string $key, array $proposed = []): ?ApprovalRequest
    {
        return app(ApprovalService::class)->submit($key, $this->election->fresh(), $proposed, 'Committee decision', $this->maker);
    }

    private function assertDenied(string $key, callable $step): void
    {
        try {
            $step();
            $this->fail("Expected {$key}.");
        } catch (AdminActionDenied $denied) {
            $this->assertSame($key, $denied->messageKey);
            $this->assertNotSame($key, $denied->userMessage());
        }
    }

    // ---- Ties ---------------------------------------------------------------------

    public function test_a_tie_waits_for_an_authorized_decision(): void
    {
        $this->votedAndClosed(['president' => [2, 2, 1], 'secretary' => [3, 0, 0]]);
        $this->countVotes();
        $p = ElectionResult::TIE_PENDING;

        $this->assertSame([[2, 1, false, $p], [2, 1, false, $p], [1, 3, false, null]], $this->resultOf($this->president->id));
        $this->assertSame([[3, 1, true, null], [0, 2, false, null], [0, 2, false, null]], $this->resultOf($this->secretary->id), 'The other post is not held up.');
        $this->assertSame([$this->president->id], ResultService::pendingContests($this->election));

        // Nothing goes on without the decision.
        $this->assertTrue($this->verifyResult());
        $this->assertSame(ElectionStatus::Counting, $this->election->status);
        $this->assertDenied('election_results.blockers.not_verified', fn () => $this->submit(ApproveResultAction::KEY));
        $this->assertDenied('election_results.blockers.not_verified', fn () => $this->submit(PublishResultAction::KEY));
    }

    public function test_the_decision_needs_two_people_and_follows_the_adopted_rule_in_words(): void
    {
        $this->votedAndClosed(['president' => [2, 2, 1], 'secretary' => [1, 0, 0]]);
        (new ElectionRule)->forceFill(['election_id' => $this->election->id, 'rule_key' => 'tie_breaking', 'value' => 'Drawing of lots by the Returning Officer'])->save();
        $this->countVotes();
        $winner = $this->candidatesOf($this->president->id, [1]);

        $request = $this->submit(ResolveTieAction::KEY, ['contest' => $this->president->id, 'winners' => $winner]);
        $this->assertSame(ApprovalRequest::STATUS_PENDING, $request->status);
        $this->assertSame(0, ElectionResult::query()->where('is_winner', true)->where('election_position_id', $this->president->id)->count(), 'Requested is not decided.');
        $shown = $this->shownTo($request);
        $this->assertSame('Drawing of lots by the Returning Officer', $shown[__('election_results.tie.rule')]);
        $this->assertSame($this->nominee($this->president, 1), $shown[__('election_results.tie.elected')]);
        $this->assertStringContainsString($this->nominee($this->president, 0), $shown['President post']);

        // Not the same person.
        $this->assertThrows(fn () => app(ApprovalService::class)->approve($request, $this->maker, 'x'), AdminActionDenied::class);
        app(ApprovalService::class)->approve($request, $this->checker, 'Checked');

        $r = ElectionResult::TIE_RESOLVED;
        $this->assertSame([[2, 1, false, $r], [2, 1, true, $r], [1, 3, false, null]], $this->resultOf($this->president->id));
        $log = ElectionResultLog::query()->where('action', ResultService::TIE_RESOLUTION)->sole();
        $this->assertSame([$this->president->id, $this->checker->id, $winner, 'Drawing of lots by the Returning Officer', 'Committee decision'],
            [$log->election_position_id, $log->actor_user_id, $log->details['winners'], $log->details['rule'], $log->details['reason']]);
        $this->assertSame(1, AdminActivityLog::query()->where('action', 'results.tie_resolved')->count());

        // The numbers are untouched, the count still verifies, and the result goes on.
        $this->assertTrue($this->verifyResult());
        $this->assertSame(ElectionStatus::ResultPendingApproval, $this->election->status);

        // Whoever approves the result is told which winner comes from a decision.
        $lines = explode("\n", (string) $this->shownTo($this->submit(ApproveResultAction::KEY))['President post']);
        $this->assertSame('1. '.$this->nominee($this->president, 0).' — 2 votes', $lines[0]);
        $this->assertSame('1. '.$this->nominee($this->president, 1).' — 2 votes — '.__('election_results.winner').' ('.__('election_results.by_decision').')', $lines[1]);
    }

    public function test_without_an_adopted_rule_the_decision_says_so(): void
    {
        $this->votedAndClosed(['president' => [1, 1, 0]]);
        $this->countVotes();
        $request = $this->submit(ResolveTieAction::KEY, ['contest' => $this->president->id, 'winners' => $this->candidatesOf($this->president->id, [0])]);
        $this->assertSame(__('election_results.tie.no_rule'), $this->shownTo($request)[__('election_results.tie.rule')]);
    }

    public function test_only_the_candidates_concerned_and_only_as_many_as_seats(): void
    {
        $this->votedAndClosed(['president' => [2, 2, 1], 'secretary' => [1, 0, 0]]);
        $this->countVotes();
        $c = fn (array $i): array => $this->candidatesOf($this->president->id, $i);

        foreach ([[], $c([0, 1]), $c([2]), [999999], $this->candidatesOf($this->secretary->id, [0]), ['x'], [$c([0])[0], $c([0])[0], $c([1])[0]]] as $winners) {
            $this->assertDenied('election_results.errors.tie_choice', fn () => $this->submit(ResolveTieAction::KEY, ['contest' => $this->president->id, 'winners' => $winners]));
        }
        foreach ([$this->secretary->id, 999999, 0] as $contest) {
            $this->assertDenied('election_results.errors.no_tie', fn () => $this->submit(ResolveTieAction::KEY, ['contest' => $contest, 'winners' => $c([0])]));
        }
        $this->assertSame(0, ApprovalRequest::query()->count());
    }

    public function test_a_decision_is_made_once_and_only_during_counting(): void
    {
        $this->votedAndClosed(['president' => [1, 1, 0]]);
        $this->assertDenied('election_results.blockers.not_counting', fn () => $this->submit(ResolveTieAction::KEY, ['contest' => $this->president->id, 'winners' => $this->candidatesOf($this->president->id, [0])]));
        $this->countVotes();
        $this->decide($this->president->id, [0]);
        $this->assertDenied('election_results.errors.no_tie', fn () => $this->submit(ResolveTieAction::KEY, ['contest' => $this->president->id, 'winners' => $this->candidatesOf($this->president->id, [1])]));
        $this->assertSame([true, false], [$this->resultOf($this->president->id)[0][2], $this->resultOf($this->president->id)[1][2]]);
    }

    public function test_a_post_without_votes_is_decided_the_same_way(): void
    {
        $this->votedAndClosed(['president' => [1, 0, 0]]);
        $this->countVotes();
        $this->assertSame([$this->secretary->id], ResultService::pendingContests($this->election));
        $this->decide($this->secretary->id, [2]);
        $this->assertSame([false, false, true], array_column($this->resultOf($this->secretary->id), 2));
        $this->assertTrue($this->verifyResult());
        $this->assertSame(ElectionStatus::ResultPendingApproval, $this->election->status);
    }

    // ---- Approval and publication ----------------------------------------------------

    public function test_approval_then_publication_each_by_two_people(): void
    {
        $this->votedAndClosed(['president' => [3, 1, 0], 'secretary' => [0, 2, 1]]);
        $this->countVotes();
        $this->assertDenied('election_results.blockers.not_verified', fn () => $this->submit(ApproveResultAction::KEY));
        $this->verifyResult();
        $digest = ResultService::resultDigest($this->election);

        // Not published without approval.
        $this->travelTo($this->election->result_at);
        $this->assertDenied('election_results.blockers.not_approved', fn () => $this->submit(PublishResultAction::KEY));
        $this->travelTo('2026-12-15 06:00:00');
        $this->travelTo($this->election->voting_ends_at->addHour());

        $request = $this->submit(ApproveResultAction::KEY);
        $this->assertFalse(ApproveResultAction::isApproved($this->election), 'Requested is not approved.');
        $shown = $this->shownTo($request);
        $this->assertStringContainsString('1. '.$this->nominee($this->president, 0).' — 3 votes — '.__('election_results.winner'), $shown['President post']);
        $this->assertSame($digest, $shown[__('election_results.digest')]);
        app(ApprovalService::class)->approve($request, $this->checker, 'Checked');
        $this->assertTrue(ApproveResultAction::isApproved($this->election));
        $this->assertSame(ElectionStatus::ResultPendingApproval, $this->election->fresh()->status);
        $this->assertDenied('election_results.blockers.approved', fn () => $this->submit(ApproveResultAction::KEY));

        // Not before the Result Date.
        $this->travelTo($this->election->result_at->subSecond());
        $this->assertDenied('election_results.blockers.before_result_date', fn () => $this->submit(PublishResultAction::KEY));
        $this->travelTo($this->election->result_at);
        $request = $this->submit(PublishResultAction::KEY);
        $this->assertSame(ElectionStatus::ResultPendingApproval, $this->election->fresh()->status, 'Requested is not published.');
        $this->assertSame(0, ElectionResult::query()->whereNotNull('published_at')->count());
        app(ApprovalService::class)->approve($request, $this->checker, 'Checked');

        $this->assertSame(ElectionStatus::ResultPublished, $this->election->fresh()->status);
        $this->assertSame(6, ElectionResult::query()->whereNotNull('published_at')->count());
        $this->assertSame($digest, ResultService::resultDigest($this->election), 'Published as approved.');
        $this->assertSame([ResultService::COUNT_RUN, ResultService::VERIFICATION, ResultService::APPROVAL, ResultService::PUBLICATION], ElectionResultLog::query()->orderBy('id')->pluck('action')->all());
        $this->assertSame([$digest, $digest], ElectionResultLog::query()->whereIn('action', [ResultService::APPROVAL, ResultService::PUBLICATION])->pluck('result_digest')->all());
        foreach (['results.approved', 'results.published'] as $action) {
            $this->assertSame($this->checker->id, AdminActivityLog::query()->where('action', $action)->sole()->actor_user_id);
        }
        $this->assertDenied('election_results.blockers.published', fn () => $this->submit(PublishResultAction::KEY));
    }

    public function test_a_request_is_worthless_once_the_result_has_changed(): void
    {
        $this->votedAndClosed(['president' => [3, 1, 0], 'secretary' => [1, 0, 0]]);
        $this->countVotes();
        $this->verifyResult();
        $request = $this->submit(ApproveResultAction::KEY);

        DB::table('election_results')->where('election_position_id', $this->president->id)->update(['is_winner' => DB::raw('not is_winner')]);
        $this->assertThrows(fn () => app(ApprovalService::class)->approve($request, $this->checker, 'Checked'), AdminActionDenied::class);
        $this->assertFalse(ApproveResultAction::isApproved($this->election));
        $this->assertSame(0, ElectionResultLog::query()->where('action', ResultService::APPROVAL)->count());
    }

    public function test_an_approval_does_not_cover_a_result_that_changed_afterwards(): void
    {
        $this->votedAndClosed(['president' => [3, 1, 0], 'secretary' => [1, 0, 0]]);
        $this->countVotes();
        $this->verifyResult();
        $this->twoPeople(ApproveResultAction::KEY);
        $this->travelTo($this->election->result_at);

        DB::table('election_results')->where('election_position_id', $this->president->id)->update(['is_winner' => DB::raw('not is_winner')]);
        $this->assertFalse(ApproveResultAction::isApproved($this->election));
        $this->assertDenied('election_results.blockers.not_approved', fn () => $this->submit(PublishResultAction::KEY));
    }

    public function test_nothing_is_approved_or_published_that_the_ballots_no_longer_give(): void
    {
        $this->votedAndClosed(['president' => [3, 1, 0], 'secretary' => [1, 0, 0]]);
        $this->countVotes();
        $this->verifyResult();
        $tamper = fn () => DB::table('ballot_records')->where('ballot_option_id', $this->options[$this->president->id][1])->update(['ballot_option_id' => $this->options[$this->president->id][0]]);

        // Verified, then a ballot is changed: no approval — neither a new request nor one that was waiting.
        $waiting = $this->submit(ApproveResultAction::KEY);
        DB::beginTransaction();
        $tamper();
        $this->assertThrows(fn () => app(ApprovalService::class)->approve($waiting, $this->checker, 'Checked'), AdminActionDenied::class);
        $this->assertFalse(ApproveResultAction::isApproved($this->election));
        DB::rollBack();
        app(ApprovalService::class)->approve($waiting->fresh(), $this->checker, 'Checked');
        $this->assertTrue(ApproveResultAction::isApproved($this->election));

        // Approved, then a ballot is changed: no publication.
        $this->travelTo($this->election->result_at);
        $waiting = $this->submit(PublishResultAction::KEY);
        DB::beginTransaction();
        $tamper();
        $this->assertThrows(fn () => app(ApprovalService::class)->approve($waiting, $this->checker, 'Checked'), AdminActionDenied::class);
        $this->assertSame(ElectionStatus::ResultPendingApproval, $this->election->fresh()->status);
        DB::rollBack();
        DB::beginTransaction();
        app(ApprovalService::class)->reject($waiting->fresh(), $this->checker, 'Start over');
        $tamper();
        $this->assertDenied('election_results.errors.not_reproduced', fn () => $this->submit(PublishResultAction::KEY));
        DB::rollBack();

        app(ApprovalService::class)->approve($waiting->fresh(), $this->checker, 'Checked');
        $this->assertSame(ElectionStatus::ResultPublished, $this->election->fresh()->status);
    }

    public function test_looking_at_the_result_again_does_not_cancel_a_waiting_request(): void
    {
        $this->votedAndClosed(['president' => [3, 1, 0], 'secretary' => [1, 0, 0]]);
        $this->countVotes();
        $this->verifyResult();
        $waiting = $this->submit(ApproveResultAction::KEY);
        $this->assertTrue($this->verifyResult(), 'Somebody verifies once more.');
        app(ApprovalService::class)->approve($waiting, $this->checker, 'Checked');
        $this->assertTrue(ApproveResultAction::isApproved($this->election));
    }

    public function test_after_a_failed_verification_the_result_must_be_verified_again(): void
    {
        $this->votedAndClosed(['president' => [3, 1, 0], 'secretary' => [1, 0, 0]]);
        $this->countVotes();
        $this->assertTrue($this->verifyResult());
        $digest = ElectionResult::query()->value('count_digest');

        DB::table('election_results')->update(['count_digest' => str_repeat('0', 64)]);
        $this->assertFalse($this->verifyResult());
        DB::table('election_results')->update(['count_digest' => $digest]);

        // Everything is in order again — but the last verification failed.
        $this->assertDenied('election_results.blockers.not_verified', fn () => $this->submit(ApproveResultAction::KEY));
        $this->assertTrue($this->verifyResult());
        $this->twoPeople(ApproveResultAction::KEY);

        // The same for the publication.
        $this->travelTo($this->election->result_at);
        DB::table('election_results')->update(['count_digest' => str_repeat('0', 64)]);
        $this->assertFalse($this->verifyResult());
        DB::table('election_results')->update(['count_digest' => $digest]);
        $this->assertDenied('election_results.blockers.not_approved', fn () => $this->submit(PublishResultAction::KEY));
        $this->assertTrue($this->verifyResult());
        $this->assertNotNull($this->submit(PublishResultAction::KEY));
    }

    public function test_the_second_person_needs_the_permission_of_the_step_too(): void
    {
        $this->votedAndClosed(['president' => [1, 1, 0], 'secretary' => [1, 0, 0]]);
        // An assigned Election Officer may count, verify and check requests — but not decide ties, approve or publish.
        $officer = $this->electionOfficer();
        app(AssignmentService::class)->assignElectionOfficer($this->election, $officer, $this->maker);
        $this->assertTrue($officer->hasPermission('approvals.check') && $officer->hasPermission('results.count'));
        $refused = function (ApprovalRequest $request) use ($officer): void {
            $this->assertDenied('approvals.errors.not_allowed', fn () => app(ApprovalService::class)->approve($request, $officer->fresh(), 'Checked'));
            $this->assertSame(ApprovalRequest::STATUS_PENDING, $request->fresh()->status);
            app(ApprovalService::class)->approve($request->fresh(), $this->checker, 'Checked');
        };

        $this->countVotes();
        $refused($this->submit(ResolveTieAction::KEY, ['contest' => $this->president->id, 'winners' => $this->candidatesOf($this->president->id, [0])]));
        $this->verifyResult();
        $refused($this->submit(ApproveResultAction::KEY));
        $this->travelTo($this->election->result_at);
        $refused($this->submit(PublishResultAction::KEY));
        $this->assertSame(ElectionStatus::ResultPublished, $this->election->fresh()->status);
    }

    public function test_no_way_to_publication_past_the_two_people(): void
    {
        $this->votedAndClosed(['president' => [1, 0, 0], 'secretary' => [1, 0, 0]]);
        $this->countVotes();
        $this->verifyResult();
        $this->travelTo($this->election->result_at->addDay());

        // Not by the schedule …
        $this->assertSame(0, app(ElectionLifecycle::class)->advanceAll());
        // … and not by a direct transition.
        $locked = $this->election->fresh();
        $this->assertThrows(fn () => app(ElectionLifecycle::class)->transition($locked, ElectionStatus::ResultPublished, $this->maker), InvalidElectionTransition::class);
        $this->assertSame(ElectionStatus::ResultPendingApproval, $this->election->fresh()->status);

        // Counting and verification themselves cannot be skipped either.
        $this->inStatus($this->election, ElectionStatus::VotingClosed);
        DB::table('election_results')->delete();
        $this->assertDenied('election_results.blockers.not_verified', fn () => $this->submit(ApproveResultAction::KEY));
        $this->assertDenied('election_results.blockers.not_verified', fn () => $this->submit(PublishResultAction::KEY));
    }

    public function test_a_published_result_cannot_be_changed(): void
    {
        $this->votedAndClosed(['president' => [1, 1, 0], 'secretary' => [1, 0, 0]]);
        $this->countVotes();
        $this->decide($this->president->id, [0]);
        $this->verifyResult();
        $this->approveAndPublish();
        $row = ElectionResult::query()->where('election_position_id', $this->president->id)->where('is_winner', true)->sole();

        foreach (['is_winner' => false, 'tie_status' => null, 'published_at' => null, 'votes' => 5] as $field => $value) {
            $this->assertThrows(fn () => $row->fresh()->forceFill([$field => $value])->save(), LogicException::class);
        }
        $this->assertThrows(fn () => $row->fresh()->delete(), LogicException::class);
        $this->assertDenied('election_results.blockers.not_counting', fn () => $this->submit(ResolveTieAction::KEY, ['contest' => $this->president->id, 'winners' => $this->candidatesOf($this->president->id, [1])]));
        $this->assertDenied('election_results.blockers.counted', fn () => $this->countVotes());
        $this->assertDenied('election_results.blockers.not_counted', fn () => $this->verifyResult());
        $this->assertTrue($row->fresh()->is_winner);
    }
}
