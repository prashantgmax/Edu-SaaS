<?php

namespace Tests\Feature\Member;

use App\Enums\ElectionStatus;
use App\Enums\MembershipStatus;
use App\Enums\NominationStatus;
use App\Enums\TicketStatus;
use App\Models\AdminActivityLog;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\Nomination;
use App\Models\PaymentTransaction;
use App\Models\Position;
use App\Models\SupportTicket;
use App\Models\SupportTicketCategory;
use App\Models\User;
use App\Services\Payments\PaymentService;
use App\Support\MemberMenu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\ApprovesMembers;
use Tests\Concerns\BuildsApplications;
use Tests\Concerns\CreatesAdmins;
use Tests\Concerns\FakesRazorpay;
use Tests\TestCase;

/**
 * Roadmap Phase 11: every dashboard item reachable, own data only, card and
 * receipt downloads, profile.
 */
class DashboardTest extends TestCase
{
    use ApprovesMembers, BuildsApplications, CreatesAdmins, FakesRazorpay, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        Notification::fake();
        $this->seedRbac();
        $this->createMasterOptions();
        $this->admin = $this->superAdmin();
    }

    private function named(Member $member, string $name): Member
    {
        $member->forceFill(['full_name' => $name])->save();

        return $member;
    }

    // ---- The fourteen items -------------------------------------------------

    public function test_the_dashboard_has_exactly_the_srs_items(): void
    {
        // SRS §6, in its order.
        $this->assertSame([
            'My Profile', 'Edit Profile', 'My Membership', 'Download ID Card', 'Renewal', 'Payment History', 'Receipts',
            'Available Elections', 'My Nominations', 'My Voting', 'Election Results', 'Notifications', 'Password Management', 'Support Tickets',
        ], array_column(MemberMenu::items(), 'label'));

        $member = $this->approvedMember($this->admin);
        $html = $this->asMember($member)->get('/member')->assertOk()->assertSee($member->membership_id)->getContent();
        foreach (MemberMenu::items() as $item) {
            $this->assertGreaterThanOrEqual(2, substr_count($html, 'href="'.route($item['route']).'"'), $item['key'].': tile and menu');
        }
    }

    public function test_every_item_is_reachable_for_a_member_in_both_languages(): void
    {
        $member = $this->approvedMember($this->admin, MembershipPlan::factory()->free()->create(['validity_months' => 12]));

        foreach (['en', 'hi'] as $locale) {
            $member->user->forceFill(['locale' => $locale])->save();
            foreach (['member.dashboard' => __('common.dashboard', [], $locale)] + array_combine(
                array_column(MemberMenu::ITEMS, 0),
                array_map(fn (string $key) => __('member.menu.'.$key, [], $locale), array_keys(MemberMenu::ITEMS)),
            ) as $route => $label) {
                $this->asMember($member->fresh())->get(route($route))->assertOk()->assertSee($label)->assertDontSee('member.menu.');
            }
        }
    }

    public function test_every_item_works_for_a_new_account_an_applicant_and_a_suspended_member(): void
    {
        $newcomer = $this->applicant();
        $draft = $this->completeDraft($this->applicant(), MembershipPlan::factory()->free()->create());
        $submitted = $this->submittedMember();
        $suspended = $this->approvedMember($this->admin);
        $suspended->forceFill(['status' => MembershipStatus::Suspended])->save();

        foreach ([$newcomer, $draft->user, $submitted->user, $suspended->user] as $user) {
            foreach (array_column(MemberMenu::ITEMS, 0) as $route) {
                $this->app['auth']->forgetGuards();
                $status = $this->actingAs($user->fresh(), 'web')->get(route($route))->getStatusCode();
                $this->assertContains($status, [200, 302], $route);
            }
        }

        $this->app['auth']->forgetGuards();
        $this->actingAs($newcomer, 'web')->get('/member/profile')->assertOk()->assertSee(__('member.profile.not_started'));
        $this->get('/member/membership')->assertOk()->assertSee(__('member.membership.none'));
        $this->get('/member/profile/edit')->assertRedirect(route('member.application.show'));
    }

    public function test_guests_and_administrators_cannot_open_the_member_area(): void
    {
        foreach (array_column(MemberMenu::ITEMS, 0) as $route) {
            $this->app['auth']->forgetGuards();
            $this->get(route($route))->assertRedirect(route('login'));
            $this->actingAs($this->admin, 'web')->get(route($route))->assertRedirect(route('login'));
        }
    }

    // ---- Own data only --------------------------------------------------------

    public function test_profile_and_membership_show_only_the_members_own_record(): void
    {
        $mine = $this->named($this->approvedMember($this->admin, null, ['email' => 'mine@example.test']), 'Mine Person');
        $other = $this->named($this->approvedMember($this->admin, null, ['email' => 'other@example.test']), 'Other Person');

        foreach (['/member/profile', '/member/membership', '/member', '/member/profile?member='.$other->id, '/member/membership?id='.$other->id] as $path) {
            $this->asMember($mine)->get($path)->assertOk()->assertDontSee('Other Person')->assertDontSee('other@example.test')->assertDontSee((string) $other->membership_id);
        }
        $this->get('/member/profile')->assertSee('Mine Person')->assertSee('mine@example.test')->assertSee('Ramesh Verma')->assertSee('15-07-1985');
        $this->get('/member/membership')->assertSee($mine->membership_id)->assertSee($mine->registration_reference)->assertSee(__('members.period_status.active'));

        // Documents of another member do not exist for this one.
        $this->get(route('member.application.documents.file', $mine->currentDocument('identity_proof')))->assertOk();
        $this->get(route('member.application.documents.file', $other->currentDocument('identity_proof')))->assertNotFound();
    }

    public function test_payments_and_receipts_are_the_members_own_and_download(): void
    {
        $this->fakeRazorpay();
        [$mine, $other] = array_map(function (): array {
            $user = $this->applicant();
            $member = $this->completeDraft($user, MembershipPlan::factory()->create(['registration_fee' => '100.00']));
            $tx = app(PaymentService::class)->startRegistrationPayment($member, $user);
            $this->postWebhook($this->paymentEvent('payment.captured', $this->gatewayPayment($tx->gateway_order_id, 'captured', 10000)))->assertOk();

            return [$user, $tx->fresh('receipt')];
        }, [1, 2]);

        $this->app['auth']->forgetGuards();
        $this->actingAs($mine[0], 'web')->get('/member/receipts')->assertOk()
            ->assertSee($mine[1]->receipt->receipt_number)->assertDontSee($other[1]->receipt->receipt_number)->assertSee('100.00');
        $this->get('/member/payments')->assertOk()->assertSee($mine[1]->reference)->assertDontSee($other[1]->reference);

        $this->get(route('member.payments.receipt', $mine[1]))->assertOk()->assertSee($mine[1]->receipt->receipt_number);
        $pdf = $this->get(route('member.payments.receipt.pdf', $mine[1]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->get(route('member.payments.receipt', $other[1]))->assertNotFound();
        $this->get(route('member.payments.receipt.pdf', $other[1]))->assertNotFound();
        $this->assertSame(2, PaymentTransaction::query()->count());
    }

    public function test_the_id_card_downloads(): void
    {
        $member = $this->approvedMember($this->admin);
        $this->asMember($member)->get('/member/card')->assertOk()->assertSee($member->membership_id);
        $pdf = $this->get('/member/card.pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->assertStringContainsString((string) $member->membership_id, (string) $pdf->headers->get('Content-Disposition'));
    }

    public function test_nominations_are_the_members_own(): void
    {
        $mine = $this->approvedMember($this->admin);
        $other = $this->approvedMember($this->admin);
        $contest = ElectionPosition::factory()->create(['position_id' => Position::factory()->create(['name_en' => 'General Secretary'])]);
        Nomination::factory()->create(['member_id' => $mine->id, 'election_position_id' => $contest->id, 'nomination_id' => 'TEST-NOM-MINE', 'status' => NominationStatus::Rejected, 'rejection_reason' => 'My own reason']);
        Nomination::factory()->create(['member_id' => $other->id, 'election_position_id' => $contest->id, 'nomination_id' => 'TEST-NOM-OTHER', 'rejection_reason' => 'Their reason']);

        $this->asMember($mine)->get('/member/nominations')->assertOk()
            ->assertSee('TEST-NOM-MINE')->assertSee('My own reason')->assertSee('General Secretary')->assertSee(NominationStatus::Rejected->label())
            ->assertDontSee('TEST-NOM-OTHER')->assertDontSee('Their reason');
    }

    public function test_support_tickets_are_the_members_own(): void
    {
        $category = (new SupportTicketCategory)->forceFill(['code' => 'other', 'name_en' => 'Other', 'name_hi' => 'अन्य', 'is_active' => true, 'sort_order' => 1]);
        $category->save();
        [$mine, $other] = [$this->applicant(), $this->applicant()];
        foreach ([[$mine, 'TKT-MINE', 'My question'], [$other, 'TKT-OTHER', 'Their question']] as [$user, $number, $subject]) {
            (new SupportTicket)->forceFill(['ticket_number' => $number, 'user_id' => $user->id, 'support_ticket_category_id' => $category->id, 'subject' => $subject, 'description' => 'x', 'status' => TicketStatus::Open])->save();
        }

        $this->actingAs($mine, 'web')->get('/member/support')->assertOk()->assertSee('TKT-MINE')->assertSee('My question')->assertSee(TicketStatus::Open->label())
            ->assertDontSee('TKT-OTHER')->assertDontSee('Their question');
    }

    public function test_notifications_are_the_members_own_and_show_only_a_label(): void
    {
        [$mine, $other] = [$this->applicant(), $this->applicant()];
        $ids = [];
        foreach ([[$mine, ['event' => 'payment_succeeded', 'secret' => 'RAW-DATA', 'reference' => 'PAY-RAW']], [$mine, ['event' => '../../errors', 'x' => '<script>']], [$mine, ['event' => ['a']]], [$other, ['event' => 'payment_failed']]] as [$user, $data]) {
            $ids[] = $id = (string) Str::uuid();
            $user->notifications()->create(['id' => $id, 'type' => 'Test', 'data' => $data, 'read_at' => null]);
        }

        $html = $this->actingAs($mine, 'web')->get('/member/notifications')->assertOk()
            ->assertSee(__('member.notifications.events.payment_succeeded'))->assertSee(__('member.notifications.events.other'))
            ->assertDontSee(__('member.notifications.events.payment_failed'))
            ->assertDontSee('RAW-DATA')->assertDontSee('PAY-RAW')->getContent();
        $this->assertStringContainsString(__('member.unread', ['count' => 3]), $html);

        $this->post(route('member.notifications.read', $ids[0]))->assertRedirect();
        $this->assertNotNull($mine->notifications()->whereKey($ids[0])->value('read_at'));

        // Somebody else's notification does not exist for this member.
        $this->post(route('member.notifications.read', $ids[3]))->assertNotFound();
        $this->post(route('member.notifications.read-all'))->assertSessionHas('status');
        $this->assertSame(0, $mine->unreadNotifications()->count());
        $this->assertSame(1, $other->unreadNotifications()->count());
        $this->post('/member/notifications/not-a-uuid/read')->assertNotFound();
    }

    // ---- Elections ----------------------------------------------------------------

    public function test_available_elections_never_include_drafts_or_finished_ones(): void
    {
        foreach (ElectionStatus::cases() as $status) {
            Election::factory()->create(['status' => $status, 'name_en' => 'Election '.$status->value.' end']);
        }
        $visible = [ElectionStatus::Published, ElectionStatus::NominationOpen, ElectionStatus::NominationClosed, ElectionStatus::Scrutiny, ElectionStatus::WithdrawalPeriod,
            ElectionStatus::FinalCandidatesPublished, ElectionStatus::VotingOpen, ElectionStatus::VotingClosed, ElectionStatus::Counting, ElectionStatus::ResultPendingApproval];

        $response = $this->actingAs($this->applicant(), 'web')->get('/member/elections')->assertOk();
        foreach (ElectionStatus::cases() as $status) {
            in_array($status, $visible, true)
                ? $response->assertSee('Election '.$status->value.' end')
                : $response->assertDontSee('Election '.$status->value.' end');
        }
    }

    public function test_election_windows_are_shown_in_india_time(): void
    {
        Election::factory()->create(['status' => ElectionStatus::Published, 'voting_starts_at' => '2026-12-31 20:00:00', 'voting_ends_at' => '2027-01-02 11:30:00']);

        $this->actingAs($this->applicant(), 'web')->get('/member/elections')->assertOk()
            ->assertSee('01-01-2027 01:30 AM')->assertSee('02-01-2027 05:00 PM')->assertSee(__('member.elections.not_set'));
    }

    public function test_only_published_results_are_listed(): void
    {
        $published = Election::factory()->create(['status' => ElectionStatus::ResultPublished, 'name_en' => 'Published result']);
        Election::factory()->create(['status' => ElectionStatus::ResultPendingApproval, 'name_en' => 'Pending result']);
        Election::factory()->create(['status' => ElectionStatus::Archived, 'name_en' => 'Archived without result']);
        Election::factory()->create(['status' => ElectionStatus::ResultPublished, 'name_en' => 'Status only']);
        $this->publishResult($published);

        $this->actingAs($this->applicant(), 'web')->get('/member/results')->assertOk()
            ->assertSee('Published result')->assertDontSee('Pending result')->assertDontSee('Archived without result')->assertDontSee('Status only');
    }

    private function publishResult(Election $election): void
    {
        $contest = ElectionPosition::factory()->create(['election_id' => $election->id]);
        $nomination = Nomination::factory()->approved()->create(['election_position_id' => $contest->id]);
        $candidate = \App\Models\Candidate::factory()->create(['nomination_id' => $nomination->id, 'election_id' => $election->id, 'election_position_id' => $contest->id, 'member_id' => $nomination->member_id]);
        $option = (new \App\Models\BallotOption)->forceFill(['election_id' => $election->id, 'election_position_id' => $contest->id, 'candidate_id' => $candidate->id, 'display_order' => 1]);
        $option->save();
        (new \App\Models\ElectionResult)->forceFill([
            'election_id' => $election->id, 'election_position_id' => $contest->id, 'candidate_id' => $candidate->id, 'ballot_option_id' => $option->id,
            'votes' => 10, 'rank' => 1, 'is_winner' => true, 'computed_at' => now(), 'published_at' => now(),
        ])->save();
    }

    // ---- Edit profile -----------------------------------------------------------------

    public function test_profile_editing_is_closed_until_fields_are_decided(): void
    {
        $member = $this->approvedMember($this->admin);

        $this->asMember($member)->get('/member/profile/edit')->assertOk()->assertSee(__('member.profile.edit_closed'))->assertDontSee('<textarea', false);
        $this->put('/member/profile', $this->personalData(['full_name' => 'Changed Name', 'institution_name' => 'Changed School']))
            ->assertRedirect(route('member.profile.edit'))->assertSessionHas('error', __('members.errors.self_edit_off'));
        $this->assertSame('Asha Kumari Verma', $member->fresh()->full_name);
        $this->assertSame('Government Higher Secondary School', $member->fresh()->institution_name);
    }

    public function test_only_opened_fields_can_be_changed_with_the_usual_rules(): void
    {
        config(['eams.membership.self_editable_fields' => ['institution_name', 'designation_option_id', 'address', 'full_name']]);
        $member = $this->approvedMember($this->admin);
        $other = $this->approvedMember($this->admin);

        $this->asMember($member)->get('/member/profile/edit')->assertOk()->assertSee('name="institution_name"', false)->assertSee('name="designation_other"', false)
            ->assertDontSee('name="full_name"', false)->assertDontSee('name="date_of_birth"', false);

        $valid = ['institution_name' => 'New School', 'address' => 'New address 5', 'designation_option_id' => $this->options['designation_other']->id, 'designation_other' => 'Librarian'];
        foreach (['institution_name' => '', 'address' => '', 'designation_other' => ''] as $field => $value) {
            $this->put('/member/profile', [$field => $value] + $valid)->assertSessionHasErrors($field);
        }
        $this->put('/member/profile', ['institution_name' => '=cmd()'] + $valid)->assertSessionHasErrors('institution_name');

        $this->put('/member/profile', $valid + ['full_name' => 'Changed Name', 'date_of_birth' => '1990-01-01', 'status' => 'suspended', 'user_id' => $other->user_id, 'member_id' => $other->id])
            ->assertRedirect(route('member.profile.show'))->assertSessionHas('status', __('member.profile.saved'));

        $member->refresh();
        $this->assertSame(['New School', 'Librarian', 'New address 5'], [$member->institution_name, $member->designation_other, $member->address->address]);
        $this->assertSame(['Asha Kumari Verma', '1985-07-15', MembershipStatus::Approved], [$member->full_name, $member->date_of_birth->format('Y-m-d'), $member->status]);
        $this->assertSame('Government Higher Secondary School', $other->fresh()->institution_name);

        $log = AdminActivityLog::query()->where('action', 'member.profile_self_edited')->sole();
        $this->assertSame($member->user_id, $log->actor_user_id);
        $this->assertSame('New School', $log->new_value['institution_name']);
    }

    public function test_only_approved_members_edit_even_when_fields_are_open(): void
    {
        config(['eams.membership.self_editable_fields' => ['institution_name']]);
        foreach ([MembershipStatus::PendingVerification, MembershipStatus::Suspended, MembershipStatus::Expired, MembershipStatus::Rejected] as $status) {
            $member = $this->submittedMember();
            $member->forceFill(['status' => $status])->save();

            $this->asMember($member)->get('/member/profile/edit')->assertOk()->assertSee(__('member.profile.edit_closed'));
            $this->put('/member/profile', ['institution_name' => 'Changed School'])->assertSessionHas('error');
            $this->assertSame('Government Higher Secondary School', $member->fresh()->institution_name, $status->value);
        }
    }
}
