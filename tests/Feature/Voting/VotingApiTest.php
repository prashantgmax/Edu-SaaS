<?php

namespace Tests\Feature\Voting;

use App\Enums\OtpPurpose;
use App\Http\Controllers\Api\V1\VotingController;
use App\Models\Election;
use App\Models\Member;
use App\Models\User;
use App\Models\VoterParticipation;
use App\Models\VotingSession;
use App\Services\Otp\Channels\FakeOtpChannel;
use App\Services\Voting\Voter\ConfirmationReference;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsElections;
use Tests\Concerns\BuildsVoting;
use Tests\Concerns\CapturesLogs;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Roadmap Phase 18, API for the future Android app: the same steps and rules
 * as the website.
 */
class VotingApiTest extends TestCase
{
    use BuildsElections, BuildsVoting, CapturesLogs, CreatesAdmins, RefreshDatabase;

    private Member $asha;

    private Member $ravi;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 06:00:00');
        $this->openVoting();
        [$this->asha, $this->ravi] = $this->voters;
        $this->base = '/api/v1/voting/elections/'.$this->election->code;
    }

    private function as(Member|User $who, array $abilities = ['member']): static
    {
        $this->app['auth']->forgetGuards();
        $user = $who instanceof Member ? $who->user : $who;

        return $this->withToken($user->createToken('phone', $abilities)->plainTextToken);
    }

    private function openedSession(Member $member): string
    {
        $this->as($member)->postJson($this->base.'/code')->assertStatus(202)->assertJsonStructure(['data' => ['otp' => ['channel', 'destination', 'expires_in', 'resend_in']]]);
        $code = (string) FakeOtpChannel::lastCode(OtpPurpose::VotingStepUp);
        $response = $this->postJson($this->base.'/session', ['code' => $code])->assertCreated()->assertJsonStructure(['data' => ['voting_session', 'expires_at', 'idle_seconds']]);
        $this->assertStringNotContainsString($code, (string) $response->getContent());
        $token = (string) $response->json('data.voting_session');
        $this->withHeader(VotingController::HEADER, $token);

        return $token;
    }

    /**
     * @return list<array{contest_id: int, option_id: int}>
     */
    private function choices(int $i = 0, bool $both = false): array
    {
        $choices = [['contest_id' => $this->president->id, 'option_id' => $this->options[$this->president->id][$i]]];

        return $both ? [...$choices, ['contest_id' => $this->secretary->id, 'option_id' => $this->options[$this->secretary->id][$i]]] : $choices;
    }

    private function assertReason(string $reason, int $status, TestResponse $response): void
    {
        $response->assertStatus($status)->assertJson(['success' => false, 'message' => __('voting.errors.'.$reason), 'errors' => ['reason' => [$reason]]]);
    }

    public function test_the_whole_way(): void
    {
        $this->as($this->asha)->getJson('/api/v1/voting/elections')->assertOk()->assertJson(['data' => [[
            'code' => $this->election->code, 'voting_ends_at' => $this->election->voting_ends_at->toIso8601ZuluString(),
            'contests' => [['id' => $this->president->id, 'post' => 'President post', 'voted' => false], ['id' => $this->secretary->id, 'post' => 'Secretary post', 'voted' => false]],
        ]]]);
        $this->openedSession($this->asha);

        $ballot = $this->getJson($this->base.'/ballot')->assertOk();
        $this->assertSame(['President post', 'Secretary post'], array_column($ballot->json('data'), 'post'));
        $this->assertSame($this->options[$this->president->id], array_column($ballot->json('data.0.candidates'), 'option_id'));
        $this->assertSame(['option_id', 'number', 'name', 'membership_id'], array_keys($ballot->json('data.0.candidates.0')));

        $confirm = $this->postJson($this->base.'/confirm', ['choices' => $this->choices(1)])->assertOk();
        $this->assertSame([$this->nominee($this->president, 1)], array_map(fn ($c) => $c['candidate']['name'], $confirm->json('data.chosen')));
        $this->assertSame(['Secretary post'], array_column($confirm->json('data.skipped'), 'post'));
        $this->assertSame(['ballots' => 0, 'voted' => 0, 'rows' => 0], $this->stored());

        $cast = $this->postJson($this->base.'/cast', ['choices' => $this->choices(1), 'confirmation' => $confirm->json('data.confirmation')])->assertCreated();
        $this->assertSame([['contest_id' => $this->president->id, 'post' => 'President post', 'reference' => $cast->json('data.references.0.reference')]], $cast->json('data.references'));
        $this->assertSame(ConfirmationReference::hash($cast->json('data.references.0.reference')), VoterParticipation::query()->sole()->confirmation_reference_hash);
        $this->assertStringNotContainsString('Nominee', (string) $cast->getContent());

        // Sent again by a bad connection: the same answer, one vote.
        $again = $this->postJson($this->base.'/cast', ['choices' => $this->choices(1), 'confirmation' => $confirm->json('data.confirmation')])->assertOk();
        $this->assertSame($cast->json('data.references'), $again->json('data.references'));
        $this->assertSame(['ballots' => 1, 'voted' => 1, 'rows' => 1], $this->stored());

        $this->getJson('/api/v1/voting/elections')->assertOk()->assertJsonPath('data.0.contests.0.voted', true);
        $this->assertSame(['Secretary post'], array_column($this->getJson($this->base.'/ballot')->json('data'), 'post'));
    }

    public function test_only_members_with_a_member_token(): void
    {
        $this->seedRbac();
        foreach (['/api/v1/voting/elections' => 'getJson', $this->base.'/ballot' => 'getJson', $this->base.'/code' => 'postJson', $this->base.'/session' => 'postJson', $this->base.'/confirm' => 'postJson', $this->base.'/cast' => 'postJson'] as $url => $method) {
            $this->app['auth']->forgetGuards();
            $this->flushHeaders()->{$method}($url)->assertUnauthorized();
            $this->as($this->superAdmin(), ['*'])->{$method}($url)->assertForbidden();
            $this->as($this->asha, ['other'])->{$method}($url)->assertForbidden();
        }
        $this->as($this->asha)->getJson('/api/v1/voting/elections')->assertOk();
        $this->asha->user->forceFill(['account_status' => User::STATUS_INACTIVE])->save();
        $this->as($this->asha)->getJson('/api/v1/voting/elections')->assertForbidden();

        // An account without an application
        $this->as(User::factory()->create())->getJson('/api/v1/voting/elections')->assertOk()->assertJson(['data' => []]);
        $this->postJson($this->base.'/code')->assertNotFound();
    }

    public function test_every_rule_has_its_answer(): void
    {
        $session = $this->openedSession($this->asha);
        $confirmation = (string) $this->postJson($this->base.'/confirm', ['choices' => $this->choices()])->json('data.confirmation');

        $this->assertReason('not_confirmed', 422, $this->postJson($this->base.'/cast', ['choices' => $this->choices(1), 'confirmation' => $confirmation]));
        $this->assertReason('not_confirmed', 422, $this->postJson($this->base.'/cast', ['choices' => $this->choices()]));
        $this->assertReason('nothing_chosen', 422, $this->postJson($this->base.'/confirm', []));
        foreach ([
            [['contest_id' => $this->president->id, 'option_id' => $this->options[$this->secretary->id][0]]], [['contest_id' => $this->president->id]], [['contest_id' => 'x', 'option_id' => 1]],
            ['x'], [['contest_id' => $this->president->id, 'option_id' => [1, 2]]], [...$this->choices(0), ...$this->choices(1)],
        ] as $choices) {
            $this->assertReason('invalid_choice', 422, $this->postJson($this->base.'/confirm', ['choices' => $choices]));
        }

        $this->postJson($this->base.'/cast', ['choices' => $this->choices(), 'confirmation' => $confirmation])->assertCreated();
        $this->assertReason('already_voted', 409, $this->postJson($this->base.'/confirm', ['choices' => $this->choices(1)]));

        // Another member with this session; no session; not on the list
        $this->assertReason('session', 403, $this->as($this->ravi)->getJson($this->base.'/ballot'));
        $this->assertReason('session', 403, $this->withHeader(VotingController::HEADER, '')->getJson($this->base.'/ballot'));
        $this->assertReason('not_eligible', 403, $this->as(Member::factory()->approved()->create())->withHeader(VotingController::HEADER, $session)->postJson($this->base.'/code'));

        // Codes
        $this->as($this->ravi)->postJson($this->base.'/session', ['code' => '12'])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson($this->base.'/code')->assertStatus(202);
        $this->postJson($this->base.'/code')->assertStatus(429)->assertHeader('Retry-After');
        $this->postJson($this->base.'/session', ['code' => FakeOtpChannel::lastCode(OtpPurpose::VotingStepUp) === '000000' ? '111111' : '000000'])->assertStatus(422)->assertJsonPath('errors.code.0', __('otp.errors.invalid'));

        // Other elections and times
        $this->getJson('/api/v1/voting/elections/NO-SUCH-ONE/ballot')->assertNotFound();
        $this->getJson('/api/v1/voting/elections/'.Election::factory()->create(['code' => 'DRAFT-1'])->code.'/ballot')->assertNotFound();
        $this->travelTo($this->election->voting_ends_at);
        $this->assertReason('not_open', 409, $this->postJson($this->base.'/code'));
        $this->getJson('/api/v1/voting/elections')->assertOk()->assertJson(['data' => []]);
        $this->assertSame(['ballots' => 1, 'voted' => 1, 'rows' => 1], $this->stored());
    }

    public function test_answers_are_never_stored_and_leave_nothing_behind(): void
    {
        $this->captureLogs();
        $session = $this->openedSession($this->asha);
        $confirm = $this->postJson($this->base.'/confirm', ['choices' => $this->choices(2, both: true)]);
        $confirmation = (string) $confirm->json('data.confirmation');
        $cast = $this->postJson($this->base.'/cast', ['choices' => $this->choices(2, both: true), 'confirmation' => $confirmation]);
        foreach ([$confirm, $cast, $this->getJson('/api/v1/voting/elections')] as $response) {
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        }
        $this->assertGreaterThanOrEqual(32, strlen((string) $confirm->json('data.padding')));

        $option = (string) $this->options[$this->president->id][2];
        foreach (array_diff(array_map(fn (object $row): string => (string) current((array) $row), DB::select('show tables')), ['ballot_records', 'ballot_options']) as $table) {
            $rows = (string) json_encode(DB::table($table)->get());
            foreach ([$option, $session, $confirmation] as $secret) {
                $this->assertStringNotContainsString($secret, $rows, $table);
            }
        }
        foreach ([$option, $session, $confirmation] as $secret) {
            $this->assertLogsDoNotContain($secret);
        }
    }

    public function test_language(): void
    {
        $this->as($this->asha)->withHeader('Accept-Language', 'hi')->getJson($this->base.'/ballot')->assertStatus(403)->assertJson(['message' => __('voting.errors.session', [], 'hi')]);
    }

    public function test_a_session_opened_in_the_app_ends_the_one_on_the_website(): void
    {
        $website = $this->sessionFor($this->asha);
        $this->openedSession($this->asha);
        $this->assertSame(1, VotingSession::query()->where('member_id', $this->asha->id)->whereNull('ended_at')->count());
        $this->assertReason('session', 403, $this->withHeader(VotingController::HEADER, $website)->getJson($this->base.'/ballot'));
    }
}
