<?php

namespace Tests\Feature\Nominations;

use App\Enums\ElectionStatus;
use App\Enums\MembershipStatus;
use App\Enums\NominationStatus;
use App\Models\AdminActivityLog;
use App\Models\ApprovalRequest;
use App\Models\BallotOption;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\ElectionAuditLog;
use App\Models\ElectionPosition;
use App\Models\ElectionRule;
use App\Models\ElectionStatusHistory;
use App\Models\Nomination;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\Admin\AdminActionDenied;
use App\Services\Approvals\ApprovalService;
use App\Services\Elections\ElectionLifecycle;
use App\Services\Elections\ElectionService;
use App\Services\Elections\InvalidElectionTransition;
use App\Services\Elections\PublishFinalCandidatesAction;
use App\Services\Nominations\NominationService;
use App\Services\Payments\PaymentService;
use App\Support\Elections\CandidateList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsElections;
use Tests\Concerns\BuildsNominations;
use Tests\Concerns\CreatesAdmins;
use Tests\Concerns\FakesRazorpay;
use Tests\TestCase;

/**
 * Roadmap Phase 15: completing scrutiny, final candidate list through the
 * second person, candidates, ballot options and their order.
 */
class FinalCandidateListTest extends TestCase
{
    use BuildsElections, BuildsNominations, CreatesAdmins, FakesRazorpay, RefreshDatabase;

    private User $admin;

    private User $maker;

    private User $checker;

    private Election $election;

    private ElectionPosition $president;

    private ElectionPosition $secretary;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        Notification::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->seedRbac();
        $this->admin = $this->superAdmin();
        $this->setUpElection();
    }

    private function setUpElection(): void
    {
        $this->election = $this->inStatus($this->draftElection(), ElectionStatus::Scrutiny);
        [$this->president, $this->secretary] = $this->election->positions()->orderBy('id')->get()->all();
        $this->maker = $this->officerOf($this->election, $this->admin);
        $this->checker = $this->officerOf($this->election, $this->admin);
        $this->travelTo($this->election->scrutiny_at);
    }

    private function rule(string $key, mixed $value): void
    {
        $status = $this->election->status;
        app(ElectionService::class)->setRule($this->inStatus($this->election, ElectionStatus::Draft), $key, $value, null, $this->admin);
        $this->election = $this->inStatus($this->election->fresh(), $status);
    }

    /**
     * @return list<string> names on the ballot of a post, in order
     */
    private function ballot(ElectionPosition $contest): array
    {
        return BallotOption::query()->where('election_position_id', $contest->id)->orderBy('display_order')->with('candidate.nomination')->get()
            ->map(fn (BallotOption $o): string => (string) $o->candidate->nomination->snapshot_member_name)->all();
    }

    private function assertDenied(string $key, callable $action): void
    {
        try {
            $action();
            $this->fail("Expected {$key}.");
        } catch (AdminActionDenied $e) {
            $this->assertSame($key, $e->messageKey);
        }
    }

    private function submit(array $proposed = []): ?ApprovalRequest
    {
        return app(ApprovalService::class)->submit(PublishFinalCandidatesAction::KEY, $this->election->fresh(), $proposed, 'x', $this->maker);
    }

    // ---- Completing scrutiny --------------------------------------------------------

    public function test_scrutiny_is_completed_only_when_everything_is_decided(): void
    {
        $submitted = $this->nominationFor($this->president);
        $url = "/admin/elections/{$this->election->id}/scrutiny/complete";
        $this->asAdmin($this->maker)->get("/admin/elections/{$this->election->id}/candidates")->assertOk()->assertSee(__('candidates.blockers.open_nominations'))->assertDontSee($url);
        $this->post($url)->assertSessionHas('error', __('candidates.blockers.open_nominations'));
        $review = $this->underReview($submitted, $this->maker);
        $this->post($url)->assertSessionHas('error', __('candidates.blockers.open_nominations'));

        $review->forceFill(['status' => NominationStatus::Rejected])->save();
        foreach ([NominationStatus::Approved, NominationStatus::Withdrawn, NominationStatus::PaymentPending] as $status) {
            $this->nominationFor($this->president, ['status' => $status]);
        }
        $this->get("/admin/elections/{$this->election->id}/candidates")->assertOk()->assertSee($url);
        $this->post($url)->assertSessionHas('status', __('candidates.scrutiny_completed'));
        $this->assertSame(ElectionStatus::WithdrawalPeriod, $this->election->fresh()->status);
        $history = ElectionStatusHistory::query()->where('election_id', $this->election->id)->latest('id')->first();
        $this->assertSame([ElectionStatus::WithdrawalPeriod, $this->maker->id], [$history->to_status, $history->changed_by_user_id]);
        $this->assertSame(1, ElectionAuditLog::query()->where('action', 'election.status_changed')->where('actor_user_id', $this->maker->id)->count());

        $this->post($url)->assertSessionHas('error', __('candidates.blockers.not_in_scrutiny'));
    }

    public function test_scrutiny_can_be_completed_although_the_scheduler_is_late_but_never_early(): void
    {
        $this->inStatus($this->election, ElectionStatus::NominationOpen);
        $this->travelTo($this->election->scrutiny_at->subSecond());
        $this->assertDenied('candidates.blockers.not_in_scrutiny', fn () => app(ElectionLifecycle::class)->completeScrutiny($this->election, $this->maker));
        $this->travelTo($this->election->scrutiny_at);
        app(ElectionLifecycle::class)->completeScrutiny($this->election, $this->maker);
        $this->assertSame(ElectionStatus::WithdrawalPeriod, $this->election->fresh()->status);
    }

    public function test_the_status_itself_cannot_be_moved_past_open_nominations(): void
    {
        $this->nominationFor($this->president);
        $this->expectException(InvalidElectionTransition::class);
        DB::transaction(fn () => app(ElectionLifecycle::class)->transition($this->election, ElectionStatus::WithdrawalPeriod, $this->admin));
    }

    public function test_a_running_payment_keeps_scrutiny_open_and_a_late_one_is_flagged(): void
    {
        $this->fakeRazorpay();
        $this->travelTo($this->election->nomination_ends_at->subMinutes(2));
        $this->inStatus($this->election, ElectionStatus::NominationOpen);
        $nomination = $this->nominationFor($this->president, ['status' => NominationStatus::PaymentPending, 'fee_amount' => '500.00', 'nomination_id' => null, 'submitted_at' => null]);
        $tx = app(PaymentService::class)->startNominationPayment($nomination, $nomination->member->user);

        // Scrutiny Date = end of nominations: an order is still valid.
        $this->election->forceFill(['scrutiny_at' => $this->election->nomination_ends_at])->save();
        $this->travelTo($this->election->nomination_ends_at);
        $this->assertDenied('candidates.blockers.payments_open', fn () => app(ElectionLifecycle::class)->completeScrutiny($this->election->fresh(), $this->maker));

        $this->travelTo($tx->expires_at);
        app(ElectionLifecycle::class)->completeScrutiny($this->election->fresh(), $this->maker);
        $this->postWebhook($this->paymentEvent('payment.captured', $this->gatewayPayment($tx->gateway_order_id, 'captured', 50000)))->assertOk();
        $this->assertSame(NominationStatus::PaymentPending, $nomination->fresh()->status);
        $this->assertContains('nomination_closed', array_column(PaymentTransaction::query()->sole()->metadata['flags'] ?? [], 'reason'));

        // Not even in time, once scrutiny is over.
        $this->assertSame('nomination_closed', app(NominationService::class)->confirmPayment($nomination->fresh(), true));
    }

    public function test_completing_and_publishing_need_their_own_permission(): void
    {
        $role = \App\Models\Role::query()->where('slug', \App\Models\Role::ELECTION_OFFICER)->sole();
        $detach = fn (string $slug) => $role->permissions()->detach(\App\Models\Permission::query()->where('slug', $slug)->value('id'));

        $detach('nominations.approve');
        $this->asAdmin($this->maker)->get("/admin/elections/{$this->election->id}/candidates")->assertOk()->assertDontSee(__('candidates.scrutiny.complete'));
        $this->post("/admin/elections/{$this->election->id}/scrutiny/complete")->assertForbidden();
        $detach('candidates.publish');
        $this->asAdmin($this->maker)->post("/admin/elections/{$this->election->id}/candidates/publish", ['reason' => 'x'])->assertForbidden();
        $detach('nominations.view');
        $this->asAdmin($this->maker)->get("/admin/elections/{$this->election->id}/candidates")->assertForbidden();
        $this->get('/admin/nominations')->assertForbidden();
    }

    // ---- When -------------------------------------------------------------------------

    public function test_the_final_list_waits_for_its_date(): void
    {
        $this->approvedCandidate($this->president, 'Asha', $this->maker);
        $blockers = fn (): array => PublishFinalCandidatesAction::blockers($this->election->fresh());

        $this->assertSame(['candidates.blockers.scrutiny_not_completed', 'candidates.blockers.withdrawal_open', 'candidates.blockers.before_final_date'], $blockers());
        app(ElectionLifecycle::class)->completeScrutiny($this->election, $this->maker);
        $this->assertSame(['candidates.blockers.withdrawal_open', 'candidates.blockers.before_final_date'], $blockers());
        $this->travelTo($this->election->withdrawal_ends_at);
        $this->assertSame(['candidates.blockers.before_final_date'], $blockers());
        $this->assertDenied('candidates.blockers.before_final_date', fn () => $this->submit());
        $this->travelTo($this->election->final_candidates_at->subSecond());
        $this->asAdmin($this->maker)->post("/admin/elections/{$this->election->id}/candidates/publish", ['reason' => 'x'])->assertSessionHas('error', __('candidates.blockers.before_final_date'));
        $this->travelTo($this->election->final_candidates_at);
        $this->assertSame([], $blockers());

        // BD-54: not after the voting start, unless decided otherwise.
        $this->travelTo($this->election->voting_starts_at->subSecond());
        $this->assertSame([], $blockers());
        $this->travelTo($this->election->voting_starts_at);
        $this->assertSame(['candidates.blockers.voting_started'], $blockers());
        config(['elections.final_list.allow_after_voting_start' => true]);
        $this->assertSame([], $blockers());

        $this->nominationFor($this->president);
        $this->assertSame(['candidates.blockers.open_nominations'], $blockers());
        $this->assertSame(0, ApprovalRequest::query()->count());
    }

    public function test_a_request_approved_too_late_does_not_publish(): void
    {
        $this->approvedCandidate($this->president, 'Asha', $this->maker);
        $this->readyForFinalList($this->election, $this->maker);
        $request = $this->submit();
        $this->travelTo($this->election->voting_starts_at);
        $this->assertDenied('candidates.blockers.voting_started', fn () => app(ApprovalService::class)->approve($request, $this->checker, 'OK'));
        $this->assertSame([ElectionStatus::WithdrawalPeriod, 0], [$this->election->fresh()->status, BallotOption::query()->count()]);
    }

    // ---- The list --------------------------------------------------------------------------

    public function test_the_list_takes_effect_only_after_a_second_person_approves(): void
    {
        $bina = $this->approvedCandidate($this->president, 'bina Rao', $this->maker);
        $asha = $this->approvedCandidate($this->president, 'Asha Verma', $this->maker);
        $gone = $this->approvedCandidate($this->president, 'Gone Withdrawn', $this->maker);
        $this->rejected($this->nominationFor($this->president, ['snapshot_member_name' => 'Rita Rejected']), $this->maker);
        $this->nominationFor($this->secretary, ['snapshot_member_name' => 'Uma Unpaid', 'status' => NominationStatus::PaymentPending]);
        $only = $this->approvedCandidate($this->secretary, 'Only One', $this->maker);
        app(NominationService::class)->withdraw($gone->nomination, null, $gone->member->user);
        $this->readyForFinalList($this->election, $this->maker);

        $page = "/admin/elections/{$this->election->id}/candidates";
        $this->asAdmin($this->maker)->get($page)->assertOk()->assertSee('Asha Verma')->assertSee('bina Rao')->assertDontSee('Gone Withdrawn')->assertDontSee('Rita Rejected')->assertDontSee('Uma Unpaid')
            ->assertSee(__('candidates.flags.uncontested'));
        $this->post("{$page}/publish", ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post("{$page}/publish", ['reason' => 'Committee decision 12'])->assertSessionHas('status', __('candidates.publish_requested'));
        $request = ApprovalRequest::query()->sole();
        $this->get($page)->assertOk()->assertSee(__('candidates.final.pending'));
        $this->post("{$page}/publish", ['reason' => 'Again'])->assertSessionHas('error', __('approvals.errors.already_pending'));

        $this->post("/admin/approvals/{$request->id}/approve", ['comment' => 'Mine'])->assertSessionHas('error', __('approvals.errors.own_request'));
        $this->assertSame([ElectionStatus::WithdrawalPeriod, 0], [$this->election->fresh()->status, BallotOption::query()->count()]);

        // The checker sees who, in which order, and what is not decided.
        $this->asAdmin($this->checker)->get("/admin/approvals/{$request->id}")->assertOk()
            ->assertSee('1. Asha Verma')->assertSee('2. bina Rao')->assertSee('1. Only One')->assertSee(__('candidates.flags.uncontested'))->assertSee($asha->nomination->nomination_id)
            ->assertDontSee('Gone Withdrawn')->assertDontSee('Rita Rejected')->assertDontSee('Uma Unpaid');
        $this->post("/admin/approvals/{$request->id}/approve", ['comment' => 'Checked'])->assertSessionHas('status', __('approvals.approved'));

        $this->assertSame(ElectionStatus::FinalCandidatesPublished, $this->election->fresh()->status);
        $this->assertSame([['Asha Verma', 'bina Rao'], ['Only One']], [$this->ballot($this->president), $this->ballot($this->secretary)]);
        foreach ([$asha, $bina, $only] as $candidate) {
            $this->assertNotNull($candidate->fresh()->published_at);
        }
        $this->assertNull($gone->fresh()->published_at);
        $this->assertSame([1, 2, 1], BallotOption::query()->orderBy('election_position_id')->orderBy('display_order')->pluck('display_order')->all());
        $this->assertSame([$this->election->id], BallotOption::query()->pluck('election_id')->unique()->all());

        $history = ElectionStatusHistory::query()->where('election_id', $this->election->id)->latest('id')->first();
        $this->assertSame([ElectionStatus::FinalCandidatesPublished, $this->checker->id, 'Committee decision 12', $request->id], [$history->to_status, $history->changed_by_user_id, $history->reason, $history->metadata['approval_request_id']]);
        foreach ([AdminActivityLog::class, ElectionAuditLog::class] as $log) {
            $entry = $log::query()->where('action', 'candidates.final_published')->sole();
            $this->assertSame([$this->checker->id, 'alphabetical'], [$entry->actor_user_id, $entry->new_value['order_rule']]);
            $this->assertContains([$asha->id, $bina->id], array_values($entry->new_value['candidate_ids_by_post']));
        }

        // Once.
        $this->assertDenied('candidates.blockers.already_published', fn () => $this->submit());
        $this->asAdmin($this->maker)->get($page)->assertOk()->assertSee(route('candidates.show', $this->election->code))->assertDontSee("{$page}/publish");
        $this->assertSame(3, BallotOption::query()->count());
    }

    public function test_a_rejected_request_publishes_nothing_and_can_be_made_again(): void
    {
        $this->approvedCandidate($this->president, 'Asha', $this->maker);
        $this->readyForFinalList($this->election, $this->maker);
        app(ApprovalService::class)->reject($this->submit(), $this->checker, 'Wait');
        $this->assertSame([ElectionStatus::WithdrawalPeriod, 0], [$this->election->fresh()->status, BallotOption::query()->count()]);
        $this->publishFinalList($this->election, $this->maker, $this->checker);
        $this->assertSame(1, BallotOption::query()->count());
    }

    public function test_any_change_after_the_request_makes_it_invalid(): void
    {
        $changes = [
            'membership' => fn (Candidate $c) => $c->member->forceFill(['status' => MembershipStatus::Suspended])->save(),
            'name' => fn (Candidate $c) => $c->nomination->forceFill(['snapshot_member_name' => 'Somebody Else'])->save(),
            'withdrawn' => fn (Candidate $c) => $c->forceFill(['status' => Candidate::STATUS_WITHDRAWN])->save(),
            'nomination' => fn (Candidate $c) => $c->nomination->forceFill(['status' => NominationStatus::Withdrawn])->save(),
            'new nomination' => fn (Candidate $c) => $this->nominationFor($this->secretary, ['status' => NominationStatus::Rejected]),
            'order rule' => fn (Candidate $c) => ElectionRule::query()->insert(['election_id' => $this->election->id, 'rule_key' => 'ballot_order', 'value' => '"random"', 'created_at' => now(), 'updated_at' => now()]),
            'seats' => fn (Candidate $c) => $this->president->forceFill(['seats' => 2])->save(),
            'voting' => fn (Candidate $c) => $this->election->forceFill(['voting_starts_at' => $this->election->voting_starts_at->addMinute()])->save(),
        ];
        foreach ($changes as $what => $change) {
            $this->setUpElection();
            $candidate = $this->approvedCandidate($this->president, 'Asha', $this->maker);
            $this->election = $this->readyForFinalList($this->election, $this->maker);
            $request = $this->submit();
            $change($candidate->fresh(['member', 'nomination']));
            $this->assertDenied('approvals.errors.stale', fn () => app(ApprovalService::class)->approve($request, $this->checker, 'OK'));
            $this->assertSame([ElectionStatus::WithdrawalPeriod, 0], [$this->election->fresh()->status, BallotOption::query()->where('election_id', $this->election->id)->count()], $what);
        }
    }

    public function test_the_step_cannot_be_made_around_the_approval(): void
    {
        $this->approvedCandidate($this->president, 'Asha', $this->maker);
        $this->election = $this->readyForFinalList($this->election, $this->maker);
        $this->expectException(InvalidElectionTransition::class);
        DB::transaction(fn () => app(ElectionLifecycle::class)->transition($this->election, ElectionStatus::FinalCandidatesPublished, $this->admin));
    }

    public function test_without_a_second_person_only_if_the_server_configuration_says_so(): void
    {
        config(['approvals.switched_off' => [PublishFinalCandidatesAction::KEY]]);
        $this->approvedCandidate($this->president, 'Asha', $this->maker);
        $this->readyForFinalList($this->election, $this->maker);
        $this->asAdmin($this->maker)->post("/admin/elections/{$this->election->id}/candidates/publish", ['reason' => 'x'])->assertSessionHas('status', __('candidates.published'));
        $this->assertSame([ElectionStatus::FinalCandidatesPublished, 1], [$this->election->fresh()->status, BallotOption::query()->count()]);
        $this->assertSame(1, AdminActivityLog::query()->where('action', 'approval.not_required')->count());
    }

    // ---- Order on the ballot (BD-18) ---------------------------------------------------------

    public function test_alphabetical_order_ignores_case_and_spaces_and_separates_same_names(): void
    {
        foreach ([['Zeba Khan', 'MEM-1'], ['asha  verma', 'MEM-9'], ['Asha Verma', 'MEM-2'], [' Bina Rao', 'MEM-3'], ['आशा वर्मा', 'MEM-4']] as [$name, $id]) {
            $this->approvedCandidate($this->president, $name, $this->maker, ['snapshot_membership_id' => $id]);
        }
        $this->readyForFinalList($this->election, $this->maker);
        $this->publishFinalList($this->election, $this->maker, $this->checker);
        $this->assertSame(['Asha Verma', 'asha  verma', ' Bina Rao', 'Zeba Khan', 'आशा वर्मा'], $this->ballot($this->president));
    }

    public function test_a_random_order_is_drawn_when_the_list_is_published(): void
    {
        $this->rule('ballot_order', 'random');
        $names = ['A', 'B', 'C', 'D', 'E', 'F'];
        $orders = [];
        foreach (range(1, 4) as $round) {
            if ($round > 1) {
                $this->setUpElection();
                $this->rule('ballot_order', 'random');
            }
            foreach ($names as $name) {
                $this->approvedCandidate($this->president, $name, $this->maker);
            }
            $this->election = $this->readyForFinalList($this->election, $this->maker);
            $request = $this->submit(['order' => [['post' => $this->president->id, 'candidates' => [1, 2, 3]]]]);
            $this->assertNull($request->payload['proposed']['order'], 'Nobody proposes an order.');
            $this->asAdmin($this->checker)->get("/admin/approvals/{$request->id}")->assertOk()->assertSee(__('candidates.random_note'))->assertDontSee('1. A');
            app(ApprovalService::class)->approve($request, $this->checker, 'OK');
            $order = $this->ballot($this->president);
            $sorted = $order;
            sort($sorted);
            $this->assertSame($names, $sorted);
            $orders[] = implode($order);
        }
        $this->assertGreaterThan(1, count(array_unique($orders)), 'Four draws of six candidates are not all the same.');
    }

    public function test_a_manual_order_is_complete_and_published_exactly_as_approved(): void
    {
        $this->rule('ballot_order', 'manual');
        [$a, $b, $c] = array_map(fn (string $name): Candidate => $this->approvedCandidate($this->president, $name, $this->maker), ['Asha', 'Bina', 'Chitra']);
        $d = $this->approvedCandidate($this->secretary, 'Devi', $this->maker);
        $this->election = $this->readyForFinalList($this->election, $this->maker);
        $page = "/admin/elections/{$this->election->id}/candidates";
        $this->asAdmin($this->maker)->get($page)->assertOk()->assertSee("order[{$this->president->id}][{$a->id}]", false)->assertSee(__('candidates.final.manual_help'));

        $p = $this->president->id;
        $s = $this->secretary->id;
        foreach ([
            [], [$p => [$a->id => 1, $b->id => 2, $c->id => 3]], [$p => [$a->id => 1, $b->id => 2], $s => [$d->id => 1]], [$p => [$a->id => 1, $b->id => 1, $c->id => 2], $s => [$d->id => 1]],
            [$p => [$a->id => 1, $b->id => 2, $c->id => ''], $s => [$d->id => 1]], [$p => [$a->id => 1, $b->id => 2, $d->id => 3], $s => [$c->id => 1]],
            [$p => [$a->id => 1, $b->id => 2, $c->id => 3, 99999 => 4], $s => [$d->id => 1]], [$p => [$a->id => 1, $b->id => 2, $c->id => 3], $s => [$d->id => 1], 99999 => [$d->id => 1]],
        ] as $i => $order) {
            $this->post("{$page}/publish", ['reason' => 'x', 'order' => $order])->assertSessionHas('error', __('candidates.errors.order_incomplete'));
            $this->assertSame(0, ApprovalRequest::query()->count(), "Order {$i}");
        }
        $this->post("{$page}/publish", ['reason' => 'x', 'order' => [$p => [$a->id => 'first']]])->assertSessionHasErrors();
        $this->post("{$page}/publish", ['reason' => 'x', 'order' => 'text'])->assertSessionHasErrors('order');

        $this->post("{$page}/publish", ['reason' => 'Draw of lots', 'order' => [$s => [$d->id => 1], $p => [$a->id => 30, $b->id => 20, $c->id => 10]]])->assertSessionHas('status', __('candidates.publish_requested'));
        $request = ApprovalRequest::query()->sole();
        $this->asAdmin($this->checker)->get("/admin/approvals/{$request->id}")->assertOk()->assertSee('1. Chitra')->assertSee('2. Bina')->assertSee('3. Asha');
        app(ApprovalService::class)->approve($request, $this->checker, 'OK');
        $this->assertSame([['Chitra', 'Bina', 'Asha'], ['Devi']], [$this->ballot($this->president), $this->ballot($this->secretary)]);
        $this->assertSame(['Chitra', 'Bina', 'Asha'], CandidateList::contests($this->election->fresh())->first()['candidates']->map(fn (Candidate $x) => $x->nomination->snapshot_member_name)->all());
    }

    public function test_the_order_rule_cannot_change_after_the_list(): void
    {
        $this->approvedCandidate($this->president, 'Asha', $this->maker);
        $this->readyForFinalList($this->election, $this->maker);
        $this->publishFinalList($this->election, $this->maker, $this->checker);
        $this->assertDenied('elections.errors.locked', fn () => app(ElectionService::class)->setRule($this->election->fresh(), 'ballot_order', 'random', null, $this->admin));
    }

    // ---- Not decided: BD-17, BD-56 ------------------------------------------------------------

    public function test_posts_without_enough_candidates_are_shown_and_nothing_is_decided(): void
    {
        $this->approvedCandidate($this->president, 'Only One', $this->maker);
        $this->election = $this->readyForFinalList($this->election, $this->maker);
        $this->asAdmin($this->maker)->get("/admin/elections/{$this->election->id}/candidates")->assertOk()->assertSee(__('candidates.flags.empty'))->assertSee(__('candidates.flags.uncontested'));
        $request = $this->submit();
        $this->asAdmin($this->checker)->get("/admin/approvals/{$request->id}")->assertOk()->assertSee(__('candidates.flags.empty'))->assertSee(__('candidates.flags.uncontested'));
        app(ApprovalService::class)->approve($request, $this->checker, 'OK');

        $this->assertSame([['Only One'], []], [$this->ballot($this->president), $this->ballot($this->secretary)]);
        $this->assertContains('elections.blockers.no_ballot', ElectionLifecycle::votingBlockers($this->election->fresh()), 'Voting waits for a decision.');
        $this->assertSame(0, \App\Models\ElectionResult::query()->count());

        [$first, $second] = CandidateList::contests($this->election->fresh())->all();
        $this->assertSame([[false, true], [true, false]], [[$first['empty'], $first['uncontested']], [$second['empty'], $second['uncontested']]]);
    }

    public function test_a_candidate_who_is_no_longer_approved_is_shown_to_both_people_and_not_removed(): void
    {
        $candidate = $this->approvedCandidate($this->president, 'Asha', $this->maker);
        $candidate->member->forceFill(['status' => MembershipStatus::Suspended])->save();
        $this->election = $this->readyForFinalList($this->election, $this->maker);
        $flag = __('candidates.flags.membership', ['status' => MembershipStatus::Suspended->label()]);
        $this->asAdmin($this->maker)->get("/admin/elections/{$this->election->id}/candidates")->assertOk()->assertSee($flag);
        $request = $this->submit();
        $this->asAdmin($this->checker)->get("/admin/approvals/{$request->id}")->assertOk()->assertSee($flag);
        app(ApprovalService::class)->approve($request, $this->checker, 'OK');
        $this->assertSame(['Asha'], $this->ballot($this->president));
    }

    public function test_candidates_of_another_election_never_get_on_the_list(): void
    {
        $here = $this->approvedCandidate($this->president, 'Here', $this->maker);
        $mine = $this->election;
        $officers = [$this->maker, $this->checker];
        $this->setUpElection();
        $there = $this->approvedCandidate($this->president, 'There', $this->maker);

        $this->election = $mine;
        [$this->maker, $this->checker] = $officers;
        $this->readyForFinalList($mine, $this->maker);
        $this->publishFinalList($mine, $this->maker, $this->checker);
        $this->assertSame([$here->id], BallotOption::query()->pluck('candidate_id')->all());
        $this->assertNull($there->fresh()->published_at);
        $this->assertSame(0, Nomination::query()->where('status', NominationStatus::Withdrawn)->count());
    }
}
