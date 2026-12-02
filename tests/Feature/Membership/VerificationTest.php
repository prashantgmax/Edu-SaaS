<?php

namespace Tests\Feature\Membership;

use App\Enums\MembershipStatus;
use App\Models\AdminActivityLog;
use App\Models\AdminAssignment;
use App\Models\CommunicationConsent;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\MemberMembership;
use App\Models\MembershipPayment;
use App\Models\MembershipPlan;
use App\Models\MembershipStatusHistory;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Notifications\Membership\MembershipDecision;
use App\Services\Membership\MembershipApplicationService;
use App\Services\Membership\VerificationService;
use App\Services\Payments\PaymentService;
use App\Services\Payments\RefundService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsApplications;
use Tests\Concerns\CreatesAdmins;
use Tests\Concerns\FakesRazorpay;
use Tests\TestCase;

/**
 * Roadmap Phase 8: approve, reject with reason, unassigned officer and
 * unauthorized roles blocked, document access, notification, history, audit.
 */
class VerificationTest extends TestCase
{
    use BuildsApplications, CreatesAdmins, FakesRazorpay, RefreshDatabase;

    private User $admin;

    private User $officer;

    private MembershipPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        Notification::fake();
        $this->seedRbac();
        $this->createMasterOptions();
        $this->admin = $this->superAdmin(['name' => 'Chief Admin']);
        $this->officer = $this->verificationOfficer(['name' => 'Verifier One']);
        $this->plan = MembershipPlan::factory()->free()->create(['validity_months' => 12]);
    }

    private function submitted(?MembershipPlan $plan = null): Member
    {
        $user = $this->applicant();
        $member = $this->completeDraft($user, $plan ?? $this->plan);

        return app(MembershipApplicationService::class)->submit($member, $user)->fresh();
    }

    private function actAs(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'admin');
    }

    private function assignTo(Member $member, User $officer): void
    {
        app(VerificationService::class)->assign($member, $officer, $this->admin);
    }

    private function verifyDocuments(Member $member, User $by): void
    {
        foreach ([MemberDocument::TYPE_PROFILE_PHOTO, MemberDocument::TYPE_IDENTITY_PROOF] as $type) {
            $this->actAs($by)->post("/admin/verification/{$member->id}/documents/{$member->currentDocument($type)->id}/review", ['verified' => '1'])
                ->assertSessionHas('status', __('verification.document_saved'));
        }
    }

    public function test_assigned_officer_verifies_documents_and_approves(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-31 20:00:00', 'UTC')); // 1 January in India
        $member = $this->submitted();

        $this->actAs($this->admin)->post("/admin/verification/{$member->id}/assign", ['user_id' => $this->officer->id])
            ->assertSessionHas('status', __('verification.assigned'));
        $this->assertSame(MembershipStatus::PendingVerification, $member->fresh()->status);

        $this->actAs($this->officer)->get('/admin/verification')->assertOk()->assertSee($member->registration_reference);
        $this->get("/admin/verification/{$member->id}")->assertOk()
            ->assertSee('Asha Kumari Verma')->assertSee('Government Higher Secondary School')
            ->assertSee(__('verification.blockers.identity_proof_not_verified'));

        // SRS §4.2: verify first, then approve.
        $this->post("/admin/verification/{$member->id}/approve")->assertSessionHas('error', __('verification.blockers.profile_photo_not_verified'));
        $this->verifyDocuments($member, $this->officer);
        $this->post("/admin/verification/{$member->id}/approve")
            ->assertRedirect(route('admin.verification.index'))->assertSessionHas('status', __('verification.approved'));

        $member->refresh();
        $this->assertSame(MembershipStatus::Approved, $member->status);
        $this->assertSame('MEM-000001', $member->membership_id);
        $this->assertNotNull($member->approved_at);

        $membership = MemberMembership::query()->sole();
        $this->assertSame('2027-01-01', $membership->starts_on->toDateString());
        $this->assertSame('2027-12-31', $membership->expires_on->toDateString());
        $this->assertSame('initial', $membership->period_type);
        $this->assertSame($this->plan->code, $membership->plan_code);
        $this->assertSame('0.00', $membership->registration_fee);
        $this->assertSame($this->officer->id, $membership->approved_by_user_id);

        $history = MembershipStatusHistory::query()->where('member_id', $member->id)->orderBy('id')->pluck('to_status')->map->value->all();
        $this->assertSame(['draft', 'submitted', 'pending_verification', 'approved'], $history);

        $log = AdminActivityLog::query()->where('action', 'member.approved')->sole();
        $this->assertSame($this->officer->id, $log->actor_user_id);
        $this->assertSame('MEM-000001', $log->new_value['membership_id']);
        $this->assertSame(2, AdminActivityLog::query()->where('action', 'member.document_reviewed')->count());
        $this->assertSame(1, AdminActivityLog::query()->where('action', 'member.verification_started')->count());

        Notification::assertSentTo($member->user, MembershipDecision::class);
        $this->app['auth']->forgetGuards();
        $this->actingAs($member->user, 'web')->get('/member/application')->assertSee('MEM-000001')->assertSee('31-12-2027');
    }

    public function test_reject_needs_a_reason_which_the_applicant_sees(): void
    {
        $member = $this->submitted();
        $this->assignTo($member, $this->officer);

        $this->actAs($this->officer)->post("/admin/verification/{$member->id}/reject", ['reason' => '  '])->assertSessionHasErrors('reason');
        $this->assertSame(MembershipStatus::PendingVerification, $member->fresh()->status);

        $this->post("/admin/verification/{$member->id}/reject", ['reason' => 'Identity proof is not readable'])
            ->assertSessionHas('status', __('verification.rejected'));

        $member->refresh();
        $this->assertSame(MembershipStatus::Rejected, $member->status);
        $this->assertNull($member->membership_id);
        $this->assertSame(0, MemberMembership::query()->count());
        $this->assertSame('Identity proof is not readable', MembershipStatusHistory::query()->where('to_status', MembershipStatus::Rejected)->sole()->reason);
        $this->assertSame('Identity proof is not readable', AdminActivityLog::query()->where('action', 'member.rejected')->sole()->reason);
        Notification::assertSentTo($member->user, MembershipDecision::class, fn (MembershipDecision $n) => $n->reason === 'Identity proof is not readable');

        $this->app['auth']->forgetGuards();
        $this->actingAs($member->user, 'web')->get('/member/application')->assertSee('Identity proof is not readable');

        // BD-06: a rejected application stays rejected.
        $this->actAs($this->admin)->post("/admin/verification/{$member->id}/approve")->assertSessionHas('error', __('verification.errors.not_open'));
        $this->assertSame(MembershipStatus::Rejected, $member->fresh()->status);
    }

    public function test_unassigned_officer_is_blocked_everywhere(): void
    {
        $member = $this->submitted();
        $this->assignTo($member, $this->officer);
        $other = $this->verificationOfficer();
        $document = $member->currentDocument(MemberDocument::TYPE_IDENTITY_PROOF);

        $this->actAs($other)->get('/admin/verification')->assertOk()->assertDontSee($member->registration_reference);
        $this->get('/admin/verification?q='.$member->registration_reference)->assertDontSee('/admin/verification/'.$member->id);
        $this->get("/admin/verification/{$member->id}")->assertForbidden();
        $this->get("/admin/members/{$member->id}/documents/{$document->id}")->assertForbidden();
        $this->post("/admin/verification/{$member->id}/start")->assertForbidden();
        $this->post("/admin/verification/{$member->id}/documents/{$document->id}/review", ['verified' => '1'])->assertForbidden();
        $this->post("/admin/verification/{$member->id}/approve")->assertForbidden();
        $this->post("/admin/verification/{$member->id}/reject", ['reason' => 'x'])->assertForbidden();
        $this->post("/admin/verification/{$member->id}/assign", ['user_id' => $other->id])->assertForbidden();

        $this->assertSame(MembershipStatus::PendingVerification, $member->fresh()->status);
        $this->assertSame('pending', $document->fresh()->review_status);
    }

    public function test_unauthorized_roles_are_blocked_and_officers_cannot_assign(): void
    {
        $member = $this->submitted();

        $this->actAs($this->electionOfficer());
        $this->get('/admin/verification')->assertForbidden();
        $this->get("/admin/verification/{$member->id}")->assertForbidden();
        $this->post("/admin/verification/{$member->id}/approve")->assertForbidden();

        // Even on their own task, an officer cannot hand out work.
        $this->assignTo($member, $this->officer);
        $this->actAs($this->officer)->post("/admin/verification/{$member->id}/assign", ['user_id' => $this->verificationOfficer()->id])->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->actingAs($member->user, 'web')->get('/admin/verification')->assertRedirect(route('admin.login'));
    }

    public function test_drafts_are_private_and_access_ends_with_the_decision(): void
    {
        $user = $this->applicant();
        $draft = $this->completeDraft($user, $this->plan);
        $document = $draft->currentDocument(MemberDocument::TYPE_IDENTITY_PROOF);

        $this->actAs($this->admin)->get("/admin/verification/{$draft->id}")->assertNotFound();
        $this->get("/admin/members/{$draft->id}/documents/{$document->id}")->assertForbidden();
        $this->get('/admin/verification')->assertDontSee('/admin/verification/'.$draft->id.'"', false);
        $this->post("/admin/verification/{$draft->id}/assign", ['user_id' => $this->officer->id])->assertSessionHas('error', __('verification.errors.not_open'));
        $this->assertSame(0, AdminAssignment::query()->count());

        $member = app(MembershipApplicationService::class)->submit($draft, $user);
        $this->assignTo($member, $this->officer);
        $this->actAs($this->officer)->get("/admin/members/{$member->id}/documents/{$document->id}")->assertOk();

        $this->post("/admin/verification/{$member->id}/reject", ['reason' => 'Not eligible']);
        $this->get("/admin/members/{$member->id}/documents/{$document->id}")->assertForbidden();
        $this->get("/admin/verification/{$member->id}")->assertForbidden();
        $this->assertNotNull(AdminAssignment::query()->sole()->revoked_at);
    }

    public function test_documents_not_accepted_block_approval_and_replaced_documents_cannot_be_reviewed(): void
    {
        $member = $this->submitted();
        $this->assignTo($member, $this->officer);
        $identity = $member->currentDocument(MemberDocument::TYPE_IDENTITY_PROOF);
        $this->verifyDocuments($member, $this->officer);

        $this->post("/admin/verification/{$member->id}/documents/{$identity->id}/review", ['verified' => '0', 'note' => 'Blurred']);
        $this->assertSame('not_accepted', $identity->fresh()->review_status);
        $this->assertSame('Blurred', $identity->fresh()->review_note);
        $this->post("/admin/verification/{$member->id}/approve")->assertSessionHas('error', __('verification.blockers.identity_proof_not_verified'));

        $identity->forceFill(['is_current' => false])->save();
        $this->post("/admin/verification/{$member->id}/documents/{$identity->id}/review", ['verified' => '1'])
            ->assertSessionHas('error', __('verification.errors.document_not_current'));

        $foreign = $this->submitted()->currentDocument(MemberDocument::TYPE_PROFILE_PHOTO);
        $this->post("/admin/verification/{$member->id}/documents/{$foreign->id}/review", ['verified' => '1'])->assertNotFound();
    }

    public function test_verification_must_be_started_before_a_decision(): void
    {
        $member = $this->submitted();
        $this->actAs($this->admin);

        $this->post("/admin/verification/{$member->id}/approve")->assertSessionHas('error', __('verification.blockers.not_pending'));
        $this->post("/admin/verification/{$member->id}/reject", ['reason' => 'x'])->assertSessionHas('error', __('verification.blockers.not_pending'));

        $this->post("/admin/verification/{$member->id}/start")->assertSessionHas('status', __('verification.started'));
        $this->assertSame(MembershipStatus::PendingVerification, $member->fresh()->status);
    }

    public function test_fee_is_judged_as_it_stood_at_submission_and_snapshotted(): void
    {
        $this->fakeRazorpay();
        $paidPlan = MembershipPlan::factory()->create(['registration_fee' => '500.00', 'validity_months' => null]);
        $user = $this->applicant();
        $draft = $this->completeDraft($user, $paidPlan);
        $tx = app(PaymentService::class)->startRegistrationPayment($draft, $user);
        $this->postWebhook($this->paymentEvent('payment.captured', $this->gatewayPayment($tx->gateway_order_id, 'captured', 50000)))->assertOk();
        $member = $draft->fresh();
        $free = $this->submitted();

        // Both plans are edited after submission.
        $paidPlan->forceFill(['registration_fee' => '900.00'])->save();
        $this->plan->forceFill(['registration_fee' => '300.00'])->save();

        foreach ([[$member, '500.00'], [$free, '0.00']] as [$application, $fee]) {
            $this->assignTo($application, $this->officer);
            $this->verifyDocuments($application, $this->officer);
            $this->actAs($this->officer)->post("/admin/verification/{$application->id}/approve")->assertSessionHas('status', __('verification.approved'));
            $this->assertSame($fee, MemberMembership::query()->where('member_id', $application->id)->sole()->registration_fee);
        }

        $membership = MemberMembership::query()->where('member_id', $member->id)->sole();
        $this->assertNull($membership->expires_on, 'No validity defined → no expiry date (C-12).');
        $this->assertSame($membership->id, MembershipPayment::query()->where('payment_transaction_id', $tx->id)->sole()->member_membership_id);
    }

    public function test_a_refunded_fee_blocks_approval(): void
    {
        $this->fakeRazorpay();
        $user = $this->applicant();
        $draft = $this->completeDraft($user, MembershipPlan::factory()->create(['registration_fee' => '500.00']));
        $tx = app(PaymentService::class)->startRegistrationPayment($draft, $user);
        $this->postWebhook($this->paymentEvent('payment.captured', $this->gatewayPayment($tx->gateway_order_id, 'captured', 50000)));
        $member = $draft->fresh();
        $this->assignTo($member, $this->officer);
        $this->verifyDocuments($member, $this->officer);

        app(RefundService::class)->record(PaymentTransaction::query()->sole(), '500', 'Refunded in the dashboard', null, $this->admin);

        $this->actAs($this->officer)->post("/admin/verification/{$member->id}/approve")->assertSessionHas('error', __('verification.blockers.fee_not_confirmed'));
        $this->assertSame(MembershipStatus::PendingVerification, $member->fresh()->status);
    }

    public function test_expiry_is_the_last_valid_day(): void
    {
        $expiry = fn (string $start, ?int $months) => VerificationService::expiryDate(CarbonImmutable::parse($start), $months)?->toDateString();

        $this->assertSame('2027-01-09', $expiry('2026-01-10', 12));
        $this->assertSame('2026-02-27', $expiry('2026-01-31', 1)); // no overflow into March
        $this->assertNull($expiry('2026-01-10', null));
    }

    public function test_decision_notification_channels_and_queueing(): void
    {
        $member = $this->submitted();
        $notification = new MembershipDecision($member);

        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertSame(['mail'], $notification->via($member->user));

        // Consent and a template are not enough while no real WhatsApp driver exists (BD-34).
        config(['eams.membership.decision_whatsapp_template' => 'membership_decision']);
        (new CommunicationConsent)->forceFill(['user_id' => $member->user_id, 'channel' => 'whatsapp', 'status' => CommunicationConsent::OPTED_IN, 'source' => 'registration_form', 'consented_at' => now()])->save();
        $this->assertSame(['mail'], $notification->via($member->user));

        foreach (['en', 'hi'] as $locale) {
            app()->setLocale($locale);
            $mail = (new MembershipDecision($member->forceFill(['status' => MembershipStatus::Rejected]), 'Reason text'))->toMail($member->user)->render();
            $this->assertStringContainsString('Reason text', (string) $mail);
        }
    }

    public function test_queue_search_status_filter_and_hindi(): void
    {
        $a = $this->submitted();
        $b = $this->submitted();
        $this->assignTo($b, $this->officer);
        $this->actAs($this->admin);

        $this->get('/admin/verification?status=submitted')->assertSee($a->registration_reference)->assertDontSee($b->registration_reference);
        $this->get('/admin/verification?status=pending_verification')->assertSee($b->registration_reference)->assertSee('Verifier One');
        $this->get('/admin/verification?q='.urlencode($a->user->email))->assertSee($a->registration_reference)->assertDontSee($b->registration_reference);
        $this->get('/admin/verification?q=%25')->assertDontSee($a->registration_reference); // wildcards are literal
        $this->get('/admin/verification?status=approved')->assertSessionHasErrors('status');

        $this->admin->forceFill(['locale' => 'hi'])->save();
        $this->actAs($this->admin->fresh())->get('/admin/verification')->assertOk()->assertSee('सत्यापन सूची');
        $this->get("/admin/verification/{$a->id}")->assertOk()->assertSee('परीक्षण लिंग');
    }

    public function test_assignment_can_be_removed_by_super_admin(): void
    {
        $member = $this->submitted();
        $this->assignTo($member, $this->officer);
        $assignment = AdminAssignment::query()->sole();

        $this->actAs($this->admin)->delete('/admin/verification/'.$this->submitted()->id."/assign/{$assignment->id}")->assertNotFound();
        $this->delete("/admin/verification/{$member->id}/assign/{$assignment->id}")->assertSessionHas('status', __('verification.unassigned'));

        $this->actAs($this->officer)->get("/admin/verification/{$member->id}")->assertForbidden();
    }
}
