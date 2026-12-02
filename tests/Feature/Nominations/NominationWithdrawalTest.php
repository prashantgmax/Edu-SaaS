<?php

namespace Tests\Feature\Nominations;

use App\Enums\ElectionStatus;
use App\Enums\NominationStatus;
use App\Models\AdminActivityLog;
use App\Models\AdminAssignment;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\ElectionAuditLog;
use App\Models\ElectionPosition;
use App\Models\Member;
use App\Models\Nomination;
use App\Models\NominationStatusHistory;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\Nominations\NominationDenied;
use App\Services\Nominations\NominationReviewService;
use App\Services\Nominations\NominationService;
use App\Services\Payments\PaymentDenied;
use App\Services\Payments\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsElections;
use Tests\Concerns\BuildsNominations;
use Tests\Concerns\CreatesAdmins;
use Tests\Concerns\FakesRazorpay;
use Tests\TestCase;

/**
 * Roadmap Phase 15: candidate withdrawal until the Withdrawal Date (BD-16).
 */
class NominationWithdrawalTest extends TestCase
{
    use BuildsElections, BuildsNominations, CreatesAdmins, FakesRazorpay, RefreshDatabase;

    private User $admin;

    private User $officer;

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
        $this->election = $this->inStatus($this->draftElection(), ElectionStatus::Scrutiny);
        [$this->president, $this->secretary] = $this->election->positions()->orderBy('id')->get()->all();
        $this->officer = $this->officerOf($this->election, $this->admin);
        $this->travelTo($this->election->scrutiny_at);
    }

    private function withdraw(Nomination $nomination, array $data = ['confirm' => 1, 'reason' => 'Personal reasons']): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($nomination->member->user->fresh(), 'web')->post("/member/nominations/{$nomination->id}/withdraw", $data);
    }

    public function test_a_candidate_withdraws_before_the_deadline(): void
    {
        $candidate = $this->approvedCandidate($this->president, 'Asha Verma', $this->officer);
        $nomination = $candidate->nomination()->first();
        $this->app['auth']->forgetGuards();
        $this->actingAs($nomination->member->user, 'web')->get("/member/nominations/{$nomination->id}")->assertOk()->assertSee(__('nominations.withdraw.intro', ['time' => '25-01-2027 10:00 AM']));

        $this->travelTo($this->election->withdrawal_ends_at->subSecond());
        foreach ([[], ['confirm' => 0], ['confirm' => 1, 'reason' => str_repeat('x', 1001)], ['confirm' => 1, 'reason' => ['x']]] as $bad) {
            $this->withdraw($nomination, $bad)->assertSessionHasErrors();
        }
        $this->assertSame(NominationStatus::Approved, $nomination->fresh()->status);

        $this->withdraw($nomination)->assertRedirect(route('member.nominations.show', $nomination))->assertSessionHas('status', __('nominations.withdraw.done'));
        $nomination->refresh();
        $candidate->refresh();
        $this->assertSame([NominationStatus::Withdrawn, 'Personal reasons'], [$nomination->status, $nomination->withdrawal_reason]);
        $this->assertNotNull($nomination->withdrawn_at);
        $this->assertSame(Candidate::STATUS_WITHDRAWN, $candidate->status);
        $this->assertNotNull($candidate->withdrawn_at);
        $history = NominationStatusHistory::query()->where('nomination_id', $nomination->id)->latest('id')->first();
        $this->assertSame([NominationStatus::Approved, NominationStatus::Withdrawn, $nomination->member->user_id, 'Personal reasons'], [$history->from_status, $history->to_status, $history->changed_by_user_id, $history->reason]);
        foreach ([AdminActivityLog::class, ElectionAuditLog::class] as $log) {
            $entry = $log::query()->where('action', 'nomination.withdrawn')->sole();
            $this->assertSame(['status' => 'approved'], $entry->old_value);
            $this->assertSame([$nomination->member->user_id, $this->election->id], [$entry->actor_user_id, $entry->election_id]);
        }

        // Once and for all.
        $this->withdraw($nomination)->assertSessionHas('error', __('nominations.errors.not_withdrawable'));
        $this->get("/member/nominations/{$nomination->id}")->assertOk()->assertDontSee(route('member.nominations.withdraw', $nomination));
    }

    public function test_every_open_nomination_can_be_withdrawn_and_a_reason_is_optional(): void
    {
        foreach ([NominationStatus::PaymentPending, NominationStatus::Submitted, NominationStatus::UnderReview, NominationStatus::Approved] as $status) {
            $nomination = $this->nominationFor($this->president, ['status' => $status]);
            $this->withdraw($nomination, ['confirm' => 1, 'reason' => '  '])->assertSessionHas('status');
            $this->assertSame([NominationStatus::Withdrawn, null], [$nomination->fresh()->status, $nomination->fresh()->withdrawal_reason]);
        }
        foreach ($this->endedStatuses() as $status) {
            $nomination = $this->nominationFor($this->president, ['status' => $status]);
            $this->withdraw($nomination)->assertSessionHas('error', __('nominations.errors.not_withdrawable'));
            $this->assertSame($status, $nomination->fresh()->status);
        }
    }

    public function test_after_the_deadline_a_withdrawal_is_blocked(): void
    {
        $candidate = $this->approvedCandidate($this->president, 'Asha Verma', $this->officer);
        $nomination = $candidate->nomination()->first();
        foreach ([$this->election->withdrawal_ends_at, $this->election->withdrawal_ends_at->addDay()] as $at) {
            $this->travelTo($at);
            foreach ([ElectionStatus::Scrutiny, ElectionStatus::WithdrawalPeriod] as $status) {
                $this->inStatus($this->election, $status);
                $this->withdraw($nomination)->assertSessionHas('error', __('nominations.errors.withdrawal_closed'));
            }
        }
        $this->get("/member/nominations/{$nomination->id}")->assertOk()->assertDontSee(route('member.nominations.withdraw', $nomination));
        $this->assertSame([NominationStatus::Approved, Candidate::STATUS_APPROVED], [$nomination->fresh()->status, $candidate->fresh()->status]);
    }

    public function test_after_the_final_list_nothing_can_be_withdrawn_whatever_the_dates_say(): void
    {
        $nomination = $this->approvedCandidate($this->president, 'Asha Verma', $this->officer)->nomination()->first();
        foreach (array_slice(ElectionStatus::cases(), array_search(ElectionStatus::FinalCandidatesPublished, ElectionStatus::cases(), true)) as $status) {
            $this->inStatus($this->election, $status);
            $this->withdraw($nomination)->assertSessionHas('error', __('nominations.errors.withdrawal_closed'));
        }
        $this->inStatus($this->election, ElectionStatus::WithdrawalPeriod);
        $this->withdraw($nomination)->assertSessionHas('status');
    }

    public function test_only_the_candidate_withdraws(): void
    {
        $nomination = $this->nominationFor($this->president);
        $other = Member::factory()->approved()->create();
        $this->app['auth']->forgetGuards();
        $this->actingAs($other->user, 'web')->post("/member/nominations/{$nomination->id}/withdraw", ['confirm' => 1])->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->post("/member/nominations/{$nomination->id}/withdraw", ['confirm' => 1])->assertRedirect(route('login'));
        $this->asAdmin($this->admin)->post("/member/nominations/{$nomination->id}/withdraw", ['confirm' => 1])->assertRedirect(route('login'));

        try {
            app(NominationService::class)->withdraw($nomination, null, $this->admin);
            $this->fail('Not theirs.');
        } catch (NominationDenied $e) {
            $this->assertSame('nominations.errors.not_yours', $e->messageKey);
        }
        $this->assertSame(NominationStatus::Submitted, $nomination->fresh()->status);
    }

    public function test_a_withdrawal_ends_the_review(): void
    {
        $nomination = $this->underReview($this->nominationFor($this->president), $this->officer);
        $verifier = $this->verificationOfficer();
        app(NominationReviewService::class)->assign($nomination, $verifier, $this->admin);
        $this->withdraw($nomination)->assertSessionHas('status');

        $this->assertNotNull(AdminAssignment::query()->where('user_id', $verifier->id)->sole()->revoked_at);
        $this->asAdmin($verifier)->get("/admin/nominations/{$nomination->id}")->assertForbidden();
        $this->asAdmin($this->officer)->get("/admin/nominations/{$nomination->id}")->assertOk()->assertSee('Personal reasons')->assertDontSee(route('admin.nominations.approve', $nomination));
    }

    public function test_a_withdrawn_candidate_may_choose_another_post_but_not_the_same(): void
    {
        $this->travelTo($this->election->nomination_starts_at);
        $this->inStatus($this->election, ElectionStatus::NominationOpen);
        $nomination = $this->nominationFor($this->president);
        $service = app(NominationService::class);
        $member = $nomination->member;
        $post = fn (ElectionPosition $contest): ?string => $service->problem($member->fresh(), $this->election->fresh(), $contest->load('position'));

        $this->assertSame('nominations.errors.one_post', $post($this->secretary));
        $this->withdraw($nomination)->assertSessionHas('status');
        $this->assertNull($post($this->secretary));
        $this->assertSame('nominations.errors.duplicate', $post($this->president));
    }

    public function test_money_for_a_withdrawn_nomination_is_recorded_and_flagged(): void
    {
        $this->fakeRazorpay();
        $this->travelTo($this->election->nomination_starts_at->addDay());
        $this->inStatus($this->election, ElectionStatus::NominationOpen);
        $nomination = $this->nominationFor($this->president, ['status' => NominationStatus::PaymentPending, 'fee_amount' => '500.00', 'nomination_id' => null, 'submitted_at' => null]);
        $user = $nomination->member->user;
        $tx = app(PaymentService::class)->startNominationPayment($nomination, $user);
        $this->withdraw($nomination)->assertSessionHas('status');

        $this->postWebhook($this->paymentEvent('payment.captured', $this->gatewayPayment($tx->gateway_order_id, 'captured', 50000)))->assertOk();
        $this->assertSame([NominationStatus::Withdrawn, null], [$nomination->fresh()->status, $nomination->fresh()->nomination_id]);
        $this->assertContains('nomination_not_waiting', array_column(PaymentTransaction::query()->sole()->metadata['flags'] ?? [], 'reason'));

        $this->expectException(PaymentDenied::class);
        app(PaymentService::class)->startNominationPayment($nomination->fresh(), $user);
    }
}
