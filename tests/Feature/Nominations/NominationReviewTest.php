<?php

namespace Tests\Feature\Nominations;

use App\Enums\ElectionStatus;
use App\Enums\MembershipStatus;
use App\Enums\NominationStatus;
use App\Enums\PaymentStatus;
use App\Models\AdminActivityLog;
use App\Models\AdminAssignment;
use App\Models\Candidate;
use App\Models\CommunicationConsent;
use App\Models\Election;
use App\Models\ElectionAuditLog;
use App\Models\ElectionPosition;
use App\Models\Member;
use App\Models\Nomination;
use App\Models\NominationPayment;
use App\Models\NominationStatusHistory;
use App\Models\PaymentTransaction;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Notifications\Channels\WhatsAppChannel;
use App\Notifications\Nominations\NominationDecision;
use App\Services\Admin\AdminActionDenied;
use App\Services\Admin\AssignmentService;
use App\Services\Elections\ElectionLifecycle;
use App\Services\Elections\ElectionService;
use App\Services\Nominations\NominationReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsElections;
use Tests\Concerns\BuildsNominations;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Roadmap Phase 15 (SRS §9.2, §9.3): review queue, documents, approve, reject
 * with reason, Scrutiny Date, unassigned officers, notification, audit.
 */
class NominationReviewTest extends TestCase
{
    use BuildsElections, BuildsNominations, CreatesAdmins, RefreshDatabase;

    private User $admin;

    private User $officer;

    private Election $election;

    private ElectionPosition $president;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        Notification::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->seedRbac();
        $this->admin = $this->superAdmin();
        $this->election = $this->inStatus($this->draftElection(['code' => 'NEC-2027', 'name_en' => 'National 2027']), ElectionStatus::Scrutiny);
        $this->president = $this->election->positions()->orderBy('id')->first();
        $this->officer = $this->officerOf($this->election, $this->admin);
        $this->travelTo($this->election->scrutiny_at);
    }

    private function review(): NominationReviewService
    {
        return app(NominationReviewService::class);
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

    private function verifier(?Nomination $nomination = null): User
    {
        $verifier = $this->verificationOfficer();
        if ($nomination !== null) {
            $this->review()->assign($nomination, $verifier, $this->admin);
        }

        return $verifier;
    }

    private function checked(): Nomination
    {
        $nomination = $this->underReview($this->nominationFor($this->president), $this->officer);
        $this->review()->checkDocuments($nomination, true, null, $this->officer);

        return $nomination->fresh();
    }

    // ---- Queue and access -----------------------------------------------------------

    public function test_the_queue_shows_only_what_is_assigned(): void
    {
        $here = $this->nominationFor($this->president, ['snapshot_member_name' => 'Asha Here', 'nomination_id' => 'NOM-AAA1']);
        $second = $this->nominationFor($this->president, ['snapshot_member_name' => 'Bina Second', 'nomination_id' => 'NOM-BBB2']);
        $other = $this->inStatus($this->draftElection(), ElectionStatus::Scrutiny);
        $there = $this->nominationFor($other->positions()->first(), ['snapshot_member_name' => 'Chitra There', 'nomination_id' => 'NOM-CCC3']);
        $verifier = $this->verifier($here);

        $this->asAdmin($this->admin)->get('/admin/nominations')->assertOk()->assertSee('Asha Here')->assertSee('Bina Second')->assertSee('Chitra There');
        $this->asAdmin($this->officer)->get('/admin/nominations')->assertOk()->assertSee('Asha Here')->assertSee('Bina Second')->assertDontSee('Chitra There');
        $this->asAdmin($verifier)->get('/admin/nominations')->assertOk()->assertSee('Asha Here')->assertDontSee('Bina Second')->assertDontSee('Chitra There');
        foreach ([$this->electionOfficer(), $this->verificationOfficer()] as $unassigned) {
            $this->asAdmin($unassigned)->get('/admin/nominations')->assertOk()->assertSee(__('nominations.review.empty'));
        }
        // Filters never widen the scope.
        $this->asAdmin($this->officer)->get('/admin/nominations?election='.$other->id)->assertOk()->assertDontSee('Chitra There');
        $this->get('/admin/nominations?q=NOM-CCC3')->assertOk()->assertDontSee('Chitra There');
        $this->assertNotNull($second);
        $this->assertNotNull($there);
    }

    public function test_search_and_status_filter(): void
    {
        $this->nominationFor($this->president, ['snapshot_member_name' => 'Asha 100% Verma', 'nomination_id' => 'NOM-AAA1', 'snapshot_membership_id' => 'MEM-000007']);
        $this->nominationFor($this->president, ['snapshot_member_name' => 'Bina Rao', 'nomination_id' => 'NOM-BBB2', 'status' => NominationStatus::UnderReview]);
        $this->nominationFor($this->president, ['snapshot_member_name' => 'Chitra Paid-later', 'nomination_id' => null, 'status' => NominationStatus::PaymentPending]);
        $this->nominationFor($this->president, ['snapshot_member_name' => 'Devi Rejected', 'status' => NominationStatus::Rejected]);

        $this->asAdmin($this->officer)->get('/admin/nominations')->assertSee('Asha')->assertSee('Bina')->assertDontSee('Chitra')->assertDontSee('Devi');
        foreach (['100%', 'NOM-AAA1', 'MEM-000007'] as $q) {
            $this->get('/admin/nominations?'.http_build_query(['q' => $q]))->assertSee('Asha')->assertDontSee('Bina');
        }
        $this->get('/admin/nominations?status=payment_pending')->assertSee('Chitra')->assertDontSee('Asha');
        $this->get('/admin/nominations?status=rejected')->assertSee('Devi')->assertDontSee('Asha');
        $this->get('/admin/nominations?status=anything')->assertSessionHasErrors('status');
    }

    public function test_unassigned_officers_are_blocked_everywhere(): void
    {
        $nomination = $this->nominationFor($this->president);
        $document = $this->documentFor($nomination);
        $elsewhere = $this->officerOf($this->inStatus($this->draftElection(), ElectionStatus::Scrutiny), $this->admin);
        $former = $this->officerOf($this->election, $this->admin);
        app(AssignmentService::class)->revoke(AdminAssignment::query()->where('user_id', $former->id)->sole(), $this->admin);

        foreach ([$this->electionOfficer(), $elsewhere, $former, $this->verificationOfficer()] as $user) {
            $this->asAdmin($user);
            foreach (['', '/photo', "/documents/{$document->id}"] as $path) {
                $this->get("/admin/nominations/{$nomination->id}{$path}")->assertForbidden();
            }
            foreach (['start', 'check', 'approve', 'reject', 'assign'] as $action) {
                $this->post("/admin/nominations/{$nomination->id}/{$action}", ['reason' => 'x', 'in_order' => 1, 'user_id' => $user->id])->assertForbidden();
            }
            foreach (["/admin/elections/{$this->election->id}/candidates"] as $path) {
                $this->get($path)->assertForbidden();
            }
            $this->post("/admin/elections/{$this->election->id}/scrutiny/complete")->assertForbidden();
            $this->post("/admin/elections/{$this->election->id}/candidates/publish", ['reason' => 'x'])->assertForbidden();
        }

        $this->app['auth']->forgetGuards();
        $this->actingAs($nomination->member->user, 'web')->get("/admin/nominations/{$nomination->id}")->assertRedirect(route('admin.login'));
        $this->assertSame(NominationStatus::Submitted, $nomination->fresh()->status);
    }

    public function test_a_verification_officer_checks_documents_but_does_not_decide(): void
    {
        $nomination = $this->nominationFor($this->president);
        $document = $this->documentFor($nomination);
        $this->asAdmin($this->verifier($nomination));

        $this->get("/admin/nominations/{$nomination->id}")->assertOk()->assertSee('certificate.pdf')->assertDontSee(route('admin.nominations.approve', $nomination))->assertDontSee(route('admin.nominations.reject', $nomination));
        $this->get("/admin/nominations/{$nomination->id}/documents/{$document->id}")->assertOk();
        $this->post("/admin/nominations/{$nomination->id}/start")->assertSessionHas('status', __('nominations.review.started'));
        $this->post("/admin/nominations/{$nomination->id}/check", ['in_order' => 1, 'note' => 'Original seen'])->assertSessionHas('status', __('nominations.review.checked'));
        foreach (['approve', 'reject', 'assign'] as $action) {
            $this->post("/admin/nominations/{$nomination->id}/{$action}", ['reason' => 'x', 'user_id' => 1])->assertForbidden();
        }
        $this->assertSame(NominationStatus::UnderReview, $nomination->fresh()->status);

        // The Election Officer sees the result of the check and decides.
        $this->asAdmin($this->officer)->get("/admin/nominations/{$nomination->id}")->assertOk()->assertSee('Original seen')->assertSee(__('nominations.review.check_in_order'));
        $this->post("/admin/nominations/{$nomination->id}/approve")->assertSessionHas('status', __('nominations.review.approved'));
    }

    public function test_nobody_decides_their_own_nomination(): void
    {
        $member = Member::factory()->approved()->create(['user_id' => $this->officer->id]);
        $nomination = $this->nominationFor($this->president, [], $member);
        $this->asAdmin($this->officer);
        foreach (['start', 'check', 'approve', 'reject'] as $action) {
            $this->post("/admin/nominations/{$nomination->id}/{$action}", ['reason' => 'x', 'in_order' => 1])->assertForbidden();
        }
        $this->assertSame(NominationStatus::Submitted, $nomination->fresh()->status);
    }

    // ---- Documents ---------------------------------------------------------------------

    public function test_documents_are_streamed_to_reviewers_only_and_every_view_is_recorded(): void
    {
        $nomination = $this->nominationFor($this->president);
        $document = $this->documentFor($nomination);
        $foreign = $this->documentFor($this->nominationFor($this->president));

        $this->asAdmin($this->officer)->get("/admin/nominations/{$nomination->id}/documents/{$document->id}")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $log = AdminActivityLog::query()->where('action', 'nomination.document_viewed')->sole();
        $this->assertSame([$this->officer->id, $this->election->id, $document->id], [$log->actor_user_id, $log->election_id, $log->new_value['document_id']]);
        $this->get("/admin/nominations/{$nomination->id}/documents/{$foreign->id}")->assertNotFound();
        $this->get("/admin/nominations/{$nomination->id}/photo")->assertNotFound();

        // Without the review permission the nomination is visible, its documents are not.
        $role = Role::query()->where('slug', Role::ELECTION_OFFICER)->sole();
        $role->permissions()->detach(Permission::query()->where('slug', 'nominations.review')->value('id'));
        $this->asAdmin($this->officer)->get("/admin/nominations/{$nomination->id}")->assertOk()->assertSee(__('nominations.review.documents_hidden'))->assertDontSee('certificate.pdf');
        $this->get("/admin/nominations/{$nomination->id}/documents/{$document->id}")->assertForbidden();
    }

    public function test_the_page_is_safe_and_shows_what_the_reviewer_needs(): void
    {
        $service = app(ElectionService::class);
        $service->setRule($this->inStatus($this->election, ElectionStatus::Draft), 'candidate_eligibility', ['en' => 'Ten years of service', 'hi' => 'दस वर्ष'], null, $this->admin);
        $this->inStatus($this->election, ElectionStatus::Scrutiny);
        $nomination = $this->nominationFor($this->president, ['manifesto' => '<p>Goals</p><script>evil()</script><img src=x onerror=evil()>', 'candidate_introduction' => '<script>evil2()</script>']);

        $this->asAdmin($this->officer)->get("/admin/nominations/{$nomination->id}")->assertOk()
            ->assertSee('<p>Goals</p>', false)->assertDontSee('evil()', false)->assertSee('&lt;script&gt;evil2()', false)
            ->assertSee('Ten years of service')->assertSee('private@example.test')->assertSee('Test School')->assertSee('Lecturer');
        $this->officer->forceFill(['locale' => 'hi'])->save();
        foreach (["/admin/nominations/{$nomination->id}", '/admin/nominations', "/admin/elections/{$this->election->id}/candidates"] as $path) {
            $this->asAdmin($this->officer)->get($path)->assertOk()->assertDontSee('nominations.review.')->assertDontSee('candidates.final');
        }
        $this->get("/admin/nominations/{$nomination->id}")->assertSee('दस वर्ष');
    }

    // ---- Assignment -----------------------------------------------------------------------

    public function test_only_a_super_admin_hands_nominations_to_verification_officers(): void
    {
        $nomination = $this->nominationFor($this->president);
        $verifier = $this->verificationOfficer();

        $this->asAdmin($this->officer)->post("/admin/nominations/{$nomination->id}/assign", ['user_id' => $verifier->id])->assertForbidden();
        $this->asAdmin($this->admin)->post("/admin/nominations/{$nomination->id}/assign", ['user_id' => $this->officer->id])->assertSessionHas('error', __('admin.errors.verifier_role_required'));
        $this->post("/admin/nominations/{$nomination->id}/assign", ['user_id' => $verifier->id])->assertSessionHas('status', __('nominations.review.assigned'));
        $this->post("/admin/nominations/{$nomination->id}/assign", ['user_id' => $verifier->id])->assertSessionHas('error', __('admin.errors.already_assigned'));
        $this->get("/admin/nominations/{$nomination->id}")->assertOk()->assertSee($verifier->name);
        $this->assertSame(NominationStatus::Submitted, $nomination->fresh()->status, 'Assigning alone starts nothing.');

        $assignment = AdminAssignment::query()->where('assignment_type', AdminAssignment::TYPE_NOMINATION_REVIEW)->sole();
        $this->assertSame([$this->election->id, $nomination->id], [$assignment->election_id, $assignment->subject_id]);
        $other = $this->nominationFor($this->president);
        $this->delete("/admin/nominations/{$other->id}/assign/{$assignment->id}")->assertNotFound();
        $this->delete("/admin/nominations/{$nomination->id}/assign/{$assignment->id}")->assertSessionHas('status');
        $this->asAdmin($verifier)->get("/admin/nominations/{$nomination->id}")->assertForbidden();

        foreach ([NominationStatus::PaymentPending, NominationStatus::Approved, NominationStatus::Rejected, NominationStatus::Withdrawn] as $status) {
            $closed = $this->nominationFor($this->president, ['status' => $status]);
            $this->assertDenied('nominations.review.errors.not_open', fn () => $this->review()->assign($closed, $verifier, $this->admin));
        }
    }

    // ---- Scrutiny Date ----------------------------------------------------------------------

    public function test_nothing_is_reviewed_or_decided_before_the_scrutiny_date(): void
    {
        $nomination = $this->checked();
        $submitted = $this->nominationFor($this->president);
        $this->travelTo($this->election->scrutiny_at->subSecond());
        foreach ([ElectionStatus::NominationOpen, ElectionStatus::NominationClosed, ElectionStatus::Scrutiny] as $status) {
            $this->inStatus($this->election, $status);
            $this->assertDenied('nominations.review.blockers.not_in_scrutiny', fn () => $this->review()->start($submitted, $this->officer));
            $this->assertDenied('nominations.review.blockers.not_in_scrutiny', fn () => $this->review()->checkDocuments($nomination, true, null, $this->officer));
            $this->assertDenied('nominations.review.blockers.not_in_scrutiny', fn () => $this->review()->approve($nomination, $this->officer));
            $this->assertDenied('nominations.review.blockers.not_in_scrutiny', fn () => $this->review()->reject($nomination, 'x', $this->officer));
        }
        $this->asAdmin($this->officer)->get("/admin/nominations/{$submitted->id}")->assertOk()->assertSee(__('nominations.review.before_scrutiny', ['time' => '22-01-2027 10:00 AM']))->assertDontSee(route('admin.nominations.start', $submitted));
        $this->post("/admin/nominations/{$submitted->id}/start")->assertSessionHas('error', __('nominations.review.blockers.not_in_scrutiny'));

        // To the second, and although the scheduler has not run yet.
        $this->inStatus($this->election, ElectionStatus::NominationClosed);
        $this->travelTo($this->election->scrutiny_at);
        $this->review()->start($submitted, $this->officer);
        $this->assertSame(NominationStatus::UnderReview, $submitted->fresh()->status);
    }

    public function test_nothing_is_decided_after_scrutiny_was_completed(): void
    {
        $nomination = $this->checked();
        foreach (array_slice(ElectionStatus::cases(), array_search(ElectionStatus::WithdrawalPeriod, ElectionStatus::cases(), true)) as $status) {
            $this->inStatus($this->election, $status);
            $this->assertFalse(ElectionLifecycle::scrutinyOpen($this->election->fresh()));
            $this->assertDenied('nominations.review.blockers.not_in_scrutiny', fn () => $this->review()->approve($nomination, $this->officer));
            $this->assertDenied('nominations.review.blockers.not_in_scrutiny', fn () => $this->review()->reject($nomination, 'x', $this->officer));
        }
        $this->asAdmin($this->officer)->get("/admin/nominations/{$nomination->id}")->assertOk()->assertSee(__('nominations.review.scrutiny_over'));
        $this->assertFalse(ElectionLifecycle::scrutinyOpen($this->inStatus($this->election, ElectionStatus::Draft)));
    }

    // ---- Approve --------------------------------------------------------------------------------

    public function test_approval_creates_the_candidate_and_informs_the_member(): void
    {
        $nomination = $this->nominationFor($this->president);
        $verifier = $this->verifier($nomination);
        $this->asAdmin($this->officer);
        $this->post("/admin/nominations/{$nomination->id}/start")->assertRedirect(route('admin.nominations.show', $nomination));
        $this->post("/admin/nominations/{$nomination->id}/check", ['in_order' => 1]);
        $this->post("/admin/nominations/{$nomination->id}/approve")->assertRedirect(route('admin.nominations.index', ['election' => $this->election->id]))->assertSessionHas('status', __('nominations.review.approved'));

        $nomination->refresh();
        $this->assertSame([NominationStatus::Approved, $this->officer->id], [$nomination->status, $nomination->decided_by_user_id]);
        $this->assertNotNull($nomination->decided_at);
        $candidate = Candidate::query()->sole();
        $this->assertSame([$this->election->id, $this->president->id, $nomination->member_id, $nomination->id, Candidate::STATUS_APPROVED, null],
            [$candidate->election_id, $candidate->election_position_id, $candidate->member_id, $candidate->nomination_id, $candidate->status, $candidate->published_at]);

        $this->assertSame(['under_review', 'approved'], NominationStatusHistory::query()->where('nomination_id', $nomination->id)->orderBy('id')->get()->map(fn ($h) => $h->to_status->value)->all());
        foreach ([AdminActivityLog::class, ElectionAuditLog::class] as $log) {
            foreach (['nomination.review_started', 'nomination.documents_checked', 'nomination.approved'] as $action) {
                $entry = $log::query()->where('action', $action)->sole();
                $this->assertSame([$this->officer->id, $this->election->id, $nomination->id], [$entry->actor_user_id, $entry->election_id, $entry->subject_id], $action);
            }
            $this->assertSame(['status' => 'under_review'], $log::query()->where('action', 'nomination.approved')->sole()->old_value);
        }
        Notification::assertSentToTimes($nomination->member->user, NominationDecision::class, 1);

        // The reviewing officer's access ended with the decision.
        $this->asAdmin($verifier)->get("/admin/nominations/{$nomination->id}")->assertForbidden();
        $this->asAdmin($this->officer)->get("/admin/nominations/{$nomination->id}")->assertOk();
    }

    public function test_everything_that_stands_in_the_way_of_an_approval(): void
    {
        $submitted = $this->nominationFor($this->president);
        $this->assertDenied('nominations.review.blockers.not_under_review', fn () => $this->review()->approve($submitted, $this->officer));

        $nomination = $this->underReview($submitted, $this->officer);
        $this->assertSame(['nominations.review.blockers.documents_not_checked'], NominationReviewService::approvalBlockers($nomination, $this->election));
        $this->asAdmin($this->officer)->post("/admin/nominations/{$nomination->id}/approve")->assertSessionHas('error', __('nominations.review.blockers.documents_not_checked'));
        // The latest check counts.
        $this->review()->checkDocuments($nomination, true, null, $this->officer);
        $this->review()->checkDocuments($nomination, false, 'Signature missing', $this->officer);
        $this->assertDenied('nominations.review.blockers.documents_not_checked', fn () => $this->review()->approve($nomination, $this->officer));
        $this->review()->checkDocuments($nomination, true, null, $this->officer);
        $this->assertSame([], NominationReviewService::approvalBlockers($nomination, $this->election));
        // A check of another nomination does not count.
        $another = $this->underReview($this->nominationFor($this->president), $this->officer);
        $this->assertDenied('nominations.review.blockers.documents_not_checked', fn () => $this->review()->approve($another, $this->officer));

        foreach ([MembershipStatus::Suspended, MembershipStatus::Expired, MembershipStatus::Rejected] as $status) {
            $nomination->member->forceFill(['status' => $status])->save();
            $this->assertDenied('nominations.review.blockers.member_not_eligible', fn () => $this->review()->approve($nomination, $this->officer));
        }
        $nomination->member->forceFill(['status' => MembershipStatus::Approved])->save();

        $nomination->forceFill(['fee_amount' => '500.00'])->save();
        $this->assertDenied('nominations.review.blockers.fee_not_confirmed', fn () => $this->review()->approve($nomination, $this->officer));
        $tx = (new PaymentTransaction)->forceFill(['reference' => 'PAY-TEST', 'payable_type' => 'nomination', 'payable_id' => $nomination->id, 'purpose' => 'nomination_fee', 'user_id' => $nomination->member->user_id,
            'amount' => '500.00', 'currency' => 'INR', 'status' => PaymentStatus::Refunded, 'gateway' => 'razorpay', 'idempotency_key' => 'x']);
        $tx->save();
        (new NominationPayment)->forceFill(['nomination_id' => $nomination->id, 'payment_transaction_id' => $tx->id, 'amount' => '500.00', 'currency' => 'INR'])->save();
        $this->assertDenied('nominations.review.blockers.fee_not_confirmed', fn () => $this->review()->approve($nomination, $this->officer));
        $tx->forceFill(['status' => PaymentStatus::Paid])->save();
        $this->review()->approve($nomination, $this->officer);
        $this->assertSame(1, Candidate::query()->count());
    }

    public function test_the_document_check_can_be_made_optional(): void
    {
        config(['elections.scrutiny.approval_requires_checked_documents' => false]);
        $this->review()->approve($this->underReview($this->nominationFor($this->president), $this->officer), $this->officer);
        $this->assertSame(1, Candidate::query()->count());
    }

    // ---- Reject -----------------------------------------------------------------------------------

    public function test_a_rejection_needs_a_reason(): void
    {
        $nomination = $this->underReview($this->nominationFor($this->president), $this->officer);
        foreach (['', '   ', null, ['x'], str_repeat('x', 1001)] as $reason) {
            $this->asAdmin($this->officer)->post("/admin/nominations/{$nomination->id}/reject", ['reason' => $reason])->assertSessionHasErrors('reason');
        }
        $this->assertDenied('nominations.review.errors.reason_required', fn () => $this->review()->reject($nomination, " \n ", $this->officer));
        $this->assertSame(NominationStatus::UnderReview, $nomination->fresh()->status);

        // No document check is needed to reject.
        $this->post("/admin/nominations/{$nomination->id}/reject", ['reason' => 'Age proof missing <b>'])->assertSessionHas('status', __('nominations.review.rejected'));
        $nomination->refresh();
        $this->assertSame([NominationStatus::Rejected, 'Age proof missing <b>', $this->officer->id], [$nomination->status, $nomination->rejection_reason, $nomination->decided_by_user_id]);
        $this->assertSame(0, Candidate::query()->count());
        foreach ([AdminActivityLog::class, ElectionAuditLog::class] as $log) {
            $this->assertSame('Age proof missing <b>', $log::query()->where('action', 'nomination.rejected')->sole()->reason);
        }
        Notification::assertSentTo($nomination->member->user, NominationDecision::class, fn (NominationDecision $n) => str_contains(implode(' ', $n->toMail($nomination->member->user)->introLines), 'Age proof missing'));

        // The candidate sees the reason, safely.
        $this->app['auth']->forgetGuards();
        $this->actingAs($nomination->member->user->fresh(), 'web')->get("/member/nominations/{$nomination->id}")->assertOk()
            ->assertSee(__('nominations.rejected_reason'))->assertSee('Age proof missing &lt;b&gt;', false)->assertDontSee(route('member.nominations.withdraw', $nomination));
    }

    public function test_decisions_are_final(): void
    {
        $approved = $this->checked();
        $this->review()->approve($approved, $this->officer);
        $rejected = $this->rejected($this->nominationFor($this->president), $this->officer);
        $withdrawn = $this->nominationFor($this->president, ['status' => NominationStatus::Withdrawn]);
        $unpaid = $this->nominationFor($this->president, ['status' => NominationStatus::PaymentPending]);

        foreach ([$approved, $rejected, $withdrawn, $unpaid] as $nomination) {
            $before = $nomination->fresh()->status;
            $this->assertDenied('nominations.review.errors.not_open', fn () => $this->review()->start($nomination, $this->officer));
            foreach (['approve' => [$this->officer], 'reject' => ['x', $this->officer]] as $action => $arguments) {
                $this->assertDenied('nominations.review.blockers.not_under_review', fn () => $this->review()->{$action}($nomination, ...$arguments));
            }
            $this->assertDenied('nominations.review.blockers.not_under_review', fn () => $this->review()->checkDocuments($nomination, true, null, $this->officer));
            $this->assertSame($before, $nomination->fresh()->status);
        }
        $this->assertSame(1, Candidate::query()->count());
    }

    // ---- Notification ------------------------------------------------------------------------------

    public function test_decision_message_channels_and_language(): void
    {
        $nomination = $this->checked();
        $this->review()->approve($nomination, $this->officer);
        $user = $nomination->member->user;
        $notification = new NominationDecision($nomination->fresh());
        $this->assertSame(['mail'], $notification->via($user));

        config(['elections.nomination.decision_whatsapp_template' => 'nomination_decision']);
        (new CommunicationConsent)->forceFill(['user_id' => $user->id, 'channel' => 'whatsapp', 'status' => CommunicationConsent::OPTED_IN, 'source' => 'test', 'consented_at' => now()])->save();
        $this->assertSame(['mail'], $notification->via($user), 'The test driver does not deliver real messages.');
        $driver = \Mockery::mock(\App\Notifications\WhatsApp\WhatsAppDriver::class);
        $driver->shouldReceive('deliversRealMessages')->andReturn(true);
        $manager = \Mockery::mock(\App\Notifications\WhatsApp\WhatsAppManager::class);
        $manager->shouldReceive('driver')->andReturn($driver);
        $this->app->instance(\App\Notifications\WhatsApp\WhatsAppManager::class, $manager);
        $this->assertSame(['mail', WhatsAppChannel::class], $notification->via($user));
        $this->assertSame(['mail'], $notification->via(User::factory()->create()), 'No consent, no WhatsApp.');

        $mail = $notification->toMail($user);
        $this->assertSame(__('nominations.notifications.approved.subject'), $mail->subject);
        $this->assertStringContainsString($nomination->nomination_id, implode(' ', $mail->introLines));
        $rejected = $this->rejected($this->nominationFor($this->president), $this->officer);
        $this->assertStringNotContainsString('secret reason', serialize((new NominationDecision($rejected, 'secret reason'))->toWhatsApp($user)));
        app()->setLocale('hi');
        $this->assertStringContainsString('अध्यक्ष पद', implode(' ', (new NominationDecision($nomination->fresh()))->toMail($user)->introLines));
    }
}
