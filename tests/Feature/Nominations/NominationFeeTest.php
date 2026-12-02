<?php

namespace Tests\Feature\Nominations;

use App\Enums\ElectionStatus;
use App\Enums\MembershipStatus;
use App\Enums\NominationStatus;
use App\Enums\PaymentStatus;
use App\Models\AdminActivityLog;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\Member;
use App\Models\Nomination;
use App\Models\NominationPayment;
use App\Models\NominationStatusHistory;
use App\Models\PaymentReceipt;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Notifications\Nominations\NominationSubmitted;
use App\Notifications\Payments\PaymentFailed;
use App\Notifications\Payments\PaymentSucceeded;
use App\Services\Admin\AdminActionDenied;
use App\Services\Admin\AssignmentService;
use App\Services\Approvals\ApprovalService;
use App\Services\Elections\ElectionService;
use App\Services\Elections\PublishElectionAction;
use App\Services\Payments\PaymentDenied;
use App\Services\Payments\PaymentService;
use App\Services\Payments\RefundService;
use App\Support\Elections\NominationFee;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ApprovesMembers;
use Tests\Concerns\BuildsApplications;
use Tests\Concerns\BuildsElections;
use Tests\Concerns\CreatesAdmins;
use Tests\Concerns\FakesRazorpay;
use Tests\TestCase;

/**
 * Roadmap Phase 14: nomination fee per election or post, payment flow, zero
 * fee, Nomination ID after payment (SRS §9.2, §9.3).
 */
class NominationFeeTest extends TestCase
{
    use ApprovesMembers, BuildsApplications, BuildsElections, CreatesAdmins, FakesRazorpay, RefreshDatabase {
        BuildsElections::asAdmin insteadof ApprovesMembers;
    }

    private User $admin;

    private Election $election;

    private ElectionPosition $president;

    private ElectionPosition $secretary;

    private Member $member;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        Notification::fake();
        $this->seedRbac();
        $this->createMasterOptions();
        $this->fakeRazorpay();
        $this->admin = $this->superAdmin();
        $this->travelTo(CarbonImmutable::parse('2027-01-15 06:00:00', 'UTC'));
        $this->election = $this->inStatus($this->draftElection(['nomination_fee' => '500.00']), ElectionStatus::NominationOpen);
        [$this->president, $this->secretary] = $this->election->positions()->orderBy('id')->get()->all();
        $this->president->forceFill(['nomination_fee' => '1000.00'])->save();
        $this->member = $this->approvedMember($this->admin);
        Notification::fake();
    }

    private function nominate(?ElectionPosition $post = null): TestResponse
    {
        return $this->asMember($this->member)->post('/member/nominations', [
            'election_id' => $this->election->id, 'election_position_id' => ($post ?? $this->president)->id, 'manifesto' => '<p>Goals</p>', 'candidate_introduction' => 'Teacher',
            'documents' => [$this->identityPdf()],
            // The browser has no say.
            'amount' => '1', 'fee' => '1', 'fee_amount' => '1.00', 'nomination_fee' => '0',
        ]);
    }

    private function capture(PaymentTransaction $tx, ?int $paise = null): void
    {
        $this->postWebhook($this->paymentEvent('payment.captured', $this->gatewayPayment($tx->gateway_order_id, 'captured', $paise ?? 100000)))->assertOk();
    }

    /**
     * @return list<string>
     */
    private function flags(PaymentTransaction $tx): array
    {
        return array_column($tx->fresh()->metadata['flags'] ?? [], 'reason');
    }

    // ---- Configuration ------------------------------------------------------------

    public function test_fee_of_the_post_or_else_of_the_election(): void
    {
        $this->assertSame('1000.00', NominationFee::for($this->election, $this->president));
        $this->assertSame('500.00', NominationFee::for($this->election, $this->secretary));
        $this->president->nomination_fee = '0.00';
        $this->assertSame('0.00', NominationFee::for($this->election, $this->president), 'A post can be free although the election has a fee.');
        $this->election->nomination_fee = null;
        $this->assertNull(NominationFee::for($this->election, $this->secretary), 'Not decided is not the same as free.');
    }

    public function test_administrators_set_fees_in_a_draft(): void
    {
        $draft = $this->draftElection(['nomination_fee' => null]);
        [$a, $b] = $draft->positions()->orderBy('id')->get()->all();
        $this->asAdmin($this->admin)->put("/admin/elections/{$draft->id}/fees", ['fee' => '500', 'posts' => [$a->id => '1000.50', $b->id => '']])->assertSessionHas('status', __('nominations.fees.saved'));

        $this->assertSame(['500.00', '1000.50', null], [$draft->fresh()->nomination_fee, $a->fresh()->nomination_fee, $b->fresh()->nomination_fee]);
        $log = AdminActivityLog::query()->where('action', 'election.fees_updated')->sole();
        $this->assertSame([null, '500.00', $draft->id], [$log->old_value['election'], $log->new_value['election'], $log->election_id]);
        $this->assertCount(2, $log->new_value, 'Only what changed.');

        foreach (['-1', '1.234', 'abc', '1e3', '99999999999.00'] as $bad) {
            $this->put("/admin/elections/{$draft->id}/fees", ['fee' => $bad])->assertSessionHasErrors('fee');
            $this->put("/admin/elections/{$draft->id}/fees", ['fee' => '1', 'posts' => [$a->id => $bad]])->assertSessionHasErrors('posts.'.$a->id);
        }
        // A post of another election.
        $this->put("/admin/elections/{$draft->id}/fees", ['fee' => '1', 'posts' => [$this->president->id => '5']])->assertSessionHas('error', __('elections.errors.position_unavailable'));
        $this->assertSame(['500.00', '1000.00'], [$draft->fresh()->nomination_fee, $this->president->fresh()->nomination_fee], 'All or nothing.');
    }

    public function test_fees_are_locked_from_publication(): void
    {
        foreach (array_slice(ElectionStatus::cases(), 1) as $status) {
            $this->inStatus($this->election, $status);
            $this->asAdmin($this->admin)->put("/admin/elections/{$this->election->id}/fees", ['fee' => '1'])->assertSessionHas('error', __('elections.errors.locked'));
            $this->get("/admin/elections/{$this->election->id}")->assertOk()->assertDontSee(route('admin.elections.fees', $this->election));
        }
        $this->assertSame('500.00', $this->election->fresh()->nomination_fee);

        $this->expectExceptionObject(new AdminActionDenied('elections.errors.locked'));
        app(ElectionService::class)->setFees($this->election, '1', [], $this->admin);
    }

    public function test_fees_need_permission_and_scope(): void
    {
        $draft = $this->draftElection();
        $officer = $this->electionOfficer();
        foreach ([$officer, $this->verificationOfficer()] as $user) {
            $this->asAdmin($user)->put("/admin/elections/{$draft->id}/fees", ['fee' => '9'])->assertForbidden();
        }
        app(AssignmentService::class)->assignElectionOfficer($draft, $officer, $this->admin);
        $this->asAdmin($officer)->put("/admin/elections/{$draft->id}/fees", ['fee' => '9'])->assertSessionHas('status');
        $this->assertSame('9.00', $draft->fresh()->nomination_fee);
    }

    public function test_publication_needs_decided_fees_and_the_checker_sees_them(): void
    {
        $this->travelTo('2026-12-20');
        $draft = $this->draftElection(['nomination_fee' => null]);
        $this->assertSame(['elections.blockers.fee_undecided'], array_values(array_unique(array_column(ElectionService::publishBlockers($draft), 'key'))));
        $draft->positions()->get()->each(fn (ElectionPosition $contest) => $contest->forceFill(['nomination_fee' => '750.00'])->save());
        $this->assertSame([], ElectionService::publishBlockers($draft->fresh()));

        $checker = $this->superAdmin();
        $request = app(ApprovalService::class)->submit(PublishElectionAction::KEY, $draft->fresh(), [], 'x', $this->admin);
        $this->asAdmin($checker)->get("/admin/approvals/{$request->id}")->assertOk()->assertSee('750.00');

        // A changed fee makes the request invalid.
        $draft->positions()->first()->forceFill(['nomination_fee' => '1.00'])->save();
        try {
            app(ApprovalService::class)->approve($request, $checker, 'OK');
            $this->fail('Stale.');
        } catch (AdminActionDenied $e) {
            $this->assertSame('approvals.errors.stale', $e->messageKey);
        }
    }

    public function test_an_undecided_fee_never_means_free(): void
    {
        $this->election->forceFill(['nomination_fee' => null])->save();
        $this->nominate($this->secretary)->assertSessionHas('error', __('nominations.errors.fee_undecided'));
        $this->asMember($this->member)->get('/member/nominations/create')->assertOk()->assertDontSee('Secretary post');
        $this->assertSame(0, Nomination::query()->count());
    }

    // ---- Payment flow ----------------------------------------------------------------

    public function test_fee_payment_then_nomination_id(): void
    {
        $this->asMember($this->member)->get('/member/nominations/create')->assertOk()->assertSee('1,000.00');
        $response = $this->nominate();
        $nomination = Nomination::query()->sole();
        $tx = PaymentTransaction::query()->sole();
        $response->assertRedirect(route('member.payments.checkout', $tx));

        $this->assertSame([NominationStatus::PaymentPending, null, null, '1000.00'], [$nomination->status, $nomination->nomination_id, $nomination->submitted_at, $nomination->fee_amount]);
        $this->assertSame(['1000.00', 'nomination_fee', 'nomination', $nomination->id], [$tx->amount, $tx->purpose, $tx->payable_type, $tx->payable_id]);
        Notification::assertNotSentTo($this->member->user, NominationSubmitted::class);
        $this->get("/member/nominations/{$nomination->id}")->assertOk()->assertSee(__('nominations.continue_payment'))->assertSee(NominationStatus::PaymentPending->label());

        $payment = $this->gatewayPayment($tx->gateway_order_id, 'captured', 100000);
        $this->post(route('member.payments.callback', $tx), ['razorpay_payment_id' => $payment['id'], 'razorpay_order_id' => $tx->gateway_order_id, 'razorpay_signature' => $this->checkoutSignature($tx->gateway_order_id, $payment['id'])])
            ->assertRedirect(route('member.nominations.index'))->assertSessionHas('status', __('payments.messages.paid'));

        $nomination->refresh();
        $this->assertSame(NominationStatus::Submitted, $nomination->status);
        $this->assertMatchesRegularExpression('/^NOM-[0-9A-Z]{10}$/', $nomination->nomination_id);
        $this->assertNotNull($nomination->submitted_at);
        $this->assertSame([$nomination->id, $tx->id, '1000.00'], array_values(NominationPayment::query()->sole()->only(['nomination_id', 'payment_transaction_id', 'amount'])));
        $this->assertSame(['payment_pending', 'submitted'], NominationStatusHistory::query()->orderBy('id')->get()->map(fn ($h) => $h->to_status->value)->all());
        $this->assertSame(['Asha Kumari Verma', 'nomination_fee'], array_values(PaymentReceipt::query()->sole()->only(['payer_name', 'purpose'])));
        Notification::assertSentToTimes($this->member->user, NominationSubmitted::class, 1);
        Notification::assertSentTo($this->member->user, PaymentSucceeded::class);

        // The same capture again changes nothing.
        $number = $nomination->nomination_id;
        $this->postWebhook($this->paymentEvent('payment.captured', $payment));
        $this->assertSame([$number, 1], [$nomination->fresh()->nomination_id, NominationPayment::query()->count()]);
    }

    public function test_zero_fee_posts_need_no_payment(): void
    {
        $this->president->forceFill(['nomination_fee' => '0.00'])->save();
        $this->nominate();
        $this->assertSame(NominationStatus::Submitted, Nomination::query()->sole()->status);
        $this->assertSame(0, PaymentTransaction::query()->count());
    }

    public function test_the_fee_is_fixed_at_submission(): void
    {
        $this->nominate();
        $nomination = Nomination::query()->sole();
        $this->president->forceFill(['nomination_fee' => '5.00'])->save();
        $this->travel(2)->hours();
        $this->artisan('eams:payments:reconcile');
        $this->asMember($this->member)->post("/member/nominations/{$nomination->id}/pay")->assertRedirect();
        $this->assertSame('1000.00', PaymentTransaction::query()->latest('id')->first()->amount);
    }

    public function test_an_unfinished_payment_is_continued_and_a_failed_one_repeated(): void
    {
        $this->nominate();
        $nomination = Nomination::query()->sole();
        $first = PaymentTransaction::query()->sole();
        $this->post("/member/nominations/{$nomination->id}/pay")->assertRedirect(route('member.payments.checkout', $first));
        $this->assertSame(1, PaymentTransaction::query()->count());

        $this->postWebhook($this->paymentEvent('payment.failed', $this->gatewayPayment($first->gateway_order_id, 'failed', 100000)));
        Notification::assertSentTo($this->member->user, PaymentFailed::class, fn (PaymentFailed $n) => str_contains($n->toMail($this->member->user)->actionUrl, '/member/nominations'));
        $this->assertSame(NominationStatus::PaymentPending, $nomination->fresh()->status);

        $this->asMember($this->member)->post("/member/nominations/{$nomination->id}/pay")->assertRedirect();
        $second = PaymentTransaction::query()->latest('id')->first();
        $this->capture($second);
        $this->assertSame(NominationStatus::Submitted, $nomination->fresh()->status);
    }

    public function test_a_wrong_amount_never_submits(): void
    {
        $this->nominate();
        $tx = PaymentTransaction::query()->sole();
        $this->capture($tx, 100);
        $this->assertSame(NominationStatus::PaymentPending, Nomination::query()->sole()->status);
        $this->assertContains('amount_mismatch', $this->flags($tx));
    }

    public function test_payment_only_inside_the_window_and_only_by_an_eligible_owner(): void
    {
        $this->nominate();
        $nomination = Nomination::query()->sole();
        $service = app(PaymentService::class);
        $deny = function (string $key, User $user) use ($service, $nomination): void {
            try {
                $service->startNominationPayment($nomination->fresh(), $user);
                $this->fail("Expected {$key}.");
            } catch (PaymentDenied $e) {
                $this->assertSame($key, $e->messageKey);
            }
        };

        $deny('payments.errors.not_yours', $this->applicant());
        $this->member->forceFill(['status' => MembershipStatus::Suspended])->save();
        $deny('nominations.errors.not_eligible', $this->member->user);
        $this->member->forceFill(['status' => MembershipStatus::Approved])->save();
        $this->travelTo($this->election->nomination_ends_at);
        $deny('nominations.errors.not_open', $this->member->user);
        $this->asMember($this->member)->get("/member/nominations/{$nomination->id}")->assertOk()->assertSee(__('nominations.payment_missed'))->assertDontSee(route('member.nominations.pay', $nomination));
        $this->post("/member/nominations/{$nomination->id}/pay")->assertSessionHas('error', __('nominations.errors.not_open'));

        $nomination->forceFill(['status' => NominationStatus::Submitted])->save();
        $deny('nominations.errors.not_payable', $this->member->user);
    }

    // ---- Money that cannot be applied -----------------------------------------------------

    public function test_a_payment_made_in_time_counts_although_the_window_closed_a_moment_later(): void
    {
        $this->travelTo($this->election->nomination_ends_at->subMinutes(2));
        $this->nominate();
        $tx = PaymentTransaction::query()->sole();
        $this->travelTo($this->election->nomination_ends_at->addMinutes(3));
        $this->capture($tx);
        $this->assertSame(NominationStatus::Submitted, Nomination::query()->sole()->status);
        $this->assertSame([], $this->flags($tx));
    }

    public function test_a_late_payment_after_the_window_is_recorded_and_flagged(): void
    {
        $this->travelTo($this->election->nomination_ends_at->subMinutes(2));
        $this->nominate();
        $tx = PaymentTransaction::query()->sole();
        $this->travelTo($this->election->nomination_ends_at->addHours(5));
        $this->artisan('eams:payments:reconcile');
        $this->capture($tx);

        $nomination = Nomination::query()->sole();
        $this->assertSame([NominationStatus::PaymentPending, null], [$nomination->status, $nomination->nomination_id]);
        $this->assertSame(PaymentStatus::Paid, $tx->fresh()->status, 'The money was received, so it is recorded.');
        $this->assertContains('nomination_closed', $this->flags($tx));
        $this->assertTrue($tx->fresh()->metadata['review_required']);
        $this->assertSame(0, NominationPayment::query()->count());
        Notification::assertNotSentTo($this->member->user, NominationSubmitted::class);
    }

    public function test_a_late_payment_inside_the_window_still_counts(): void
    {
        $this->nominate();
        $tx = PaymentTransaction::query()->sole();
        $this->travel(3)->hours();
        $this->artisan('eams:payments:reconcile');
        $this->assertSame(PaymentStatus::Expired, $tx->fresh()->status);
        $this->capture($tx);
        $this->assertSame(NominationStatus::Submitted, Nomination::query()->sole()->status);
    }

    public function test_a_member_suspended_meanwhile_is_not_nominated(): void
    {
        $this->nominate();
        $tx = PaymentTransaction::query()->sole();
        $this->member->forceFill(['status' => MembershipStatus::Suspended])->save();
        $this->capture($tx);

        $this->assertSame(NominationStatus::PaymentPending, Nomination::query()->sole()->status);
        $this->assertContains('member_not_eligible', $this->flags($tx));

        // Approved again: the received money waits for review, no second charge ...
        $this->member->forceFill(['status' => MembershipStatus::Approved])->save();
        $this->asMember($this->member)->post('/member/nominations/'.Nomination::query()->sole()->id.'/pay')->assertSessionHas('error', __('payments.errors.in_review'));
        // ... until its refund is recorded.
        app(RefundService::class)->record($tx->fresh(), '1000.00', 'Not applied', null, $this->admin);
        $this->post('/member/nominations/'.Nomination::query()->sole()->id.'/pay')->assertRedirect();
        $this->capture($again = PaymentTransaction::query()->latest('id')->first());
        $this->assertSame(NominationStatus::Submitted, Nomination::query()->sole()->status);
        $this->assertNotContains('duplicate_capture', $this->flags($again));
    }

    public function test_paid_twice_is_flagged_and_applied_once(): void
    {
        $this->nominate();
        $nomination = Nomination::query()->sole();
        $first = PaymentTransaction::query()->sole();
        $this->travel(2)->hours();
        $this->artisan('eams:payments:reconcile');
        $this->asMember($this->member)->post("/member/nominations/{$nomination->id}/pay");
        $second = PaymentTransaction::query()->latest('id')->first();

        $this->capture($second);
        $number = $nomination->fresh()->nomination_id;
        $this->capture($first);
        $this->assertSame([$number, 1], [$nomination->fresh()->nomination_id, NominationPayment::query()->count()]);
        $this->assertContains('duplicate_capture', $this->flags($first));
        Notification::assertSentToTimes($this->member->user, NominationSubmitted::class, 1);
    }

    public function test_without_a_gateway_a_fee_cannot_be_skipped(): void
    {
        config(['payments.razorpay.key_id' => null, 'payments.razorpay.key_secret' => null]);
        $this->nominate()->assertSessionHas('error', __('payments.errors.unavailable'));
        $nomination = Nomination::query()->sole();
        $this->assertSame([NominationStatus::PaymentPending, null], [$nomination->status, $nomination->nomination_id]);
        $this->get("/member/nominations/{$nomination->id}")->assertOk()->assertSee(__('payments.member.unavailable'));
    }
}
