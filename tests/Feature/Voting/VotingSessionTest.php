<?php

namespace Tests\Feature\Voting;

use App\Enums\OtpPurpose;
use App\Models\Election;
use App\Models\Member;
use App\Models\OtpVerification;
use App\Models\VotingSession;
use App\Services\Auth\StepUpVerificationService;
use App\Services\Otp\Channels\FakeOtpChannel;
use App\Services\Otp\OtpService;
use App\Services\Voting\Voter\VoterEligibilityService;
use App\Services\Voting\Voter\VotingSessionService;
use App\Services\Voting\VotingDenied;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsElections;
use Tests\Concerns\BuildsVoting;
use Tests\Concerns\CapturesLogs;
use Tests\TestCase;

/**
 * Voting sessions (SRS §11.1 steps 1 and 2): a fresh step-up code of the same
 * person for the same election, once; short; hashed.
 */
class VotingSessionTest extends TestCase
{
    use BuildsElections, BuildsVoting, CapturesLogs, RefreshDatabase;

    private Member $asha;

    private Member $ravi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 06:00:00');
        $this->openVoting();
        [$this->asha, $this->ravi] = $this->voters;
    }

    private function open(OtpVerification $stepUp, ?Member $member = null, ?Election $election = null): array
    {
        $member ??= $this->asha;

        return app(VotingSessionService::class)->open($member->user, $member, $election ?? $this->election, $stepUp, '203.0.113.9', 'Test browser');
    }

    private function assertDenied(string $key, callable $step): void
    {
        $open = VotingSession::query()->whereNull('ended_at')->count();
        try {
            $step();
            $this->fail("Expected {$key}.");
        } catch (VotingDenied $denied) {
            $this->assertSame($key, $denied->messageKey);
        }
        $this->assertSame($open, VotingSession::query()->whereNull('ended_at')->count());
    }

    private function valid(string $token, ?Member $member = null, ?Election $election = null): VotingSession
    {
        $member ??= $this->asha;

        return DB::transaction(fn () => app(VotingSessionService::class)->requireValid($token, $member->user, $member, $election ?? $this->election));
    }

    public function test_only_the_hash_of_the_token_is_stored(): void
    {
        $this->captureLogs();
        ['session' => $session, 'token' => $token] = $this->open($this->stepUp($this->asha->user));

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
        $this->assertNotSame($token, $session->session_token_hash);
        $this->assertStringNotContainsString($token, (string) json_encode(DB::table('voting_sessions')->get()));
        $this->assertLogsDoNotContain($token);
        $this->assertArrayNotHasKey('session_token_hash', $session->toArray());
        $this->assertSame([$this->asha->id, $this->asha->user_id, $this->election->id], [$session->member_id, $session->user_id, $session->election_id]);
        $this->assertTrue($this->valid($token)->is($session));
    }

    public function test_the_step_up_code_must_be_verified_and_belong_to_this_person_and_election(): void
    {
        $service = app(StepUpVerificationService::class);

        // Sent but not verified.
        $service->start($this->asha->user, 'election', $this->election->id, null);
        $unverified = OtpVerification::query()->latest('id')->firstOrFail();
        $this->assertDenied('voting.errors.step_up', fn () => $this->open($unverified));
        // Withdrawn, never verified.
        $unverified->forceFill(['consumed_at' => now()])->save();
        $this->assertDenied('voting.errors.step_up', fn () => $this->open($unverified));

        // Somebody else's.
        $ravis = $this->stepUp($this->ravi->user);
        $this->assertDenied('voting.errors.step_up', fn () => $this->open($ravis));

        // Another election, another kind of scope, another purpose.
        $this->assertDenied('voting.errors.step_up', fn () => $this->open($this->stepUp($this->asha->user, Election::factory()->create())));
        $service->start($this->asha->user, 'account', $this->election->id, null);
        $scope = $service->verify($this->asha->user, (string) FakeOtpChannel::lastCode(OtpPurpose::VotingStepUp), 'account', $this->election->id);
        $this->assertDenied('voting.errors.step_up', fn () => $this->open($scope));
        $purpose = $this->stepUp($this->asha->user);
        $purpose->forceFill(['purpose' => OtpPurpose::Login->value])->save();
        $this->assertDenied('voting.errors.step_up', fn () => $this->open($purpose));

        $this->open($ravis, $this->ravi);
    }

    public function test_a_step_up_code_opens_one_session_and_only_soon(): void
    {
        config(['voting.step_up_max_age_minutes' => 5]);
        $stepUp = $this->stepUp($this->asha->user);
        $this->travel(5)->minutes();
        $this->assertDenied('voting.errors.step_up', fn () => $this->open($stepUp));

        $stepUp = $this->stepUp($this->asha->user);
        $this->travel(4)->minutes();
        $this->open($stepUp);
        $this->assertDenied('voting.errors.step_up', fn () => $this->open($stepUp));
        $this->assertSame(1, VotingSession::query()->count());
        $this->assertSame(['scope', 'scope_id'], array_values(array_intersect(['scope', 'scope_id'], array_keys($stepUp->fresh()->context))), 'The scope of the code stays.');
    }

    public function test_a_code_verified_by_the_service_works_once_only(): void
    {
        $service = app(StepUpVerificationService::class);
        $service->start($this->asha->user, 'election', $this->election->id, null);
        $code = (string) FakeOtpChannel::lastCode(OtpPurpose::VotingStepUp);
        $service->verify($this->asha->user, $code, 'election', $this->election->id);
        $this->assertThrows(fn () => $service->verify($this->asha->user, $code, 'election', $this->election->id));
        $this->assertNull(app(OtpService::class)->activeChallenge(OtpPurpose::VotingStepUp, StepUpVerificationService::identifier($this->asha->user)));
    }

    public function test_only_eligible_members_during_voting(): void
    {
        $outsider = Member::factory()->approved()->create();
        $this->assertDenied('voting.errors.not_eligible', fn () => $this->open($this->stepUp($outsider->user), $outsider));
        $this->assertNull(app(VoterEligibilityService::class)->entry($this->election, $outsider));
        $this->assertNotNull(app(VoterEligibilityService::class)->entry($this->election, $this->asha));

        // Not through somebody else's account.
        $this->assertDenied('voting.errors.not_eligible', fn () => app(VotingSessionService::class)->open($outsider->user, $this->asha, $this->election, $this->stepUp($outsider->user)));

        $stepUp = $this->stepUp($this->asha->user);
        $this->travelTo($this->election->voting_ends_at);
        $this->assertDenied('voting.errors.not_open', fn () => $this->open($stepUp));
        $this->travelTo($this->election->voting_starts_at->subSecond());
        $this->assertDenied('voting.errors.not_open', fn () => $this->open($stepUp));
    }

    public function test_a_session_is_short_and_never_outlives_voting(): void
    {
        config(['voting.session_minutes' => 15]);
        ['token' => $token] = $this->open($this->stepUp($this->asha->user));
        $this->travel(15 * 60 - 1)->seconds();
        $this->valid($token);
        $this->travel(1)->seconds();
        $this->assertDenied('voting.errors.session', fn () => $this->valid($token));

        $this->travelTo($this->election->voting_ends_at->subMinutes(3));
        ['session' => $session] = $this->open($this->stepUp($this->asha->user));
        $this->assertTrue($session->fresh()->expires_at->equalTo($this->election->voting_ends_at));
    }

    public function test_a_session_that_is_not_used_goes_idle(): void
    {
        config(['voting.session_minutes' => 15, 'voting.idle_minutes' => 5]);
        $service = app(VotingSessionService::class);
        ['token' => $token] = $this->open($this->stepUp($this->asha->user));

        $this->travel(5 * 60 - 1)->seconds();
        $session = $this->valid($token);
        $this->assertSame(1, $service->secondsLeft($session));
        $service->touch($session);
        $this->assertSame(300, $service->secondsLeft($session));
        $this->travel(5 * 60 - 1)->seconds();
        $service->touch($this->valid($token));

        // Being used never makes it longer than its time.
        $this->travel(5 * 60 - 1)->seconds();
        $this->assertSame(1, $service->secondsLeft($this->valid($token)));
        $service->touch($this->valid($token));
        $this->assertSame(3, $service->secondsLeft($this->valid($token)));
        $this->travel(3)->seconds();
        $this->assertDenied('voting.errors.session', fn () => $this->valid($token));

        ['token' => $token] = $this->open($this->stepUp($this->asha->user));
        $this->travel(5)->minutes();
        $this->assertDenied('voting.errors.session', fn () => $this->valid($token));
        $this->assertDenied('voting.errors.session', fn () => $this->castVote($this->asha, [$this->president->id => $this->options[$this->president->id][0]], $token));
    }

    public function test_signing_out_ends_voting(): void
    {
        ['token' => $token] = $this->open($this->stepUp($this->asha->user));
        ['token' => $ravis] = $this->open($this->stepUp($this->ravi->user), $this->ravi);
        $this->actingAs($this->asha->user, 'web')->post('/logout')->assertRedirect();

        $this->assertDenied('voting.errors.session', fn () => $this->valid($token));
        $this->valid($ravis, $this->ravi);

        $api = $this->ravi->user->createToken('phone', ['member'])->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($api)->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertDenied('voting.errors.session', fn () => $this->valid($ravis, $this->ravi));
    }

    public function test_a_new_session_ends_the_earlier_one(): void
    {
        ['token' => $first] = $this->open($this->stepUp($this->asha->user));
        ['token' => $ravis] = $this->open($this->stepUp($this->ravi->user), $this->ravi);
        ['token' => $second] = $this->open($this->stepUp($this->asha->user));

        $this->assertDenied('voting.errors.session', fn () => $this->valid($first));
        $this->valid($second);
        $this->valid($ravis, $this->ravi);

        app(VotingSessionService::class)->end($this->valid($second));
        $this->assertDenied('voting.errors.session', fn () => $this->valid($second));
        $this->assertDenied('voting.errors.session', fn () => $this->castVote($this->asha, [$this->president->id => $this->options[$this->president->id][0]], $second));
    }

    public function test_a_session_is_worth_nothing_to_anybody_else(): void
    {
        ['token' => $token, 'session' => $session] = $this->open($this->stepUp($this->asha->user));

        foreach (['', 'x', strtoupper($token), substr($token, 0, 63), $session->session_token_hash, bin2hex(random_bytes(32))] as $wrong) {
            $this->assertDenied('voting.errors.session', fn () => $this->valid($wrong));
        }
        $this->assertDenied('voting.errors.session', fn () => $this->valid($token, $this->ravi));
        $this->assertDenied('voting.errors.session', fn () => $this->valid($token, null, Election::factory()->create()));
        $this->assertDenied('voting.errors.session', fn () => $this->castVote($this->ravi, [$this->president->id => $this->options[$this->president->id][0]], $token));

        // Same member, but the session of another account, or without step-up.
        DB::table('voting_sessions')->where('id', $session->id)->update(['user_id' => $this->ravi->user_id]);
        $this->assertDenied('voting.errors.session', fn () => $this->valid($token));
        DB::table('voting_sessions')->where('id', $session->id)->update(['user_id' => $this->asha->user_id, 'member_id' => $this->ravi->id]);
        $this->assertDenied('voting.errors.session', fn () => $this->valid($token));
        DB::table('voting_sessions')->where('id', $session->id)->update(['member_id' => $this->asha->id]);
        $this->assertTrue($this->valid($token)->is($session));
        DB::table('voting_sessions')->where('id', $session->id)->update(['step_up_verified_at' => null]);
        $this->assertDenied('voting.errors.session', fn () => $this->valid($token));
    }
}
