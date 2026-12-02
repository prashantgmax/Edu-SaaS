<?php

namespace Tests\Feature\Elections;

use App\Enums\ElectionStatus;
use App\Enums\MembershipStatus;
use App\Models\AdminActivityLog;
use App\Models\ApprovalRequest;
use App\Models\BallotOption;
use App\Models\Candidate;
use App\Models\CommunicationConsent;
use App\Models\Election;
use App\Models\ElectionAuditLog;
use App\Models\ElectionStatusHistory;
use App\Models\Member;
use App\Models\Nomination;
use App\Models\User;
use App\Models\VoterListVersion;
use App\Notifications\Channels\WhatsAppChannel;
use App\Notifications\Elections\ElectionAnnouncement;
use App\Services\Admin\AdminActionDenied;
use App\Services\Approvals\ApprovalService;
use App\Services\Elections\ElectionLifecycle;
use App\Services\Elections\ElectionService;
use App\Services\Elections\InvalidElectionTransition;
use App\Services\Elections\PublishElectionAction;
use App\Services\Voters\VoterListService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BuildsElections;
use Tests\Concerns\CapturesLogs;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Roadmap Phase 13: publication through two-person approval, lifecycle by
 * server time, announcement (SRS §8, §13, §14), public pages (§15).
 */
class ElectionLifecycleTest extends TestCase
{
    use BuildsElections, CapturesLogs, CreatesAdmins, RefreshDatabase;

    private User $maker;

    private User $checker;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seedRbac();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC'));
        $this->maker = $this->superAdmin(['name' => 'Maker Person']);
        $this->checker = $this->superAdmin(['name' => 'Checker Person']);
    }

    private function blockers(Election $election): array
    {
        return array_column(ElectionService::publishBlockers($election->fresh()), 'key');
    }

    /**
     * Frozen voter list and one candidate on the ballot of every post.
     */
    private function readyForVoting(Election $election): void
    {
        $list = (new VoterListVersion)->forceFill(['election_id' => $election->id, 'version_number' => 1, 'status' => VoterListVersion::STATUS_FROZEN, 'frozen_at' => now()]);
        $list->save();
        $list->forceFill(['content_hash' => VoterListService::hash($list->fresh())])->save();
        foreach ($election->positions as $contest) {
            $nomination = Nomination::factory()->approved()->create(['election_position_id' => $contest->id]);
            $candidate = Candidate::factory()->create(['nomination_id' => $nomination->id, 'election_id' => $election->id, 'election_position_id' => $contest->id, 'member_id' => $nomination->member_id]);
            (new BallotOption)->forceFill(['election_id' => $election->id, 'election_position_id' => $contest->id, 'candidate_id' => $candidate->id, 'display_order' => 1])->save();
        }
    }

    // ---- Publication --------------------------------------------------------------

    public function test_publication_needs_everything_and_says_what_is_missing(): void
    {
        $this->assertSame([], $this->blockers($this->draftElection()));

        foreach ([
            [['description_hi' => null], 'elections.blockers.missing'], [['rules_en' => '  '], 'elections.blockers.missing'], [['scrutiny_at' => null], 'elections.blockers.missing'],
            [['voting_ends_at' => '2027-01-01 00:00:00'], 'elections.blockers.order'], [['nomination_starts_at' => '2026-12-20 06:00:00'], 'elections.blockers.nominations_in_past'],
        ] as [$change, $blocker]) {
            $election = $this->draftElection($change);
            $this->assertSame([$blocker], array_values(array_unique($this->blockers($election))), json_encode($change));
            $this->asAdmin($this->maker)->get("/admin/elections/{$election->id}")->assertOk()->assertSee(__('elections.publish.blocked'))->assertDontSee(route('admin.elections.publish', $election));
            $this->post("/admin/elections/{$election->id}/publish", ['reason' => 'x'])->assertSessionHas('error', __('elections.errors.not_ready'));
        }

        $this->assertSame(['elections.blockers.no_positions'], $this->blockers($this->draftElection([], withPosts: false)));

        $inactive = $this->draftElection();
        $inactive->positions()->with('position')->first()->position->forceFill(['is_active' => false])->save();
        $this->assertSame(['elections.blockers.position_inactive'], $this->blockers($inactive));
        $this->assertSame(0, ApprovalRequest::query()->count());
    }

    public function test_multi_seat_contests_wait_for_confirmation(): void
    {
        $election = $this->draftElection();
        $election->positions()->first()->forceFill(['seats' => 2])->save();
        $this->assertSame(['elections.blockers.multi_seat'], $this->blockers($election));
        config(['elections.multi_seat_confirmed' => true]);
        $this->assertSame([], $this->blockers($election));
    }

    public function test_publication_takes_effect_only_after_a_second_person_approves(): void
    {
        $election = $this->draftElection(['name_en' => 'National 2027']);
        $this->asAdmin($this->maker)->post("/admin/elections/{$election->id}/publish", ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post("/admin/elections/{$election->id}/publish", ['reason' => 'Committee decision 9'])->assertSessionHas('status', __('elections.publish_requested'));

        $this->assertSame(ElectionStatus::Draft, $election->fresh()->status);
        $request = ApprovalRequest::query()->sole();
        $this->get("/admin/elections/{$election->id}")->assertOk()->assertSee(__('elections.publish.pending'));
        $this->get('/elections')->assertOk()->assertDontSee('National 2027');

        $this->post("/admin/approvals/{$request->id}/approve", ['comment' => 'Mine'])->assertSessionHas('error', __('approvals.errors.own_request'));
        $this->assertSame(ElectionStatus::Draft, $election->fresh()->status);

        // The checker sees everything that becomes public.
        $this->asAdmin($this->checker)->get("/admin/approvals/{$request->id}")->assertOk()
            ->assertSee('National 2027')->assertSee('Test rules')->assertSee('President post')->assertSee('10-01-2027 10:00 AM')->assertSee(ElectionStatus::Published->label());
        $this->post("/admin/approvals/{$request->id}/approve", ['comment' => 'Checked'])->assertSessionHas('status', __('approvals.approved'));

        $election->refresh();
        $this->assertSame(ElectionStatus::Published, $election->status);
        $this->assertNotNull($election->published_at);
        $history = ElectionStatusHistory::query()->where('election_id', $election->id)->latest('id')->first();
        $this->assertSame([ElectionStatus::Draft, ElectionStatus::Published, $this->checker->id, 'Committee decision 9'], [$history->from_status, $history->to_status, $history->changed_by_user_id, $history->reason]);
        $this->assertSame($request->id, $history->metadata['approval_request_id']);
        foreach ([AdminActivityLog::class, ElectionAuditLog::class] as $log) {
            $this->assertSame(['status' => 'draft'], $log::query()->where('action', 'election.status_changed')->sole()->old_value);
        }
    }

    public function test_any_change_after_the_request_makes_it_invalid(): void
    {
        $changes = [
            fn (Election $e) => $e->forceFill(['name_hi' => 'बदला'])->save(), fn (Election $e) => $e->forceFill(['rules_en' => 'Other rules'])->save(),
            fn (Election $e) => $e->forceFill(['voting_ends_at' => $e->voting_ends_at->addMinute()])->save(), fn (Election $e) => $e->positions()->first()->forceFill(['seats' => 1, 'sort_order' => 9])->save(),
            fn (Election $e) => $e->positions()->first()->delete(), fn (Election $e) => $e->positions()->with('position')->first()->position->forceFill(['name_en' => 'Other post'])->save(),
        ];
        foreach ($changes as $i => $change) {
            $election = $this->draftElection();
            $request = app(ApprovalService::class)->submit(PublishElectionAction::KEY, $election, [], 'x', $this->maker);
            $change($election->fresh());
            try {
                app(ApprovalService::class)->approve($request, $this->checker, 'OK');
                $this->fail("Change {$i} was not noticed.");
            } catch (AdminActionDenied $e) {
                $this->assertSame('approvals.errors.stale', $e->messageKey);
            }
            $this->assertSame(ElectionStatus::Draft, $election->fresh()->status);
        }
    }

    public function test_a_request_that_waited_too_long_cannot_publish_a_past_schedule(): void
    {
        $election = $this->draftElection();
        $request = app(ApprovalService::class)->submit(PublishElectionAction::KEY, $election, [], 'x', $this->maker);
        $this->travelTo($election->nomination_starts_at);

        try {
            app(ApprovalService::class)->approve($request, $this->checker, 'OK');
            $this->fail('The nomination start has passed.');
        } catch (AdminActionDenied $e) {
            $this->assertSame('elections.errors.not_ready', $e->messageKey);
        }
        $this->assertSame(ElectionStatus::Draft, $election->fresh()->status);
    }

    // ---- Transitions ------------------------------------------------------------------

    public function test_only_the_next_step_is_possible(): void
    {
        $cases = ElectionStatus::cases();
        $this->assertNull(ElectionLifecycle::next(ElectionStatus::Archived));
        $free = [ElectionStatus::NominationOpen, ElectionStatus::NominationClosed, ElectionStatus::Scrutiny, ElectionStatus::WithdrawalPeriod, ElectionStatus::VotingOpen,
            ElectionStatus::VotingClosed, ElectionStatus::Counting, ElectionStatus::ResultPendingApproval, ElectionStatus::Archived];

        foreach ($cases as $i => $from) {
            foreach ($cases as $j => $to) {
                $election = $this->inStatus($this->draftElection([], withPosts: false), $from);
                $allowed = $j === $i + 1 && in_array($to, $free, true);
                try {
                    DB::transaction(fn () => app(ElectionLifecycle::class)->transition($election, $to, $this->maker));
                    $this->assertTrue($allowed, "{$from->value} → {$to->value}");
                } catch (InvalidElectionTransition) {
                    $this->assertFalse($allowed, "{$from->value} → {$to->value}");
                    $this->assertSame($from, $election->fresh()->status);
                }
            }
        }
    }

    public function test_publishing_steps_cannot_be_made_without_the_right_approval(): void
    {
        $election = $this->draftElection();
        config(['approvals.switched_off' => ['voter_list_freeze']]);
        $wrong = \App\Services\Approvals\ApprovalContext::withoutSecondPerson('voter_list_freeze', $this->maker, 'x');

        foreach ([null, $wrong] as $context) {
            try {
                DB::transaction(fn () => app(ElectionLifecycle::class)->transition($election, ElectionStatus::Published, $this->maker, 'x', [], $context));
                $this->fail('Not approved.');
            } catch (InvalidElectionTransition) {
                $this->assertSame(ElectionStatus::Draft, $election->fresh()->status);
            }
        }
    }

    public function test_an_approval_counts_only_for_the_election_it_was_given_for(): void
    {
        $approved = $this->draftElection();
        $other = $this->draftElection();
        $service = app(ApprovalService::class);
        $request = $service->submit(PublishElectionAction::KEY, $approved, [], 'x', $this->maker);
        $request->forceFill(['status' => ApprovalRequest::STATUS_APPROVED, 'decided_by_user_id' => $this->checker->id, 'decided_at' => now(), 'decision_comment' => 'OK'])->save();
        $context = \App\Services\Approvals\ApprovalContext::approved($request->fresh(), $this->maker, $this->checker);

        try {
            DB::transaction(fn () => app(ElectionLifecycle::class)->transition($other, ElectionStatus::Published, $this->checker, 'x', [], $context));
            $this->fail('Another election.');
        } catch (InvalidElectionTransition) {
            $this->assertSame(ElectionStatus::Draft, $other->fresh()->status);
        }
        DB::transaction(fn () => app(ElectionLifecycle::class)->transition($approved, ElectionStatus::Published, $this->checker, 'x', [], $context));
        $this->assertSame(ElectionStatus::Published, $approved->fresh()->status);
    }

    public function test_one_broken_election_does_not_stop_the_others(): void
    {
        $first = $this->publishedElection($this->maker, $this->checker);
        $second = $this->publishedElection($this->maker, $this->checker);
        $this->travelTo($first->nomination_starts_at);
        Election::updating(function (Election $election) use ($first): void {
            if ($election->is($first)) {
                throw new \RuntimeException('broken');
            }
        });

        $this->assertSame(1, app(ElectionLifecycle::class)->advanceAll());
        $this->assertSame([ElectionStatus::Published, ElectionStatus::NominationOpen], [$first->fresh()->status, $second->fresh()->status]);
    }

    public function test_time_driven_steps_follow_the_schedule_to_the_second(): void
    {
        $election = $this->publishedElection($this->maker, $this->checker);
        foreach ([
            ['nomination_starts_at', ElectionStatus::Published, ElectionStatus::NominationOpen],
            ['nomination_ends_at', ElectionStatus::NominationOpen, ElectionStatus::NominationClosed],
            ['scrutiny_at', ElectionStatus::NominationClosed, ElectionStatus::Scrutiny],
        ] as [$field, $before, $after]) {
            $this->travelTo($election->{$field}->subSecond());
            $this->artisan('eams:elections:advance')->assertSuccessful();
            $this->assertSame($before, $election->fresh()->status, $field);
            $this->travelTo($election->{$field});
            $this->artisan('eams:elections:advance')->assertSuccessful();
            $this->artisan('eams:elections:advance')->assertSuccessful();
            $this->assertSame($after, $election->fresh()->status, $field);

            $history = ElectionStatusHistory::query()->where('election_id', $election->id)->latest('id')->first();
            $this->assertNull($history->changed_by_user_id);
            $this->assertSame($election->{$field}->format('Y-m-d\TH:i:s\Z'), $history->metadata['scheduled_at']);
        }

        // Scrutiny and what follows are decisions, not dates.
        $this->travelTo($election->result_at->addYear());
        $this->artisan('eams:elections:advance');
        $this->assertSame(ElectionStatus::Scrutiny, $election->fresh()->status);
        $this->assertSame(5, ElectionStatusHistory::query()->where('election_id', $election->id)->count() + 1, 'One row per step (the factory made the draft).');
    }

    public function test_missed_steps_are_made_one_by_one_after_an_outage(): void
    {
        $election = $this->publishedElection($this->maker, $this->checker);
        $this->travelTo($election->scrutiny_at->addDay());

        $this->assertSame(3, app(ElectionLifecycle::class)->advanceAll());
        $this->assertSame(['published', 'nomination_open', 'nomination_closed', 'scrutiny'], ElectionStatusHistory::query()->where('election_id', $election->id)->orderBy('id')->get()->map(fn ($h) => $h->to_status->value)->all());
        $this->assertSame(0, app(ElectionLifecycle::class)->advanceAll());
    }

    public function test_drafts_and_finished_elections_never_move_by_themselves(): void
    {
        foreach ([ElectionStatus::Draft, ElectionStatus::Scrutiny, ElectionStatus::WithdrawalPeriod, ElectionStatus::VotingClosed, ElectionStatus::Counting, ElectionStatus::ResultPendingApproval, ElectionStatus::ResultPublished, ElectionStatus::Archived] as $status) {
            $this->inStatus($this->draftElection(), $status);
        }
        $this->travelTo('2030-01-01');
        $this->assertSame(0, app(ElectionLifecycle::class)->advanceAll());
    }

    public function test_voting_never_opens_unprepared(): void
    {
        $logs = $this->captureLogs();
        $election = $this->inStatus($this->draftElection(), ElectionStatus::FinalCandidatesPublished);
        $this->travelTo($election->voting_starts_at->addMinute());
        $this->assertSame(['elections.blockers.no_frozen_list', 'elections.blockers.no_ballot'], ElectionLifecycle::votingBlockers($election));
        app(ElectionLifecycle::class)->advanceAll();
        app(ElectionLifecycle::class)->advanceAll();
        $this->assertSame(ElectionStatus::FinalCandidatesPublished, $election->fresh()->status);
        $this->assertCount(1, array_filter($logs->getRecords(), fn ($record) => str_contains($record->message, 'Voting could not be opened')), 'Reported, but not every minute.');

        $this->readyForVoting($election);
        $this->assertSame([], ElectionLifecycle::votingBlockers($election->fresh()));
        app(ElectionLifecycle::class)->advanceAll();
        $this->assertSame(ElectionStatus::VotingOpen, $election->fresh()->status);

        $this->travelTo($election->voting_ends_at);
        app(ElectionLifecycle::class)->advanceAll();
        $this->assertSame(ElectionStatus::VotingClosed, $election->fresh()->status);
    }

    public function test_voting_never_opens_after_its_own_end(): void
    {
        $election = $this->inStatus($this->draftElection(), ElectionStatus::FinalCandidatesPublished);
        $this->readyForVoting($election);
        $this->travelTo($election->voting_ends_at);
        app(ElectionLifecycle::class)->advanceAll();
        $this->assertSame(ElectionStatus::FinalCandidatesPublished, $election->fresh()->status);
    }

    public function test_windows_use_server_time_even_when_the_scheduler_is_late(): void
    {
        $election = $this->publishedElection($this->maker, $this->checker);
        $this->assertFalse(ElectionLifecycle::nominationsOpen($election));
        $this->travelTo($election->nomination_starts_at);
        $this->assertTrue(ElectionLifecycle::nominationsOpen($election->fresh()), 'Open although the scheduler has not run.');
        app(ElectionLifecycle::class)->advanceAll();
        $this->travelTo($election->nomination_ends_at->subSecond());
        $this->assertTrue(ElectionLifecycle::nominationsOpen($election->fresh()));
        $this->travelTo($election->nomination_ends_at);
        $this->assertSame(ElectionStatus::NominationOpen, $election->fresh()->status, 'The scheduler has not run yet.');
        $this->assertFalse(ElectionLifecycle::nominationsOpen($election->fresh()), 'Closed all the same.');

        $draft = $this->draftElection();
        $this->travelTo($draft->nomination_starts_at->addDay());
        $this->assertFalse(ElectionLifecycle::nominationsOpen($draft));

        $voting = $this->inStatus($this->draftElection(), ElectionStatus::VotingOpen);
        foreach ([[$voting->voting_starts_at->subSecond(), false], [$voting->voting_starts_at, true], [$voting->voting_ends_at->subSecond(), true], [$voting->voting_ends_at, false]] as [$at, $open]) {
            $this->travelTo($at);
            $this->assertSame($open, ElectionLifecycle::votingOpen($voting->fresh()), (string) $at);
        }
        $this->assertFalse(ElectionLifecycle::votingOpen($this->inStatus($voting, ElectionStatus::FinalCandidatesPublished)));
    }

    // ---- Announcement --------------------------------------------------------------------

    private function approvedMember(array $user = [], MembershipStatus $status = MembershipStatus::Approved): User
    {
        $account = User::factory()->withMobile()->create($user);
        Member::factory()->approved()->create(['user_id' => $account->id, 'status' => $status]);

        return $account;
    }

    public function test_nothing_is_announced_until_a_channel_is_confirmed(): void
    {
        $member = $this->approvedMember();
        $logs = $this->captureLogs();
        $election = $this->publishedElection($this->maker, $this->checker);

        $this->assertFalse(ElectionAnnouncement::possible());
        Notification::assertNothingSent();
        $this->assertSame(0, AdminActivityLog::query()->where('action', 'election.announced')->count(), 'Can still be sent later.');
        $this->assertCount(1, array_filter($logs->getRecords(), fn ($record) => str_contains($record->message, 'not announced')));

        $this->asAdmin($this->maker)->get("/admin/elections/{$election->id}")->assertOk()->assertSee(route('admin.elections.announce', $election));
        $this->post("/admin/elections/{$election->id}/announce")->assertSessionHas('error', __('elections.errors.no_channel'));

        // Confirmed later: sent once.
        config(['elections.announcement_email' => true]);
        $this->post("/admin/elections/{$election->id}/announce")->assertSessionHas('status', __('elections.announcing'));
        Notification::assertSentToTimes($member, ElectionAnnouncement::class, 1);
        $this->post("/admin/elections/{$election->id}/announce")->assertSessionHas('error', __('elections.errors.not_announceable'));
        Notification::assertSentToTimes($member, ElectionAnnouncement::class, 1);
        $this->get("/admin/elections/{$election->id}")->assertOk()->assertDontSee(route('admin.elections.announce', $election));
    }

    public function test_announcement_goes_once_to_every_approved_member_only(): void
    {
        config(['elections.announcement_email' => true]);
        $members = [$this->approvedMember(), $this->approvedMember()];
        $others = [
            $this->approvedMember([], MembershipStatus::Suspended), $this->approvedMember([], MembershipStatus::Expired), $this->approvedMember([], MembershipStatus::PendingVerification),
            $this->approvedMember(['account_status' => User::STATUS_INACTIVE]), User::factory()->create(),
        ];
        $election = $this->publishedElection($this->maker, $this->checker);

        Notification::assertSentTo($members, ElectionAnnouncement::class);
        Notification::assertNotSentTo([...$others, $this->maker, $this->checker], ElectionAnnouncement::class);
        (new \App\Jobs\AnnounceElection($election->id))->handle(app(\App\Services\Audit\AuditLogger::class));
        Notification::assertSentToTimes($members[0], ElectionAnnouncement::class, 1);
        $this->assertSame(2, AdminActivityLog::query()->where('action', 'election.announced')->sole()->new_value['recipients']);
    }

    public function test_a_draft_is_never_announced(): void
    {
        config(['elections.announcement_email' => true]);
        $this->approvedMember();
        $draft = $this->draftElection();
        (new \App\Jobs\AnnounceElection($draft->id))->handle(app(\App\Services\Audit\AuditLogger::class));
        $this->asAdmin($this->maker)->post("/admin/elections/{$draft->id}/announce")->assertSessionHas('error', __('elections.errors.not_announceable'));
        $this->asAdmin($this->electionOfficer())->post("/admin/elections/{$draft->id}/announce")->assertForbidden();
        Notification::assertNothingSent();
    }

    public function test_nothing_is_announced_when_the_publication_fails(): void
    {
        config(['elections.announcement_email' => true]);
        $this->approvedMember();
        $election = $this->draftElection();
        $request = app(ApprovalService::class)->submit(PublishElectionAction::KEY, $election, [], 'x', $this->maker);
        app(ApprovalService::class)->reject($request, $this->checker, 'No');
        Notification::assertNothingSent();
    }

    public function test_whatsapp_needs_consent_a_template_and_a_real_driver(): void
    {
        $election = $this->draftElection();
        $notification = new ElectionAnnouncement($election);
        $member = $this->approvedMember();
        $consenting = $this->approvedMember();
        (new CommunicationConsent)->forceFill(['user_id' => $consenting->id, 'channel' => 'whatsapp', 'status' => CommunicationConsent::OPTED_IN, 'source' => 'test', 'consented_at' => now()])->save();

        config(['elections.announcement_whatsapp_template' => 'election_announcement']);
        $this->assertSame([], $notification->via($consenting), 'The test driver does not deliver real messages.');

        $driver = \Mockery::mock(\App\Notifications\WhatsApp\WhatsAppDriver::class);
        $driver->shouldReceive('deliversRealMessages')->andReturn(true);
        $manager = \Mockery::mock(\App\Notifications\WhatsApp\WhatsAppManager::class);
        $manager->shouldReceive('driver')->andReturn($driver);
        $this->app->instance(\App\Notifications\WhatsApp\WhatsAppManager::class, $manager);

        $this->assertSame([WhatsAppChannel::class], $notification->via($consenting));
        $this->assertSame([], $notification->via($member), 'No consent, no message.');
        config(['elections.announcement_whatsapp_template' => null]);
        $this->assertSame([], $notification->via($consenting));
        config(['elections.announcement_email' => true]);
        $this->assertSame(['mail'], $notification->via($member));
    }

    public function test_the_email_is_in_the_members_language_with_indian_times(): void
    {
        $election = $this->draftElection(['name_en' => 'National 2027', 'name_hi' => 'राष्ट्रीय 2027', 'code' => 'NEC-2027']);
        $user = User::factory()->create();
        app()->setLocale('en');
        $mail = (new ElectionAnnouncement($election))->toMail($user);
        $this->assertStringContainsString('National 2027', $mail->subject);
        $this->assertStringContainsString('10-01-2027 10:00 AM', implode(' ', $mail->introLines));
        $this->assertStringEndsWith('/elections/NEC-2027', $mail->actionUrl);

        app()->setLocale('hi');
        $this->assertStringContainsString('राष्ट्रीय 2027', (new ElectionAnnouncement($election))->toMail($user)->subject);
    }

    // ---- Public pages -----------------------------------------------------------------------

    public function test_public_pages_show_announced_elections_only(): void
    {
        $draft = $this->draftElection(['code' => 'DRAFT-1', 'name_en' => 'Secret draft']);
        $live = $this->inStatus($this->draftElection(['code' => 'NEC-2027', 'name_en' => 'National 2027', 'rules_en' => '<script>alert(1)</script>']), ElectionStatus::Published);
        $this->inStatus($this->draftElection(['code' => 'OLD-1', 'name_en' => 'Old election']), ElectionStatus::Archived);

        $this->get('/elections')->assertOk()->assertSee('National 2027')->assertSee('Old election')->assertDontSee('Secret draft');
        $this->get('/election-schedule')->assertOk()->assertSee('National 2027')->assertSee('10-01-2027 10:00 AM')->assertDontSee('Secret draft')->assertDontSee('Old election');
        $this->get('/elections/NEC-2027')->assertOk()->assertSee('President post')->assertSee('Test description')->assertSee('11-02-2027 10:00 AM')
            ->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert(1)', false);
        foreach (['/elections/'.$draft->code, '/elections/NOPE-1', '/elections/nec-2027', '/elections/'.$live->id, '/elections/..%2Fadmin'] as $path) {
            $this->get($path)->assertNotFound();
        }
    }

    public function test_public_pages_in_hindi(): void
    {
        $this->inStatus($this->draftElection(['code' => 'NEC-2027', 'name_hi' => 'राष्ट्रीय चुनाव 2027']), ElectionStatus::NominationOpen);
        $this->from('/')->post('/locale', ['locale' => 'hi']);
        foreach (['/elections', '/election-schedule', '/elections/NEC-2027'] as $path) {
            $this->get($path)->assertOk()->assertSee('राष्ट्रीय चुनाव 2027')->assertSee(__('elections.public.schedule', [], 'hi'))->assertDontSee('elections.');
        }
        $this->get('/elections/NEC-2027')->assertSee('अध्यक्ष पद')->assertSee('परीक्षण नियम');
    }
}
