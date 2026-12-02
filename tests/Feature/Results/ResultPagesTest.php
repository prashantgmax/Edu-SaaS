<?php

namespace Tests\Feature\Results;

use App\Enums\ElectionStatus;
use App\Jobs\NotifyResultPublished;
use App\Models\AdminActivityLog;
use App\Models\ApprovalRequest;
use App\Models\CommunicationConsent;
use App\Models\Election;
use App\Models\ElectionResult;
use App\Models\Member;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Notifications\Channels\WhatsAppChannel;
use App\Notifications\Elections\ResultPublished;
use App\Notifications\WhatsApp\WhatsAppDriver;
use App\Notifications\WhatsApp\WhatsAppManager;
use App\Notifications\WhatsApp\WhatsAppMessage;
use App\Notifications\WhatsApp\WhatsAppSendResult;
use App\Services\Admin\AssignmentService;
use App\Services\Audit\AuditLogger;
use App\Services\Results\ApproveResultAction;
use App\Services\Results\PublishResultAction;
use App\Services\Results\ResolveTieAction;
use App\Support\DateTimeDisplay;
use App\Support\Elections\ElectionResults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BuildsElections;
use Tests\Concerns\BuildsResults;
use Tests\Concerns\BuildsVoting;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Roadmap Phase 19 on the screens: admin steps with their permissions, the
 * public Election Results page and history, the member dashboard, the result
 * PDF, the API and the Result Published notification.
 */
class ResultPagesTest extends TestCase
{
    use BuildsElections, BuildsResults, BuildsVoting, CreatesAdmins, RefreshDatabase;

    private string $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 06:00:00');
        $this->votedAndClosed(['president' => [1, 3, 0], 'secretary' => [1, 1, 0]]);
        $this->admin = '/admin/elections/'.$this->election->id.'/results';
    }

    private function published(): void
    {
        $this->countVotes();
        $this->decide($this->secretary->id, [1]);
        $this->verifyResult();
        $this->approveAndPublish();
    }

    // ---- Admin ----------------------------------------------------------------------

    public function test_the_steps_on_the_admin_page(): void
    {
        $this->asAdmin($this->maker)->get('/admin/elections/'.$this->election->id)->assertOk()->assertSee(route('admin.elections.results', $this->election));
        $this->get($this->admin)->assertOk()->assertSee(__('election_results.count'))->assertSee('President post')->assertSee(__('election_results.votes_cast').': 4')->assertDontSee(__('election_results.winner'));

        // 1. Count
        $this->post($this->admin.'/count')->assertRedirect($this->admin)->assertSessionHas('status', __('election_results.counted'));
        $this->post($this->admin.'/count')->assertSessionHas('error', __('election_results.blockers.counted'));
        $page = $this->get($this->admin)->assertOk()->assertSeeInOrder([$this->nominee($this->president, 1), '3', __('election_results.winner'), $this->nominee($this->president, 0)])
            ->assertSee(__('election_results.pending'))->assertSee(__('election_results.tie.title'))->assertSee(__('election_results.tie.no_rule'));
        $this->assertSame(2, substr_count((string) $page->getContent(), 'name="winners[]"'), 'Only the two candidates concerned can be chosen.');

        // 2. Decision: requested, then approved by the other person
        $winner = $this->candidatesOf($this->secretary->id, [0]);
        $this->post($this->admin.'/tie', ['contest' => $this->secretary->id, 'winners' => $winner])->assertSessionHasErrors('reason');
        $this->post($this->admin.'/tie', ['contest' => $this->secretary->id, 'winners' => [], 'reason' => 'By lot'])->assertSessionHasErrors('winners');
        $this->post($this->admin.'/tie', ['contest' => $this->secretary->id, 'winners' => $this->candidatesOf($this->secretary->id, [0, 1]), 'reason' => 'By lot'])->assertSessionHas('error', __('election_results.errors.tie_choice'));
        $this->post($this->admin.'/tie', ['contest' => $this->secretary->id, 'winners' => $winner, 'reason' => 'By lot, minutes of 13 February'])->assertSessionHas('status', __('election_results.tie.requested'));
        $request = ApprovalRequest::query()->where('action_key', ResolveTieAction::KEY)->sole();
        $this->get($this->admin)->assertSee(route('admin.approvals.show', $request))->assertDontSee('name="winners[]"', false);
        $this->asAdmin($this->checker)->get(route('admin.approvals.show', $request))->assertOk()->assertSee($this->nominee($this->secretary, 0))->assertSee('By lot, minutes of 13 February');
        $this->post(route('admin.approvals.approve', $request), ['comment' => 'Checked'])->assertRedirect();
        $this->get($this->admin)->assertSee(__('election_results.decided'))->assertSee(__('election_results.none_pending'));

        // 3. Verification
        $this->post($this->admin.'/verify')->assertSessionHas('status', __('election_results.verified'));
        $this->assertSame(ElectionStatus::ResultPendingApproval, $this->election->fresh()->status);

        // 4. Approval, 5. publication — each requested by one and approved by the other
        $this->post($this->admin.'/publish', ['reason' => 'x'])->assertSessionHas('error', __('election_results.blockers.not_approved'));
        $this->asAdmin($this->maker)->post($this->admin.'/approve', ['reason' => 'Committee'])->assertSessionHas('status', __('election_results.approval_requested'));
        $this->asAdmin($this->checker)->post(route('admin.approvals.approve', ApprovalRequest::query()->where('action_key', ApproveResultAction::KEY)->sole()), ['comment' => 'Checked']);
        $this->get($this->admin)->assertSee(__('election_results.blockers.before_result_date'));
        $this->travelTo($this->election->result_at);
        $this->asAdmin($this->maker)->post($this->admin.'/publish', ['reason' => 'Committee'])->assertSessionHas('status', __('election_results.publication_requested'));
        $this->get('/results/'.$this->election->code)->assertNotFound();
        $this->asAdmin($this->checker)->post(route('admin.approvals.approve', ApprovalRequest::query()->where('action_key', PublishResultAction::KEY)->sole()), ['comment' => 'Checked']);

        $this->assertSame(ElectionStatus::ResultPublished, $this->election->fresh()->status);
        $this->get($this->admin)->assertOk()->assertSee(route('results.show', $this->election->code))->assertSee(__('election_results.log.publication'))->assertDontSee('name="reason"', false);
    }

    public function test_every_step_has_its_own_permission_and_scope(): void
    {
        $officer = $this->electionOfficer(); // default grants: count and verify
        $unassigned = $this->electionOfficer();
        app(AssignmentService::class)->assignElectionOfficer($this->election, $officer, $this->maker);

        foreach ([$unassigned, $this->verificationOfficer()] as $other) {
            $this->asAdmin($other)->get($this->admin)->assertForbidden();
            foreach (['count', 'verify', 'tie', 'approve', 'publish'] as $step) {
                $this->post($this->admin.'/'.$step, ['reason' => 'x'])->assertForbidden();
            }
        }
        $this->assertSame(0, ElectionResult::query()->count());

        $this->asAdmin($officer)->get($this->admin)->assertOk();
        foreach (['tie', 'approve', 'publish'] as $step) {
            $this->post($this->admin.'/'.$step, ['reason' => 'x'])->assertForbidden();
        }
        $this->post($this->admin.'/count')->assertSessionHas('status');
        $page = $this->get($this->admin)->assertOk()->assertSee(__('election_results.pending'))->assertDontSee('name="winners[]"', false);
        $this->post($this->admin.'/verify')->assertSessionHas('status');

        // Each permission alone opens exactly its step.
        $role = Role::query()->where('slug', Role::ELECTION_OFFICER)->firstOrFail();
        foreach (['results.resolve_tie' => 'tie', 'results.approve' => 'approve', 'results.publish' => 'publish'] as $permission => $step) {
            $role->permissions()->sync([Permission::query()->where('slug', $permission)->value('id')]);
            foreach (['tie', 'approve', 'publish', 'count', 'verify'] as $tried) {
                $response = $this->asAdmin($officer)->post($this->admin.'/'.$tried, ['reason' => 'x', 'contest' => $this->secretary->id, 'winners' => $this->candidatesOf($this->secretary->id, [0])]);
                $tried === $step ? $this->assertNotSame(403, $response->status(), "{$permission} → {$tried}") : $response->assertForbidden();
            }
        }

        // Guests and members
        $this->app['auth']->forgetGuards();
        $this->get($this->admin)->assertRedirect(route('admin.login'));
        $this->actingAs($this->voters[0]->user, 'web')->get($this->admin)->assertRedirect(route('admin.login'));
    }

    public function test_an_officer_cannot_approve_alone(): void
    {
        $this->countVotes();
        $this->decide($this->secretary->id, [0]);
        $this->verifyResult();
        $this->asAdmin($this->maker)->post($this->admin.'/approve', ['reason' => 'Committee']);
        $request = ApprovalRequest::query()->where('action_key', ApproveResultAction::KEY)->sole();

        $this->post(route('admin.approvals.approve', $request), ['comment' => 'Myself'])->assertSessionHas('error');
        $this->assertFalse(ApproveResultAction::isApproved($this->election));
    }

    public function test_the_admin_page_shows_a_damaged_box_and_does_not_count(): void
    {
        DB::table('ballot_records')->where('election_position_id', $this->president->id)->limit(1)->delete();
        $this->asAdmin($this->maker)->get($this->admin)->assertOk()->assertSee(__('election_results.problems.count_mismatch'))->assertSee(__('election_results.blockers.integrity'))
            ->assertDontSee(route('admin.elections.results.count', $this->election));
        $this->post($this->admin.'/count')->assertSessionHas('error', __('election_results.blockers.integrity'));
        $this->assertSame(0, ElectionResult::query()->count());
    }

    public function test_nothing_is_shown_per_candidate_before_the_count(): void
    {
        $page = (string) $this->asAdmin($this->maker)->get($this->admin)->assertOk()->getContent();
        $this->assertStringNotContainsString($this->nominee($this->president, 0), $page, 'BD-24: no numbers per candidate before the count.');
        $this->assertStringContainsString(__('election_results.votes_cast').': 4', $page, 'Turnout is known (SRS §14).');
    }

    // ---- Public, members, PDF, API ------------------------------------------------------

    public function test_only_published_results_are_public(): void
    {
        $this->get('/results')->assertOk()->assertSee(__('election_results.public.empty'));
        $this->countVotes();
        $this->decide($this->secretary->id, [1]);
        $this->verifyResult();
        $this->twoPeople(ApproveResultAction::KEY);
        foreach (['/results/'.$this->election->code, '/results/'.$this->election->code.'/pdf', '/api/v1/results/'.$this->election->code] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->get('/results')->assertDontSee($this->election->code);
        $this->getJson('/api/v1/results')->assertOk()->assertJson(['data' => []]);
        // A status alone publishes nothing.
        $this->inStatus($this->election, ElectionStatus::ResultPublished);
        $this->get('/results/'.$this->election->code)->assertNotFound();
        $this->inStatus($this->election, ElectionStatus::ResultPendingApproval);

        $this->travelTo($this->election->result_at);
        $this->twoPeople(PublishResultAction::KEY);
        $this->get('/results')->assertOk()->assertSee($this->election->code)->assertSee(route('results.show', $this->election->code));
        $this->get('/')->assertOk()->assertSee(route('results.index'));
    }

    public function test_the_lists_show_when_the_result_was_really_published(): void
    {
        $this->countVotes();
        $this->decide($this->secretary->id, [1]);
        $this->verifyResult();
        $this->twoPeople(ApproveResultAction::KEY);
        $this->travelTo($this->election->result_at->addDays(2)->addHours(3));
        $this->twoPeople(PublishResultAction::KEY);

        $planned = DateTimeDisplay::format($this->election->result_at);
        $real = DateTimeDisplay::format(now());
        $this->assertNotSame($planned, $real);
        $this->get('/results')->assertOk()->assertSee(__('election_results.public.declared', ['date' => $real]))->assertDontSee($planned);
        $this->actingAs($this->voters[0]->user, 'web')->get('/member/results')->assertOk()->assertSee(__('election_results.public.declared', ['date' => $real]))->assertDontSee($planned);
        $this->assertTrue(ElectionResults::publishedAt($this->election)->equalTo(now()->startOfSecond()));
        $this->assertNull(ElectionResults::publishedAt(Election::factory()->create()));

        // The newest publication comes first, whatever the planned dates were.
        $older = Election::factory()->create(['status' => ElectionStatus::ResultPublished, 'code' => 'OLDER-1', 'result_at' => now()->addYear()]);
        $contest = \App\Models\ElectionPosition::factory()->create(['election_id' => $older->id]);
        $nomination = \App\Models\Nomination::factory()->approved()->create(['election_position_id' => $contest->id]);
        $candidate = \App\Models\Candidate::factory()->create(['nomination_id' => $nomination->id, 'election_id' => $older->id, 'election_position_id' => $contest->id, 'member_id' => $nomination->member_id]);
        DB::table('ballot_options')->insert(['id' => 930000001, 'election_id' => $older->id, 'election_position_id' => $contest->id, 'candidate_id' => $candidate->id, 'display_order' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('election_results')->insert(['election_id' => $older->id, 'election_position_id' => $contest->id, 'candidate_id' => $candidate->id, 'ballot_option_id' => 930000001, 'votes' => 1, 'rank' => 1, 'is_winner' => true,
            'computed_at' => now()->subYear(), 'published_at' => now()->subYear(), 'created_at' => now(), 'updated_at' => now()]);
        $this->get('/results')->assertOk()->assertSeeInOrder([$this->election->code, 'OLDER-1']);
    }

    public function test_the_public_result_page(): void
    {
        $this->published();

        $page = $this->get('/results/'.$this->election->code)->assertOk()
            ->assertSeeInOrder(['President post', $this->nominee($this->president, 1), '3', __('election_results.elected'), $this->nominee($this->president, 0), '1', $this->nominee($this->president, 2), '0'])
            ->assertSeeInOrder(['Secretary post', __('election_results.by_decision')])
            ->assertSee(__('election_results.votes_cast').': 4')->assertSee(__('election_results.turnout').': 100.0 %')->assertSee(__('election_results.eligible', ['count' => 4]))
            ->assertSee(route('results.pdf', $this->election->code));
        $html = (string) $page->getContent();
        $this->assertSame(2, substr_count($html, 'badge text-bg-success'), 'One winner per post.');
        $this->assertSame(1, substr_count($html, __('election_results.by_decision')), 'Only at the candidate elected by the decision.');
        // Nothing about people who voted, and no contact data of candidates.
        foreach ([$this->voters[0]->full_name, $this->voters[0]->membership_id, 'private@example.test', 'MEM-'] as $private) {
            $this->assertStringNotContainsString((string) $private, $html);
        }

        // Hindi, and the archive still shows it.
        $this->withSession(['locale' => 'hi'])->get('/results/'.$this->election->code)->assertOk()->assertSee('अध्यक्ष पद')->assertSee(__('election_results.elected', [], 'hi'))->assertDontSee('election_results.');
        $this->inStatus($this->election, ElectionStatus::Archived);
        $this->get('/results/'.$this->election->code)->assertOk();
    }

    public function test_members_see_published_results_on_the_dashboard(): void
    {
        $this->actingAs($this->voters[0]->user, 'web')->get('/member/results')->assertOk()->assertSee(__('member.results.empty'));
        $this->published();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->voters[0]->user->fresh(), 'web')->get('/member/results')->assertOk()->assertSee(route('results.show', $this->election->code))->assertSee('Test National Election');
    }

    public function test_result_pdf(): void
    {
        $this->published();
        $response = $this->get('/results/'.$this->election->code.'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
        $this->assertStringContainsString('result-'.$this->election->code.'.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->assertGreaterThan(2000, strlen((string) $response->getContent()));

        // What it prints
        $html = view('pdf.results', ['organization' => 'Education Association', 'election' => $this->election, 'contests' => ElectionResults::contests($this->election), 'eligible' => 4, 'published' => '13-02-2027'])->render();
        foreach (['President post', $this->nominee($this->president, 0), 'Elected', 'by authorized decision', 'Turnout: 100.0 %', $this->election->code] as $text) {
            $this->assertStringContainsString($text, $html);
        }

        // No Hindi in PDFs until C-08 is decided: refused, the page says why.
        DB::table('nominations')->limit(1)->update(['snapshot_member_name' => 'आशा वर्मा']);
        $this->get('/results/'.$this->election->code.'/pdf')->assertRedirect(route('results.show', $this->election->code))->assertSessionHas('error', __('election_results.pdf_unavailable'));
        $this->get('/results/'.$this->election->code)->assertOk()->assertSee(__('election_results.pdf_unavailable'))->assertDontSee(route('results.pdf', $this->election->code));
    }

    public function test_api(): void
    {
        $this->published();
        $this->getJson('/api/v1/results')->assertOk()->assertJsonPath('data.0.code', $this->election->code)->assertJsonPath('meta.total', 1);
        $result = $this->getJson('/api/v1/results/'.$this->election->code)->assertOk()->json('data');

        $this->assertSame([4, 'President post', 4, '100.0 %'], [$result['eligible_voters'], $result['posts'][0]['post'], $result['posts'][0]['votes_cast'], $result['posts'][0]['turnout']]);
        $this->assertSame(['name' => $this->nominee($this->president, 1), 'votes' => 3, 'rank' => 1, 'elected' => true, 'decided_by' => null], $result['posts'][0]['candidates'][0]);
        $this->assertSame([1, 2, 3], array_column($result['posts'][0]['candidates'], 'rank'));
        $this->assertSame('authorized_decision', collect($result['posts'][1]['candidates'])->firstWhere('elected', true)['decided_by']);
        $this->assertSame([null, null], collect($result['posts'][1]['candidates'])->where('elected', false)->pluck('decided_by')->all());
        $this->withHeader('Accept-Language', 'hi')->getJson('/api/v1/results/'.$this->election->code)->assertJsonPath('data.posts.0.post', 'अध्यक्ष पद');
        $this->getJson('/api/v1/results/NO-SUCH-ONE')->assertNotFound();
    }

    // ---- Result Published -------------------------------------------------------------

    public function test_members_are_told_once_when_the_result_is_published(): void
    {
        Notification::fake();
        $inactive = Member::factory()->approved()->create();
        $inactive->user->forceFill(['account_status' => User::STATUS_INACTIVE])->save();
        $applicant = Member::factory()->create();
        $this->published();

        Notification::assertSentTo($this->voters[0]->user, ResultPublished::class, fn (ResultPublished $n, array $channels) => $channels === ['database'] && $n->election->is($this->election));
        Notification::assertNotSentTo([$inactive->user, $applicant->user, $this->maker], ResultPublished::class);
        $sent = Notification::sent($this->voters[0]->user, ResultPublished::class)->count();
        $this->assertSame(1, $sent);
        $this->assertSame(1, AdminActivityLog::query()->where('action', 'results.published_notified')->count());

        (new NotifyResultPublished($this->election->id))->handle(app(AuditLogger::class));
        $this->assertSame(1, Notification::sent($this->voters[0]->user, ResultPublished::class)->count(), 'Never twice.');
    }

    public function test_nothing_is_sent_for_an_unpublished_result(): void
    {
        Notification::fake();
        $this->countVotes();
        foreach ([$this->election->id, 999999] as $id) {
            (new NotifyResultPublished($id))->handle(app(AuditLogger::class));
        }
        Notification::assertNothingSent();
    }

    public function test_channels_and_text_of_result_published(): void
    {
        $this->published();
        $user = $this->voters[0]->user;
        $this->assertSame(['database'], (new ResultPublished($this->election))->via($user));
        config(['results.published_email' => true]);
        $this->assertSame(['database', 'mail'], (new ResultPublished($this->election))->via($user));
        config(['results.published_email' => 'true', 'results.published_whatsapp_template' => 'result']); // not a decision; no consent, no real driver
        $this->assertSame(['database'], (new ResultPublished($this->election))->via($user));

        $this->mock(WhatsAppManager::class, fn ($mock) => $mock->shouldReceive('driver')->andReturn(new class implements WhatsAppDriver
        {
            public function name(): string
            {
                return 'real';
            }

            public function deliversRealMessages(): bool
            {
                return true;
            }

            public function send(WhatsAppMessage $message): WhatsAppSendResult
            {
                throw new \RuntimeException('not in this test');
            }
        }));
        $this->assertSame(['database'], (new ResultPublished($this->election))->via($user->fresh()), 'Without consent.');
        (new CommunicationConsent)->forceFill(['user_id' => $user->id, 'channel' => 'whatsapp', 'status' => CommunicationConsent::OPTED_IN, 'consented_at' => now(), 'source' => 'test'])->save();
        $this->assertSame(['database', WhatsAppChannel::class], (new ResultPublished($this->election))->via($user->fresh()));
        config(['results.published_whatsapp_template' => '']);
        $this->assertSame(['database'], (new ResultPublished($this->election))->via($user->fresh()));

        $this->assertSame(['event' => 'result_published', 'election_id' => $this->election->id], (new ResultPublished($this->election))->toArray($user));
        $mail = (new ResultPublished($this->election))->toMail($user);
        $this->assertSame(route('results.show', $this->election->code), $mail->actionUrl);
        foreach (['en', 'hi'] as $locale) {
            $user->forceFill(['locale' => $locale])->save();
            $this->app['auth']->forgetGuards();
            $this->actingAs($user->fresh(), 'web')->get('/member/notifications')->assertOk()->assertSee(__('member.notifications.events.result_published', [], $locale));
        }
    }
}
