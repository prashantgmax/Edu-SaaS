<?php

namespace Tests\Feature\Voting;

use App\Enums\ElectionStatus;
use App\Enums\MembershipStatus;
use App\Models\BallotRecord;
use App\Models\Member;
use App\Models\VoterParticipation;
use App\Models\VotingSession;
use App\Services\Voting\Ballot\AnonymousBallotStore;
use App\Services\Voting\BallotCastService;
use App\Services\Voting\BallotPaper;
use App\Services\Voting\Voter\ConfirmationReference;
use App\Services\Voting\Voter\ParticipationLedger;
use App\Services\Voting\VotingDenied;
use App\Support\Ballot\BallotId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\Concerns\BuildsElections;
use Tests\Concerns\BuildsVoters;
use Tests\Concerns\BuildsVoting;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Roadmap Phase 17, cast transaction: who may vote, when, for what — and that
 * participation and ballot belong together (SRS §11.1, §11.2).
 */
class BallotCastTest extends TestCase
{
    use BuildsElections, BuildsVoters, BuildsVoting, CreatesAdmins, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 06:00:00');
    }

    private function assertDenied(string $key, callable $vote): void
    {
        $before = $this->stored();
        try {
            $vote();
            $this->fail("Expected {$key}.");
        } catch (VotingDenied $denied) {
            $this->assertSame($key, $denied->messageKey);
            $this->assertNotSame($key, $denied->userMessage());
        }
        $this->assertSame($before, $this->stored(), 'A refused vote leaves nothing behind.');
    }

    public function test_a_vote_is_one_participation_and_one_anonymous_ballot(): void
    {
        $this->openVoting();
        [$asha, $ravi] = $this->voters;

        $references = $this->castVote($asha, [$this->president->id => $this->options[$this->president->id][1]]);
        $this->assertSame([$this->president->id], array_keys($references));

        $ballot = DB::table('ballot_records')->sole();
        $this->assertTrue(BallotId::isValid($ballot->id));
        $this->assertSame(['id', 'election_id', 'election_position_id', 'ballot_option_id', 'integrity_hash'], array_keys((array) $ballot));
        $this->assertSame([$this->election->id, $this->president->id, $this->options[$this->president->id][1]], [$ballot->election_id, $ballot->election_position_id, $ballot->ballot_option_id]);

        $participation = VoterParticipation::query()->sole();
        $this->assertTrue($participation->has_voted);
        $this->assertSame([$asha->id, $this->president->id], [$participation->member_id, $participation->election_position_id]);
        $this->assertTrue($participation->voted_at->equalTo(now()->startOfSecond()));

        $ledger = app(ParticipationLedger::class);
        $this->assertSame([$this->president->id], $ledger->votedContests($this->election, $asha));
        $this->assertSame([], $ledger->votedContests($this->election, $ravi));
        $this->assertSame([1, 0], [$ledger->count($this->president->id), $ledger->count($this->secretary->id)]);
    }

    public function test_contests_are_independent_and_may_come_in_one_or_several_submissions(): void
    {
        $this->openVoting();
        [$asha, $ravi] = $this->voters;

        $references = $this->castVote($asha, [$this->secretary->id => $this->options[$this->secretary->id][0], $this->president->id => $this->options[$this->president->id][2]]);
        $this->assertEqualsCanonicalizing([$this->president->id, $this->secretary->id], array_keys($references));
        $this->assertCount(2, array_unique($references), 'One reference per contest.');

        $token = $this->sessionFor($ravi);
        $this->castVote($ravi, [$this->secretary->id => $this->options[$this->secretary->id][1]], $token);
        $this->castVote($ravi, [$this->president->id => $this->options[$this->president->id][1]], $token);

        foreach ([$this->president, $this->secretary] as $contest) {
            $this->assertSame(2, app(AnonymousBallotStore::class)->count($contest->id));
            $this->assertSame(2, app(ParticipationLedger::class)->count($contest->id));
        }
        // A skipped contest has no participation at all (C-11: no abstain vote is invented).
        $this->assertSame(['ballots' => 4, 'voted' => 4, 'rows' => 4], $this->stored());
    }

    public function test_one_vote_per_contest(): void
    {
        $this->openVoting();
        [$asha] = $this->voters;
        $token = $this->sessionFor($asha);
        $options = $this->options[$this->president->id];
        $this->castVote($asha, [$this->president->id => $options[0]], $token);

        foreach ([$options[0], $options[1]] as $option) {
            $this->assertDenied('voting.errors.already_voted', fn () => $this->castVote($asha, [$this->president->id => $option], $token));
        }
        $this->assertDenied('voting.errors.already_voted', fn () => $this->castVote($asha, [$this->president->id => $options[0]]));
        // A submission counts as a whole or not at all.
        $this->assertDenied('voting.errors.already_voted', fn () => $this->castVote($asha, [$this->secretary->id => $this->options[$this->secretary->id][0], $this->president->id => $options[0]], $this->sessionFor($asha)));
        $this->assertSame(['ballots' => 1, 'voted' => 1, 'rows' => 1], $this->stored());
    }

    public function test_the_database_refuses_a_second_participation(): void
    {
        $this->openVoting();
        $this->castVote($this->voters[0], [$this->president->id => $this->options[$this->president->id][0]]);
        $row = (array) DB::table('voter_participations')->first();
        unset($row['id'], $row['confirmation_reference_hash']);

        $this->assertThrows(fn () => DB::table('voter_participations')->insert($row));
    }

    public function test_only_members_on_the_frozen_list_vote(): void
    {
        $this->openVoting();
        $asha = $this->voters[0];
        $token = $this->sessionFor($asha);
        $choice = [$this->president->id => $this->options[$this->president->id][0]];

        $outsider = Member::factory()->approved()->create();
        $this->assertDenied('voting.errors.not_eligible', fn () => $this->castVote($outsider, $choice, $token));
        $excluded = Member::factory()->approved()->create();
        $this->addToList($excluded, eligible: false);
        $this->assertDenied('voting.errors.not_eligible', fn () => $this->castVote($excluded, $choice, $token));

        // Another list, however far it got, is not the frozen one.
        foreach (['draft', 'approved', 'published', 'superseded'] as $status) {
            DB::table('voter_list_versions')->where('id', $this->list->id)->update(['status' => $status]);
            $this->assertDenied('voting.errors.not_eligible', fn () => $this->castVote($asha, $choice, $token));
        }
        DB::table('voter_list_versions')->where('id', $this->list->id)->update(['status' => 'frozen']);
        $this->assertCount(1, $this->castVote($asha, $choice, $token));
    }

    public function test_the_frozen_list_decides_not_the_membership_of_today(): void
    {
        $this->openVoting();
        $asha = $this->voters[0];
        $asha->forceFill(['status' => MembershipStatus::Suspended])->save(); // BD-63: not decided, so the frozen list stands.

        $this->assertCount(1, $this->castVote($asha->fresh(), [$this->president->id => $this->options[$this->president->id][0]]));
    }

    public function test_a_member_votes_only_with_their_own_active_account(): void
    {
        $this->openVoting();
        [$asha, $ravi] = $this->voters;
        $token = $this->sessionFor($asha);
        $paper = new BallotPaper([$this->president->id => $this->options[$this->president->id][0]]);
        $cast = app(BallotCastService::class);

        $this->assertDenied('voting.errors.not_eligible', fn () => $cast->cast($this->election, $asha, $ravi->user, $token, $paper, 'key'));
        $this->assertDenied('voting.errors.not_eligible', fn () => $cast->cast($this->election, $ravi, $asha->user, $token, $paper, 'key'));
        $asha->user->forceFill(['account_status' => 'inactive'])->save();
        $this->assertDenied('voting.errors.not_eligible', fn () => $cast->cast($this->election, $asha, $asha->user->fresh(), $token, $paper, 'key'));
    }

    public function test_voting_only_inside_the_window_by_server_time(): void
    {
        $this->openVoting();
        $asha = $this->voters[0];
        $choice = [$this->president->id => $this->options[$this->president->id][0]];
        $token = $this->sessionFor($asha);
        VotingSession::query()->update(['expires_at' => $this->election->voting_ends_at->addDay()]); // only the window decides here

        $this->travelTo($this->election->voting_starts_at->subSecond());
        $this->assertDenied('voting.errors.not_open', fn () => $this->castVote($asha, $choice, $token));
        $this->travelTo($this->election->voting_ends_at);
        $this->assertDenied('voting.errors.not_open', fn () => $this->castVote($asha, $choice, $token));

        $this->travelTo($this->election->voting_ends_at->subSecond());
        foreach (array_filter(ElectionStatus::cases(), fn ($status) => $status !== ElectionStatus::VotingOpen) as $status) {
            DB::table('elections')->where('id', $this->election->id)->update(['status' => $status->value]);
            $this->assertDenied('voting.errors.not_open', fn () => $this->castVote($asha, $choice, $token));
        }
        DB::table('elections')->where('id', $this->election->id)->update(['status' => ElectionStatus::VotingOpen->value]);
        $this->assertCount(1, $this->castVote($asha, $choice, $token), 'The last second still counts.');
    }

    public function test_the_window_is_checked_again_right_before_the_commit(): void
    {
        $this->openVoting();
        $asha = $this->voters[0];
        $token = $this->sessionFor($asha);
        $this->travelTo($this->election->voting_ends_at->subSecond());
        VotingSession::query()->update(['expires_at' => now()->addMinute()]);

        $this->app->bind(AnonymousBallotStore::class, fn () => new class extends AnonymousBallotStore
        {
            public static \Closure $afterwards;

            public function put(int $electionId, int $contestId, int $optionId): void
            {
                parent::put($electionId, $contestId, $optionId);
                (self::$afterwards)();
            }
        });
        app(AnonymousBallotStore::class)::$afterwards = fn () => $this->travelTo($this->election->voting_ends_at);

        $this->assertDenied('voting.errors.not_open', fn () => $this->castVote($asha, [$this->president->id => $this->options[$this->president->id][0]], $token));
    }

    public function test_only_choices_of_this_contest_and_election(): void
    {
        $this->openVoting();
        $asha = $this->voters[0];
        $token = $this->sessionFor($asha);
        $president = $this->options[$this->president->id];
        $secretary = $this->options[$this->secretary->id];

        $other = $this->draftElection();
        $otherContest = $other->positions()->first();
        $this->putOnBallot($otherContest, 920000011, 1);

        foreach ([
            [$this->president->id => $secretary[0]],                                        // another post
            [$this->president->id => 1], [$this->president->id => 999999999],               // nothing
            [$this->president->id => $this->options[$otherContest->id][0]],                 // another election
            [$otherContest->id => $this->options[$otherContest->id][0]],                    // a contest of another election
            [$this->president->id => $president[0], $this->secretary->id => $president[0]], // one good, one bad
            [$this->president->id => $president[0], 99999999 => $president[0]],             // no such contest
        ] as $choices) {
            $this->assertDenied('voting.errors.invalid_choice', fn () => $this->castVote($asha, $choices, $token));
        }
    }

    public function test_several_selections_wait_for_a_decision(): void
    {
        $this->openVoting();
        $asha = $this->voters[0];
        DB::table('election_positions')->where('id', $this->president->id)->update(['max_selections' => 2]);

        $this->assertDenied('voting.errors.multi_selection', fn () => $this->castVote($asha, [$this->president->id => $this->options[$this->president->id][0]]));
        $this->assertCount(1, $this->castVote($asha, [$this->secretary->id => $this->options[$this->secretary->id][0]]), 'The other contest is independent.');
    }

    public function test_confirmation_reference_is_random_shown_once_and_stored_hashed(): void
    {
        $this->openVoting();
        $reference = $this->castVote($this->voters[0], [$this->president->id => $this->options[$this->president->id][0]])[$this->president->id];

        $this->assertMatchesRegularExpression('/^VOTE(-[0-9A-HJKMNP-TV-Z]{4}){4}$/', $reference);
        $participation = VoterParticipation::query()->sole();
        $this->assertSame(ConfirmationReference::hash($reference), $participation->confirmation_reference_hash);
        $this->assertSame(ConfirmationReference::hash($reference), ConfirmationReference::hash(' '.strtolower($reference)));
        $this->assertArrayNotHasKey('confirmation_reference_hash', $participation->toArray());

        // Nowhere in the database in clear, and not on the ballot side in any form.
        $bare = substr(str_replace('-', '', $reference), 4);
        foreach (DB::select('show tables') as $table) {
            $rows = json_encode(DB::table((string) current((array) $table))->get());
            $this->assertStringNotContainsString($reference, $rows);
            $this->assertStringNotContainsString($bare, $rows);
        }
        $ballots = json_encode(DB::table('ballot_records')->get());
        $this->assertStringNotContainsString($participation->confirmation_reference_hash, $ballots);

        $references = [];
        foreach (range(1, 200) as $i) {
            $references[] = ConfirmationReference::of(bin2hex(random_bytes(32)), 1, 1);
        }
        $this->assertCount(200, array_unique($references));

        // Made from the submission, the member and the contest — and the application key.
        $of = fn (string $key, int $member, int $contest): string => ConfirmationReference::of($key, $member, $contest);
        $this->assertSame($of('k', 1, 2), $of('k', 1, 2));
        $this->assertCount(4, array_unique([$of('k', 1, 2), $of('l', 1, 2), $of('k', 3, 2), $of('k', 1, 3)]));
        $before = $of('k', 1, 2);
        config(['app.key' => 'another key', 'voting.reference_length' => 1]);
        $this->assertNotSame($before, $of('k', 1, 2));
        $this->assertSame(strlen('VOTE-XXXX-XXXX-XXXX'), strlen($of('k', 1, 2)), 'Never shorter than 12 characters.');
    }

    public function test_a_recorded_participation_is_never_taken_back(): void
    {
        $this->openVoting();
        $this->castVote($this->voters[0], [$this->president->id => $this->options[$this->president->id][0]]);

        foreach ([['has_voted' => false], ['voted_at' => null], ['member_id' => $this->voters[1]->id], ['confirmation_reference_hash' => null]] as $change) {
            $this->assertThrows(fn () => VoterParticipation::query()->sole()->forceFill($change)->save(), LogicException::class);
        }
        $this->assertThrows(fn () => VoterParticipation::query()->sole()->delete(), LogicException::class);
        $this->assertTrue(VoterParticipation::query()->sole()->has_voted);

        // Before the vote, only the vote can be recorded.
        $open = (new VoterParticipation)->forceFill(['election_id' => $this->election->id, 'election_position_id' => $this->secretary->id, 'member_id' => $this->voters[0]->id, 'voter_eligibility_id' => DB::table('voter_eligibility')->value('id'), 'has_voted' => false]);
        $open->save();
        $this->assertSame(0, app(ParticipationLedger::class)->count($this->secretary->id), 'Not voted is no turnout.');
        $this->assertSame([$this->president->id], app(ParticipationLedger::class)->votedContests($this->election, $this->voters[0]));
        $this->assertThrows(fn () => $open->fresh()->forceFill(['member_id' => $this->voters[1]->id])->save(), LogicException::class);
        $this->assertThrows(fn () => $open->fresh()->forceFill(['member_id' => $this->voters[1]->id, 'has_voted' => true])->save(), LogicException::class);
    }

    public function test_with_a_real_voter_list(): void
    {
        $this->seedRbac();
        [$admin, $maker, $checker] = [$this->superAdmin(), $this->superAdmin(), $this->superAdmin()];
        $this->election = $this->electionWithRules();
        [$this->president, $this->secretary] = $this->election->positions()->orderBy('id')->get()->all();
        $this->putOnBallot($this->president, 900000017, 2);
        $this->putOnBallot($this->secretary, 910000019, 2);
        $asha = $this->voter('Asha');
        $late = $this->voter('Too late', since: '2027-01-01');
        $this->list = $this->advanceList($this->generate($this->election, $admin), 'frozen', $maker, $checker);

        $this->travelTo($this->election->voting_starts_at);
        $this->artisan('eams:elections:advance');
        $this->election->refresh();

        $token = $this->sessionFor($asha);
        $this->assertCount(2, $this->castVote($asha, [$this->president->id => $this->options[$this->president->id][0], $this->secretary->id => $this->options[$this->secretary->id][1]], $token));
        $this->assertDenied('voting.errors.not_eligible', fn () => $this->castVote($late, [$this->president->id => $this->options[$this->president->id][0]], $token));
        $this->assertSame(2, BallotRecord::query()->count());
    }
}
