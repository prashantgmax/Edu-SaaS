<?php

namespace Tests\Feature\Voting;

use App\Enums\ElectionStatus;
use App\Jobs\NotifyVotingStarted;
use App\Models\AdminActivityLog;
use App\Models\CommunicationConsent;
use App\Models\Election;
use App\Models\Member;
use App\Models\User;
use App\Notifications\Channels\WhatsAppChannel;
use App\Notifications\Voting\VoteRecorded;
use App\Notifications\Voting\VotingStarted;
use App\Notifications\WhatsApp\WhatsAppManager;
use App\Services\Elections\ElectionLifecycle;
use App\Services\Voting\BallotConfirmation;
use App\Services\Voting\BallotPaper;
use App\Services\Voting\Voter\VotingSessionService;
use App\Services\Voting\VotingFlow;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\Concerns\BuildsElections;
use Tests\Concerns\BuildsVoting;
use Tests\Concerns\CapturesLogs;
use Tests\TestCase;

/**
 * SRS §13 "Voting Started" and "Voting Confirmation": channels, recipients,
 * and never a choice.
 */
class VotingNotificationsTest extends TestCase
{
    use BuildsElections, BuildsVoting, CapturesLogs, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 06:00:00');
    }

    private function vote(Member $member, int $i = 1): array
    {
        $token = $this->sessionFor($member);
        $choices = [$this->president->id => $this->options[$this->president->id][$i]];
        $session = DB::transaction(fn () => app(VotingSessionService::class)->requireValid($token, $member->user, $member, $this->election));
        $receipt = app(VotingFlow::class)->cast($member->user, $member, $this->election, $token, $choices, BallotConfirmation::issue($session, new BallotPaper($choices)));

        return $receipt->references;
    }

    // ---- Voting started --------------------------------------------------------------

    public function test_everybody_on_the_frozen_list_is_told_once_when_voting_opens(): void
    {
        Notification::fake();
        $outsider = Member::factory()->approved()->create();
        $this->openVoting();
        $excluded = Member::factory()->approved()->create();
        $inactive = Member::factory()->approved()->create();

        Notification::assertSentTo($this->voters[0]->user, VotingStarted::class, fn (VotingStarted $n, array $channels) => $channels === ['database'] && $n->election->is($this->election));
        Notification::assertSentTo($this->voters[1]->user, VotingStarted::class);
        Notification::assertNotSentTo([$outsider->user, $excluded->user, $inactive->user], VotingStarted::class);
        Notification::assertCount(2);
        $this->assertSame(['recipients' => 2], AdminActivityLog::query()->where('action', 'voting.started_notified')->sole()->new_value);

        // Never twice
        (new NotifyVotingStarted($this->election->id))->handle(app(\App\Services\Audit\AuditLogger::class));
        app(ElectionLifecycle::class)->advanceAll();
        Notification::assertCount(2);
    }

    public function test_excluded_inactive_and_administrator_accounts_are_not_told(): void
    {
        Notification::fake();
        $this->openVoting(voters: 1);
        AdminActivityLog::query()->getQuery()->where('action', 'voting.started_notified')->delete();
        Notification::fake();
        $excluded = Member::factory()->approved()->create();
        $this->addToList($excluded, eligible: false);
        $inactive = Member::factory()->approved()->create();
        $this->addToList($inactive);
        $inactive->user->forceFill(['account_status' => User::STATUS_INACTIVE])->save();
        // Listed in another election only
        $list = $this->list;
        $this->frozenList(Election::factory()->create(), [Member::factory()->approved()->create()]);
        $this->list = $list;

        (new NotifyVotingStarted($this->election->id))->handle(app(\App\Services\Audit\AuditLogger::class));
        Notification::assertSentTo($this->voters[0]->user, VotingStarted::class);
        Notification::assertCount(1);
    }

    public function test_nothing_is_sent_when_voting_is_not_open(): void
    {
        Notification::fake();
        $this->openVoting();
        AdminActivityLog::query()->getQuery()->where('action', 'voting.started_notified')->delete();
        Notification::fake();
        foreach ([ElectionStatus::FinalCandidatesPublished, ElectionStatus::VotingClosed] as $status) {
            $this->inStatus($this->election, $status);
            (new NotifyVotingStarted($this->election->id))->handle(app(\App\Services\Audit\AuditLogger::class));
        }
        $this->inStatus($this->election, ElectionStatus::VotingOpen);
        $this->travelTo($this->election->voting_ends_at);
        (new NotifyVotingStarted($this->election->id))->handle(app(\App\Services\Audit\AuditLogger::class));
        (new NotifyVotingStarted(999999))->handle(app(\App\Services\Audit\AuditLogger::class));
        Notification::assertNothingSent();
    }

    public function test_a_failure_of_the_messages_does_not_keep_voting_closed(): void
    {
        $this->captureLogs();
        Bus::shouldReceive('dispatch')->andThrow(new RuntimeException('queue is down'));
        $this->openVoting();
        $this->assertSame(ElectionStatus::VotingOpen, $this->election->status);
    }

    public function test_channels_of_voting_started(): void
    {
        $this->openVoting(voters: 1);
        $user = $this->voters[0]->user;
        $via = fn (): array => (new VotingStarted($this->election))->via($user->fresh());
        $this->assertSame(['database'], $via());

        config(['voting.started_email' => true]);
        $this->assertSame(['database', 'mail'], $via());
        config(['voting.started_email' => 'true']); // not a decision
        $this->assertSame(['database'], $via());

        // WhatsApp: template, consent and a driver that really delivers — all three
        config(['voting.started_whatsapp_template' => 'voting_started']);
        (new CommunicationConsent)->forceFill(['user_id' => $user->id, 'channel' => 'whatsapp', 'status' => CommunicationConsent::OPTED_IN, 'consented_at' => now(), 'source' => 'test'])->save();
        $this->assertSame(['database'], $via(), 'The fake driver delivers nothing.');
        $this->mock(WhatsAppManager::class, fn ($mock) => $mock->shouldReceive('driver')->andReturn(new class implements \App\Notifications\WhatsApp\WhatsAppDriver
        {
            public function name(): string
            {
                return 'real';
            }

            public function deliversRealMessages(): bool
            {
                return true;
            }

            public function send(\App\Notifications\WhatsApp\WhatsAppMessage $message): \App\Notifications\WhatsApp\WhatsAppSendResult
            {
                throw new RuntimeException('not in this test');
            }
        }));
        $this->assertSame(['database', WhatsAppChannel::class], $via());
        $this->assertSame(['database'], (new VotingStarted($this->election))->via(Member::factory()->approved()->create()->user), 'Without consent.');
        config(['voting.started_whatsapp_template' => '']);
        $this->assertSame(['database'], $via());
    }

    public function test_the_website_shows_a_fixed_label(): void
    {
        $this->openVoting(voters: 1);
        $this->vote($this->voters[0]);
        foreach (['en', 'hi'] as $locale) {
            $this->voters[0]->user->forceFill(['locale' => $locale])->save();
            $this->app['auth']->forgetGuards();
            $this->actingAs($this->voters[0]->user->fresh(), 'web')->get('/member/notifications')->assertOk()
                ->assertSee(__('member.notifications.events.voting_started', [], $locale))->assertSee(__('member.notifications.events.vote_recorded', [], $locale))->assertDontSee('Nominee');
        }
    }

    // ---- Voting confirmation -----------------------------------------------------------

    public function test_the_confirmation_contains_no_choice_no_post_and_no_reference(): void
    {
        $this->openVoting();
        $references = [];
        foreach ([0, 1] as $i) {
            $references[$i] = $this->vote($this->voters[$i], $i)[$this->president->id];
        }

        $texts = [];
        foreach ([0, 1] as $i) {
            $user = $this->voters[$i]->user;
            $this->assertSame(['database', 'mail'], (new VoteRecorded($this->election))->via($user));
            $row = $user->notifications()->where('type', VoteRecorded::class)->sole();
            $this->assertSame(['event' => 'vote_recorded', 'election_id' => $this->election->id], $row->data);
            foreach (['en', 'hi'] as $locale) {
                app()->setLocale($locale);
                $texts[$locale][$i] = (string) (new VoteRecorded($this->election))->toMail($user)->render().json_encode((new VoteRecorded($this->election))->toMail($user)->toArray()).$row->toJson();
            }
        }
        foreach ($texts as $perLocale) {
            foreach ($perLocale as $i => $text) {
                foreach ([$references[$i], 'Nominee', 'President post', 'अध्यक्ष पद', (string) $this->options[$this->president->id][$i]] as $private) {
                    $this->assertStringNotContainsString($private, $text);
                }
            }
            // Whatever was chosen, the message is the same.
            $strip = fn (string $text): string => (string) preg_replace('/"(id|notifiable_id|created_at|updated_at)":("[^"]*"|\d+)/', '', $text);
            $this->assertSame($strip($perLocale[0]), $strip($perLocale[1]));
        }
        $this->assertSame(['election'], array_map(fn ($p) => $p->getName(), (new \ReflectionClass(VoteRecorded::class))->getConstructor()->getParameters()), 'It is not given anything else.');
    }

    public function test_email_can_be_switched_off(): void
    {
        $this->openVoting(voters: 1);
        config(['voting.confirmation_email' => false]);
        $this->assertSame(['database'], (new VoteRecorded($this->election))->via($this->voters[0]->user));
    }

    public function test_the_queued_message_holds_nothing_but_the_election(): void
    {
        $this->openVoting(voters: 1);
        config(['queue.default' => 'database']);
        $this->assertInstanceOf(ShouldQueue::class, new VoteRecorded($this->election));
        $reference = $this->vote($this->voters[0])[$this->president->id];

        $jobs = (string) json_encode(DB::table('jobs')->get());
        $this->assertStringContainsString('VoteRecorded', $jobs, 'The capture works.');
        foreach ([$reference, (string) $this->options[$this->president->id][1], 'Nominee', 'BallotPaper'] as $private) {
            $this->assertStringNotContainsString($private, $jobs);
        }
    }

    public function test_the_vote_stands_if_the_message_cannot_be_sent(): void
    {
        $this->openVoting(voters: 1);
        $this->captureLogs();
        Notification::shouldReceive('send')->andThrow(new RuntimeException('mail is down'));
        $this->assertCount(1, $this->vote($this->voters[0]));
        $this->assertSame(['ballots' => 1, 'voted' => 1, 'rows' => 1], $this->stored());
        $this->assertLogsDoNotContain((string) $this->options[$this->president->id][1]);
    }

    public function test_a_refused_vote_sends_nothing(): void
    {
        $this->openVoting(voters: 1);
        $this->vote($this->voters[0]);
        Notification::fake();
        $this->assertThrows(fn () => $this->vote($this->voters[0], 2));
        Notification::assertNothingSent();
    }
}
