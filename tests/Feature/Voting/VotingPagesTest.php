<?php

namespace Tests\Feature\Voting;

use App\Enums\ElectionStatus;
use App\Enums\OtpPurpose;
use App\Http\Controllers\Member\VotingController;
use App\Models\Election;
use App\Models\Member;
use App\Models\User;
use App\Models\VoterParticipation;
use App\Models\VotingSession;
use App\Notifications\Voting\VoteRecorded;
use App\Services\Otp\Channels\FakeOtpChannel;
use App\Services\Voting\Ballot\AnonymousBallotStore;
use App\Services\Voting\Ballot\BallotStoreFailed;
use App\Services\Voting\Voter\ConfirmationReference;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PDOException;
use Tests\Concerns\BuildsElections;
use Tests\Concerns\BuildsVoting;
use Tests\Concerns\CapturesLogs;
use Tests\TestCase;

/**
 * Roadmap Phase 18 on the website: login → code → eligibility → ballot →
 * confirmation → submission → reference (SRS §11.1).
 */
class VotingPagesTest extends TestCase
{
    use BuildsElections, BuildsVoting, CapturesLogs, RefreshDatabase;

    private Member $asha;

    private Member $ravi;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 06:00:00');
        $this->openVoting();
        [$this->asha, $this->ravi] = $this->voters;
        $this->base = '/member/voting/'.$this->election->code;
    }

    private function asMember(Member|User $who): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs(($who instanceof Member ? $who->user : $who)->fresh(), 'web');
    }

    private function withSessionOf(Member $member, string $token): static
    {
        return $this->asMember($member)->withCookie(VotingController::COOKIE, $token)->withCredentials();
    }

    /**
     * Through the pages: code requested, sent, entered.
     */
    private function verified(Member $member): string
    {
        $this->asMember($member)->post($this->base.'/code')->assertRedirect(route('member.voting.show', $this->election->code))->assertSessionHas('status');
        $response = $this->post($this->base.'/verify', ['code' => (string) FakeOtpChannel::lastCode(OtpPurpose::VotingStepUp)])
            ->assertRedirect(route('member.voting.ballot', $this->election->code));

        return (string) $response->getCookie(VotingController::COOKIE)->getValue();
    }

    /**
     * @param  array<int, mixed>  $choices
     */
    private function confirmPage(array $choices): TestResponse
    {
        return $this->post($this->base.'/confirm', ['choices' => $choices]);
    }

    private function confirmationOf(TestResponse $page): string
    {
        $this->assertSame(1, preg_match('/name="confirmation" value="([0-9a-f.]+)"/', (string) $page->getContent(), $match));

        return $match[1];
    }

    private function submit(array $choices, string $confirmation): TestResponse
    {
        return $this->post($this->base.'/cast', ['choices' => $choices, 'confirmation' => $confirmation]);
    }

    private function choice(int $i = 0, bool $both = false): array
    {
        return [$this->president->id => $this->options[$this->president->id][$i]] + ($both ? [$this->secretary->id => $this->options[$this->secretary->id][$i]] : []);
    }

    private function confirmations(): int
    {
        return $this->asha->user->notifications()->where('type', VoteRecorded::class)->count();
    }

    private function assertNothingStored(): void
    {
        $this->assertSame(['ballots' => 0, 'voted' => 0, 'rows' => 0], $this->stored());
    }

    // ---- The way through ------------------------------------------------------------

    public function test_an_eligible_member_votes_step_by_step(): void
    {
        $this->asMember($this->asha)->get('/member')->assertOk()->assertSee(__('voting.vote_now'))->assertSee(route('member.voting.show', $this->election->code));
        $this->get('/member/elections')->assertOk()->assertSee(route('member.voting.show', $this->election->code));
        $this->get('/member/voting')->assertOk()->assertSee(__('voting.vote_now'));

        // 1. Identity
        $this->get($this->base)->assertOk()->assertSee(__('voting.verify.send'))->assertDontSee('name="code"', false);
        $this->get($this->base.'/ballot')->assertRedirect(route('member.voting.show', $this->election->code));
        $token = $this->verified($this->asha);
        $this->withSessionOf($this->asha, $token)->get($this->base)->assertOk()->assertSee(__('voting.to_ballot'));

        // 2. Ballot by post, in the order of the ballot, nothing selected
        $page = $this->get($this->base.'/ballot')->assertOk()->assertSeeInOrder(['President post', $this->nominee($this->president, 0), $this->nominee($this->president, 1), $this->nominee($this->president, 2), 'Secretary post', $this->nominee($this->secretary, 0)]);
        $this->assertSame(2, substr_count((string) $page->getContent(), 'value="" checked'));
        $this->assertSame(2, substr_count((string) $page->getContent(), ' checked'));

        // 3. Confirmation screen: shows the choice, stores nothing
        $before = DB::table('voting_sessions')->count();
        $page = $this->confirmPage($this->choice(1))->assertOk()
            ->assertSee($this->nominee($this->president, 1))->assertDontSee($this->nominee($this->president, 0))->assertDontSee('Nominee Alpha S')
            ->assertSee(__('voting.confirm.skipped'))->assertSee(__('voting.confirm.warning'));
        $this->assertNothingStored();
        $this->assertSame($before, DB::table('voting_sessions')->count());

        // 4. Submission and reference
        $done = $this->submit($this->choice(1), $this->confirmationOf($page))->assertOk()->assertSee(__('voting.done.recorded'))->assertSee('President post')
            ->assertDontSee($this->nominee($this->president, 1))->assertDontSee('Secretary post')->assertSee(__('voting.done.more'));
        $this->assertSame(1, preg_match('/VOTE(-[0-9A-HJKMNP-TV-Z]{4}){4}/', (string) $done->getContent(), $reference));
        $this->assertSame(ConfirmationReference::hash($reference[0]), VoterParticipation::query()->sole()->confirmation_reference_hash);
        $this->assertSame($this->options[$this->president->id][1], (int) DB::table('ballot_records')->value('ballot_option_id'));

        // 5. The other post later, then nothing is left
        $page = $this->get($this->base.'/ballot')->assertOk()->assertDontSee('Nominee Alpha P')->assertSee('Nominee Alpha S');
        $other = [$this->secretary->id => $this->options[$this->secretary->id][2]];
        $this->submit($other, $this->confirmationOf($this->confirmPage($other)))->assertOk()->assertDontSee(__('voting.done.more'));
        $this->get($this->base.'/ballot')->assertRedirect(route('member.voting.show', $this->election->code));
        $this->get($this->base)->assertOk()->assertSee(__('voting.all_voted'))->assertDontSee(__('voting.verify.send'));
        $this->get('/member/voting')->assertOk()->assertDontSee(__('voting.vote_now'));
        $this->get('/member')->assertDontSee(__('voting.vote_now'));
        $this->assertSame(['ballots' => 2, 'voted' => 2, 'rows' => 2], $this->stored());
    }

    public function test_both_posts_in_one_submission_in_hindi(): void
    {
        $this->asha->user->forceFill(['locale' => 'hi'])->save();
        $token = $this->verified($this->asha);
        $this->withSessionOf($this->asha, $token);
        $this->get($this->base.'/ballot')->assertOk()->assertSee('अध्यक्ष पद')->assertSee(__('voting.ballot.not_now', [], 'hi'))->assertDontSee('voting.');
        $page = $this->confirmPage($this->choice(0, both: true))->assertOk()->assertSee(__('voting.confirm.submit', [], 'hi'))->assertDontSee(__('voting.confirm.skipped', [], 'hi'))->assertDontSee('voting.');
        $done = $this->submit($this->choice(0, both: true), $this->confirmationOf($page))->assertOk()->assertSee(__('voting.done.title', [], 'hi'))->assertDontSee('voting.');
        $this->assertSame(2, preg_match_all('/VOTE(-[0-9A-HJKMNP-TV-Z]{4}){4}/', (string) $done->getContent()));
        $this->assertSame(['ballots' => 2, 'voted' => 2, 'rows' => 2], $this->stored());
    }

    // ---- Step-up --------------------------------------------------------------------

    public function test_no_step_works_without_the_code(): void
    {
        $this->asMember($this->asha);
        $start = route('member.voting.show', $this->election->code);
        $this->get($this->base.'/ballot')->assertRedirect($start);
        $this->confirmPage($this->choice())->assertRedirect($start);
        $this->submit($this->choice(), str_repeat('a', 64).'.'.str_repeat('b', 64))->assertRedirect($start);
        $this->postJson($this->base.'/stay')->assertStatus(403)->assertJson(['seconds' => 0]);
        foreach (['', '123', 'abcdef', '1234567'] as $wrong) {
            $this->post($this->base.'/verify', ['code' => $wrong])->assertSessionHasErrors('code');
        }
        $this->post($this->base.'/verify', ['code' => '000000'])->assertSessionHasErrors('code')->assertCookieMissing(VotingController::COOKIE);
        $this->assertSame(0, VotingSession::query()->count());
        $this->assertNothingStored();
    }

    public function test_the_code_is_for_this_member_and_election_and_limited(): void
    {
        $this->asMember($this->asha)->post($this->base.'/code')->assertSessionHas('status');
        $code = (string) FakeOtpChannel::lastCode(OtpPurpose::VotingStepUp);
        $this->get($this->base)->assertOk()->assertSee('name="code"', false)->assertDontSee($code);
        // A code for another election is not asked for here.
        $context = DB::table('otp_verifications')->latest('id')->value('context');
        DB::table('otp_verifications')->update(['context' => json_encode(['scope' => 'election', 'scope_id' => '999999'])]);
        $this->get($this->base)->assertOk()->assertDontSee('name="code"', false)->assertSee(__('voting.verify.send'));
        $this->post($this->base.'/verify', ['code' => $code])->assertSessionHasErrors('code');
        DB::table('otp_verifications')->update(['context' => $context, 'attempts' => 0]);

        // Again too soon
        $this->post($this->base.'/code')->assertSessionHas('error');
        // Somebody else's code
        $this->asMember($this->ravi)->post($this->base.'/verify', ['code' => $code])->assertSessionHasErrors('code');
        // Five wrong attempts use it up
        $this->asMember($this->asha);
        foreach (range(1, 5) as $i) {
            $this->post($this->base.'/verify', ['code' => $code === '111111' ? '222222' : '111111'])->assertSessionHasErrors('code');
        }
        $this->post($this->base.'/verify', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertSame(0, VotingSession::query()->count());
    }

    public function test_many_voters_behind_one_internet_address_all_get_a_code(): void
    {
        config(['otp.daily_limit_per_ip' => 1]);
        foreach ([$this->asha, $this->ravi] as $member) {
            $this->verified($member);
        }
        $this->assertSame(2, VotingSession::query()->whereNull('ended_at')->count());
    }

    public function test_the_session_cookie_is_protected_and_the_sign_in_session_is_renewed(): void
    {
        config(['session.secure' => true]);
        $name = (string) config('session.cookie');
        $id = (string) $this->asMember($this->asha)->post($this->base.'/code')->getCookie($name)->getValue();
        $this->withCookie($name, $id);
        $this->assertSame($id, $this->get($this->base)->getCookie($name)->getValue(), 'The same browser session.');
        $response = $this->post($this->base.'/verify', ['code' => (string) FakeOtpChannel::lastCode(OtpPurpose::VotingStepUp)]);
        $cookie = $response->getCookie(VotingController::COOKIE);

        $this->assertTrue($cookie->isHttpOnly() && $cookie->isSecure());
        $this->assertSame(['strict', '/member/voting'], [$cookie->getSameSite(), $cookie->getPath()]);
        $this->assertNotSame($id, $response->getCookie($name)->getValue());
        $this->assertStringNotContainsString((string) $cookie->getValue(), (string) json_encode(session()->all()));
        $this->assertStringNotContainsString((string) $cookie->getValue(), (string) $response->getCookie(VotingController::COOKIE, false)->getValue(), 'Encrypted in the browser.');
    }

    // ---- Sessions -------------------------------------------------------------------

    public function test_an_expired_or_idle_session_needs_a_new_code(): void
    {
        config(['voting.session_minutes' => 15, 'voting.idle_minutes' => 5]);
        $token = $this->verified($this->asha);
        $this->withSessionOf($this->asha, $token)->postJson($this->base.'/stay')->assertOk()->assertJson(['seconds' => 300]);
        $confirmation = $this->confirmationOf($this->confirmPage($this->choice())->assertOk());

        $this->travel(5)->minutes();
        $start = route('member.voting.show', $this->election->code);
        $this->get($this->base.'/ballot')->assertRedirect($start)->assertSessionHas('error', __('voting.errors.session'));
        $this->submit($this->choice(), $confirmation)->assertRedirect($start);
        $this->postJson($this->base.'/stay')->assertStatus(403);
        $this->assertNothingStored();

        // Used regularly, it lasts its full time and no longer.
        $token = $this->verified($this->asha);
        $this->withSessionOf($this->asha, $token);
        foreach (range(1, 3) as $i) {
            $this->travel(4)->minutes();
            $this->postJson($this->base.'/stay')->assertOk();
        }
        $this->travel(3)->minutes();
        $this->postJson($this->base.'/stay')->assertStatus(403);
        $this->get($this->base)->assertOk()->assertSee(__('voting.verify.send'))->assertDontSee(__('voting.errors.session'));
        $this->get($this->base.'?ended=1')->assertOk()->assertSee(__('voting.errors.session'));
    }

    public function test_leaving_ends_the_session(): void
    {
        $token = $this->verified($this->asha);
        $this->withSessionOf($this->asha, $token)->post($this->base.'/leave')->assertRedirect(route('member.voting.index'))->assertCookieExpired(VotingController::COOKIE);
        $this->get($this->base.'/ballot')->assertRedirect(route('member.voting.show', $this->election->code));
        $this->assertSame(0, VotingSession::query()->whereNull('ended_at')->count());
    }

    public function test_a_session_belongs_to_one_member_and_one_election(): void
    {
        $token = $this->verified($this->asha);
        $confirmation = $this->confirmationOf($this->withSessionOf($this->asha, $token)->post($this->base.'/confirm', ['choices' => $this->choice()]));

        $this->withSessionOf($this->ravi, $token)->get($this->base.'/ballot')->assertRedirect(route('member.voting.show', $this->election->code));
        $this->submit($this->choice(), $confirmation)->assertRedirect(route('member.voting.show', $this->election->code));
        $this->post($this->base.'/leave');
        $this->withSessionOf($this->asha, $token)->get($this->base.'/ballot')->assertOk();
        $this->assertNothingStored();
    }

    // ---- Who and when ---------------------------------------------------------------

    public function test_only_members_on_the_frozen_list(): void
    {
        $outsider = Member::factory()->approved()->create();
        $excluded = Member::factory()->approved()->create();
        $this->addToList($excluded, eligible: false);
        $token = $this->verified($this->asha);

        foreach ([$outsider, $excluded] as $member) {
            $this->withSessionOf($member, $token)->get($this->base)->assertOk()->assertSee(__('voting.errors.not_eligible'))->assertDontSee(__('voting.verify.send'));
            $this->post($this->base.'/code')->assertSessionHas('error', __('voting.errors.not_eligible'));
            $this->post($this->base.'/verify', ['code' => '123456'])->assertSessionHas('error', __('voting.errors.not_eligible'));
            $this->get($this->base.'/ballot')->assertRedirect();
            $this->confirmPage($this->choice())->assertRedirect();
            $this->submit($this->choice(), 'x')->assertRedirect();
            $this->get('/member/voting')->assertDontSee(__('voting.vote_now'));
            $this->get('/member/elections')->assertDontSee(__('voting.vote_now'));
        }
        $this->assertNothingStored();

        // Accounts without an application, administrators and guests
        $this->asMember(User::factory()->create())->get($this->base)->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->app['auth']->guard('web')->logout();
        $this->get($this->base)->assertRedirect(route('login'));
        $this->post($this->base.'/cast')->assertRedirect(route('login'));
    }

    public function test_before_and_after_the_window(): void
    {
        $token = $this->verified($this->asha);
        $confirmation = $this->confirmationOf($this->withSessionOf($this->asha, $token)->post($this->base.'/confirm', ['choices' => $this->choice()]));
        VotingSession::query()->update(['expires_at' => $this->election->voting_ends_at->addYear()]); // only the window decides here

        foreach ([[$this->election->voting_starts_at->subSecond(), __('voting.starts_at', ['time' => '09-02-2027 10:00 AM'])], [$this->election->voting_ends_at, __('voting.ended_at', ['time' => '11-02-2027 10:00 AM'])]] as [$moment, $text]) {
            $this->travelTo($moment);
            $this->get($this->base)->assertOk()->assertSee(__('voting.errors.not_open'))->assertSee($text)->assertDontSee(__('voting.verify.send'));
            $this->post($this->base.'/code')->assertSessionHas('error', __('voting.errors.not_open'));
            $this->get($this->base.'/ballot')->assertRedirect();
            $this->confirmPage($this->choice())->assertRedirect();
            $this->submit($this->choice(), $confirmation)->assertRedirect(route('member.voting.show', $this->election->code))->assertSessionHas('error', __('voting.errors.not_open'));
            $this->get('/member/voting')->assertDontSee(__('voting.vote_now'));
            $this->assertNothingStored();
        }

        $this->travelTo($this->election->voting_ends_at->subSecond());
        $this->submit($this->choice(), $confirmation)->assertOk();
    }

    public function test_elections_that_do_not_exist_for_members(): void
    {
        $this->asMember($this->asha);
        foreach (['/member/voting/NO-SUCH-ONE', '/member/voting/'.Election::factory()->create(['code' => 'DRAFT-1'])->code] as $url) {
            $this->get($url)->assertNotFound();
            $this->post($url.'/cast')->assertNotFound();
        }
        foreach ([ElectionStatus::ResultPublished, ElectionStatus::Archived] as $status) {
            $this->get('/member/voting/'.Election::factory()->create(['status' => $status])->code)->assertNotFound();
        }
    }

    // ---- Choices --------------------------------------------------------------------

    public function test_choices_that_are_not_on_the_ballot(): void
    {
        $token = $this->verified($this->asha);
        $this->withSessionOf($this->asha, $token);
        $ballot = route('member.voting.ballot', $this->election->code);

        foreach ([
            [[], 'nothing_chosen'], [[$this->president->id => ''], 'nothing_chosen'],
            [[$this->president->id => $this->options[$this->secretary->id][0]], 'invalid_choice'], [[$this->president->id => 1], 'invalid_choice'],
            [[99999999 => $this->options[$this->president->id][0]], 'invalid_choice'], [['x' => 1], 'invalid_choice'],
            [[$this->president->id => [$this->options[$this->president->id][0], $this->options[$this->president->id][1]]], 'invalid_choice'],
            [[$this->president->id => 'abc'], 'invalid_choice'],
        ] as [$choices, $error]) {
            $this->confirmPage($choices)->assertRedirect($ballot)->assertSessionHas('error', __('voting.errors.'.$error));
            $this->assertStringNotContainsString('9000000', (string) json_encode(session()->all()));
        }
        $this->post($this->base.'/confirm', ['choices' => 'all'])->assertRedirect($ballot);
        $this->post($this->base.'/confirm')->assertRedirect($ballot);
        $this->assertNothingStored();
    }

    public function test_a_post_with_several_selections_is_not_on_the_ballot(): void
    {
        DB::table('election_positions')->where('id', $this->president->id)->update(['max_selections' => 2]); // C-10
        $token = $this->verified($this->asha);
        $this->withSessionOf($this->asha, $token)->get($this->base.'/ballot')->assertOk()->assertDontSee('Nominee Alpha P')->assertSee('Nominee Alpha S');
        $this->confirmPage($this->choice())->assertRedirect()->assertSessionHas('error', __('voting.errors.invalid_choice'));
        $this->assertNothingStored();
    }

    public function test_a_withdrawn_candidate_is_not_on_the_ballot(): void
    {
        DB::table('candidates')->whereIn('id', DB::table('ballot_options')->where('id', $this->options[$this->president->id][1])->pluck('candidate_id'))->update(['status' => 'withdrawn']);
        $token = $this->verified($this->asha);
        $this->withSessionOf($this->asha, $token)->get($this->base.'/ballot')->assertOk()->assertSee($this->nominee($this->president, 0))->assertDontSee($this->nominee($this->president, 1));
        $this->confirmPage($this->choice(1))->assertRedirect()->assertSessionHas('error', __('voting.errors.invalid_choice'));
    }

    public function test_the_confirmation_screen_cannot_be_skipped_or_changed_afterwards(): void
    {
        $token = $this->verified($this->asha);
        $this->withSessionOf($this->asha, $token);
        $confirmation = $this->confirmationOf($this->confirmPage($this->choice(0)));
        [$key, $signature] = explode('.', $confirmation);
        $ballot = route('member.voting.ballot', $this->election->code);

        foreach ([
            [$this->choice(0), ''], [$this->choice(0), 'x'], [$this->choice(0), $key], [$this->choice(0), $key.'.'], [$this->choice(0), $key.'.'.strrev($signature)],
            [$this->choice(0), str_repeat('0', 64).'.'.$signature],
            [$this->choice(1), $confirmation],                  // another candidate than the one confirmed
            [$this->choice(0, both: true), $confirmation],      // one more post
            [[$this->secretary->id => $this->options[$this->secretary->id][0]], $confirmation],
        ] as [$choices, $tried]) {
            $this->submit($choices, $tried)->assertRedirect($ballot)->assertSessionHas('error', __('voting.errors.not_confirmed'));
        }
        $this->post($this->base.'/cast', ['choices' => $this->choice(0), 'confirmation' => [$confirmation]])->assertRedirect($ballot);
        $this->assertNothingStored();

        // A confirmation of an earlier session is worth nothing.
        $token = $this->verified($this->asha);
        $this->withSessionOf($this->asha, $token)->post($this->base.'/cast', ['choices' => $this->choice(0), 'confirmation' => $confirmation])->assertRedirect($ballot);
        $this->assertNothingStored();
        $this->submit($this->choice(0), $this->confirmationOf($this->confirmPage($this->choice(0))))->assertOk();
    }

    // ---- Once -----------------------------------------------------------------------

    public function test_no_second_vote_for_the_same_post(): void
    {
        $token = $this->verified($this->asha);
        $this->withSessionOf($this->asha, $token);
        $late = $this->confirmationOf($this->confirmPage($this->choice(1)));  // a second tab
        $this->submit($this->choice(0), $this->confirmationOf($this->confirmPage($this->choice(0))))->assertOk();

        $this->submit($this->choice(1), $late)->assertRedirect(route('member.voting.ballot', $this->election->code))->assertSessionHas('error', __('voting.errors.already_voted'));
        $this->confirmPage($this->choice(0))->assertRedirect()->assertSessionHas('error', __('voting.errors.already_voted'));
        $this->assertSame(['ballots' => 1, 'voted' => 1, 'rows' => 1], $this->stored());
        $this->assertSame($this->options[$this->president->id][0], (int) DB::table('ballot_records')->value('ballot_option_id'));
    }

    public function test_a_double_click_is_one_vote_with_one_reference(): void
    {
        $token = $this->verified($this->asha);
        $this->withSessionOf($this->asha, $token);
        $confirmation = $this->confirmationOf($this->confirmPage($this->choice(0, both: true)));

        $pages = [];
        foreach (range(1, 3) as $i) {
            $content = (string) $this->submit($this->choice(0, both: true), $confirmation)->assertOk()->getContent();
            preg_match_all('/VOTE(-[0-9A-HJKMNP-TV-Z]{4}){4}/', $content, $references);
            $pages[] = $references[0];
        }
        $this->assertCount(2, $pages[0]);
        $this->assertSame([$pages[0], $pages[0]], [$pages[1], $pages[2]]);
        $this->assertSame(['ballots' => 2, 'voted' => 2, 'rows' => 2], $this->stored());
        $this->assertSame(1, $this->confirmations(), 'One message, not three.');
    }

    public function test_a_failure_is_reported_without_the_choice_and_can_be_repeated(): void
    {
        $this->captureLogs();
        $token = $this->verified($this->asha);
        $this->withSessionOf($this->asha, $token);
        $confirmation = $this->confirmationOf($this->confirmPage($this->choice(2)));
        $this->app->instance(AnonymousBallotStore::class, $store = new class extends AnonymousBallotStore
        {
            public bool $broken = true;

            public function put(int $electionId, int $contestId, int $optionId): void
            {
                if ($this->broken) {
                    throw BallotStoreFailed::from(new PDOException("option {$optionId}"));
                }
                parent::put($electionId, $contestId, $optionId);
            }
        });

        $this->submit($this->choice(2), $confirmation)->assertRedirect(route('member.voting.ballot', $this->election->code))->assertSessionHas('error', __('voting.errors.not_stored'));
        $this->assertNothingStored();
        $this->assertLogsDoNotContain((string) $this->options[$this->president->id][2]);
        $this->assertStringNotContainsString((string) $this->options[$this->president->id][2], (string) json_encode(session()->all()));
        $this->assertSame(0, $this->confirmations());

        $store->broken = false;
        $this->submit($this->choice(2), $confirmation)->assertOk();
        $this->assertSame(['ballots' => 1, 'voted' => 1, 'rows' => 1], $this->stored());
    }

    // ---- Secrecy of the pages ---------------------------------------------------------

    public function test_voting_pages_are_never_stored_or_framed(): void
    {
        $token = $this->verified($this->asha);
        $this->withSessionOf($this->asha, $token);
        $confirm = $this->confirmPage($this->choice());
        foreach ([$this->get($this->base), $this->get($this->base.'/ballot'), $confirm, $this->submit($this->choice(), $this->confirmationOf($confirm)), $this->postJson($this->base.'/stay'), $this->get('/member/voting/NO-SUCH-ONE')] as $response) {
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
            $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
            $response->assertHeader('X-Frame-Options', 'DENY')->assertHeader('Content-Security-Policy', "frame-ancestors 'none'")->assertHeader('Referrer-Policy', 'same-origin');
        }
    }

    public function test_choices_are_only_in_post_bodies(): void
    {
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'member.voting.') || str_starts_with((string) $route->getName(), 'api.v1.voting.')) {
                $this->assertSame([], array_diff($route->parameterNames(), ['code']), (string) $route->uri());
            }
        }
        $token = $this->verified($this->asha);
        $this->withSessionOf($this->asha, $token);
        $this->get($this->base.'/confirm?choices['.$this->president->id.']='.$this->options[$this->president->id][0])->assertRedirect(route('member.voting.ballot', $this->election->code));
        $this->get($this->base.'/cast')->assertRedirect(route('member.voting.ballot', $this->election->code));
        $query = http_build_query(['choices' => $this->choice(), 'confirmation' => $this->confirmationOf($this->confirmPage($this->choice()))]);
        $this->get($this->base.'/cast?'.$query)->assertRedirect(route('member.voting.ballot', $this->election->code));
        $this->assertNothingStored();
    }

    public function test_nothing_the_member_chose_stays_on_the_server(): void
    {
        $this->captureLogs();
        config(['session.driver' => 'database']);
        $choice = $this->choice(1, both: true);
        $token = $this->verified($this->asha);
        $this->withSessionOf($this->asha, $token);
        $confirmation = $this->confirmationOf($this->confirmPage($choice));
        $this->get($this->base.'/ballot');
        $this->submit($choice, $confirmation)->assertOk();
        $this->get('/member/voting')->assertOk();

        $tables = array_map(fn (object $row): string => (string) current((array) $row), DB::select('show tables'));
        foreach (array_diff($tables, ['ballot_records', 'ballot_options']) as $table) {
            $rows = (string) json_encode(DB::table($table)->get());
            foreach ($choice as $option) {
                $this->assertStringNotContainsString((string) $option, $rows, $table);
                $this->assertStringNotContainsString(base64_encode((string) $option), $rows, $table);
            }
            $this->assertStringNotContainsString($confirmation, $rows, $table);
        }
        foreach ([...$choice, $token, $confirmation] as $secret) {
            $this->assertLogsDoNotContain((string) $secret);
            $this->assertStringNotContainsString((string) $secret, (string) json_encode(session()->all()));
        }
    }

    public function test_the_requests_a_browser_makes_do_not_depend_on_the_choice(): void
    {
        config(['elections.public_candidate_fields' => ['name', 'membership_id', 'photo', 'designation', 'institution']]);
        DB::table('nominations')->update(['snapshot_photo_file_upload_id' => \App\Models\FileUpload::factory()->create()->id]);
        $token = $this->verified($this->asha);
        $this->withSessionOf($this->asha, $token)->get($this->base.'/ballot')->assertOk()->assertSee('/photo');

        // The confirmation page loads nothing of the chosen candidate …
        $page = (string) $this->confirmPage($this->choice(1))->assertOk()->getContent();
        $this->assertStringNotContainsString('/photo', $page);
        preg_match_all('/(?:src|href|action)="([^"]+)"/', $page, $urls);
        foreach ($urls[1] as $url) {
            $this->assertDoesNotMatchRegularExpression('/candidates|9000000|choice/', $url);
        }
        // … its size does not tell which one, …
        $sizes = [];
        foreach (range(1, 12) as $i) {
            $sizes[] = strlen((string) $this->confirmPage($this->choice(1))->getContent());
        }
        $this->assertGreaterThan(6, count(array_unique($sizes)));
        // … and it makes no query that another choice would not make.
        $queries = function (int $i): array {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->confirmPage($this->choice($i))->assertOk();
            DB::disableQueryLog();

            return array_map(fn (array $q): string => $q['query'].json_encode($q['bindings']), DB::getQueryLog());
        };
        $first = $queries(0);
        $this->assertNotEmpty($first);
        $this->assertSame($first, $queries(2));
    }

    public function test_only_short_public_fields_are_on_the_ballot(): void
    {
        $token = $this->verified($this->asha);
        $this->withSessionOf($this->asha, $token)->get($this->base.'/ballot')->assertOk()->assertSee('MEM-'.$this->president->id.'-A');
        config(['elections.public_candidate_fields' => ['name']]);
        $this->get($this->base.'/ballot')->assertOk()->assertSee($this->nominee($this->president, 0))->assertDontSee('MEM-'.$this->president->id.'-A');
        config(['elections.public_candidate_fields' => ['name', 'introduction', 'manifesto', 'email', 'address']]);
        DB::table('nominations')->update(['candidate_introduction' => 'Long introduction', 'snapshot_email' => 'private@example.test']);
        $this->get($this->base.'/ballot')->assertOk()->assertDontSee('Long introduction')->assertDontSee('private@example.test');
    }

    public function test_too_many_requests_are_limited_per_account(): void
    {
        $this->asMember($this->asha);
        foreach (range(1, 10) as $i) {
            $this->post($this->base.'/verify', ['code' => '000000']);
        }
        $this->post($this->base.'/verify', ['code' => '000000'])->assertStatus(429);
        $this->asMember($this->ravi)->post($this->base.'/verify', ['code' => '000000'])->assertRedirect();
    }
}
