<?php

namespace Tests\Feature\Voting;

use App\Enums\ElectionStatus;
use App\Models\AdminActivityLog;
use App\Models\BallotBoxSeal;
use App\Models\BallotOption;
use App\Models\VotingSession;
use App\Services\Elections\ElectionLifecycle;
use App\Services\Voting\Ballot\AnonymousBallotStore;
use App\Services\Voting\Ballot\BallotBoxLocked;
use App\Services\Voting\Ballot\BallotBoxSealService;
use App\Services\Voting\Ballot\BallotIntegrity;
use App\Services\Voting\BallotBoxCheck;
use App\Services\Voting\VotingDenied;
use App\Support\Ballot\BallotId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Monolog\Level;
use Tests\Concerns\BuildsElections;
use Tests\Concerns\BuildsVoting;
use Tests\Concerns\CapturesLogs;
use Tests\TestCase;

/**
 * Roadmap Phase 17: the ballot box is sealed when voting closes; the digest is
 * reproducible and a tampered ballot is found.
 */
class BallotBoxSealTest extends TestCase
{
    use BuildsElections, BuildsVoting, CapturesLogs, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 06:00:00');
        $this->openVoting(voters: 5);
    }

    private function everybodyVotes(): void
    {
        foreach ($this->voters as $i => $voter) {
            $choices = [$this->president->id => $this->options[$this->president->id][$i % 3]];
            if ($i < 3) {
                $choices[$this->secretary->id] = $this->options[$this->secretary->id][0];
            }
            $this->castVote($voter, $choices);
        }
    }

    private function seal(int $contestId): BallotBoxSeal
    {
        return BallotBoxSeal::query()->where('election_position_id', $contestId)->sole();
    }

    /**
     * @return list<string>
     */
    private function problems(): array
    {
        return collect(app(BallotBoxCheck::class)->problems($this->election))->pluck('problems')->flatten()->unique()->values()->all();
    }

    public function test_every_contest_is_sealed_when_voting_closes(): void
    {
        $this->everybodyVotes();
        $this->assertSame(0, BallotBoxSeal::query()->count());
        $this->closeVoting();

        $this->assertSame([5, 3], [$this->seal($this->president->id)->ballot_count, $this->seal($this->secretary->id)->ballot_count]);
        $this->assertTrue($this->seal($this->president->id)->sealed_at->equalTo($this->election->voting_ends_at));
        $this->assertNull($this->seal($this->president->id)->sealed_by_user_id);
        $this->assertSame([], $this->problems());
        $this->artisan('eams:voting:check-boxes', ['election' => $this->election->id])->assertSuccessful();
    }

    public function test_digest_is_reproducible_and_independent_of_the_order_of_casting(): void
    {
        $this->everybodyVotes();
        $this->closeVoting();
        $seal = $this->seal($this->president->id);

        // Recomputed from nothing but the rows, in the documented way.
        $lines = DB::table('ballot_records')->where('election_position_id', $this->president->id)->get()->shuffle()
            ->sortBy('id')->map(fn ($b) => implode('|', [$b->id, $b->election_id, $b->election_position_id, $b->ballot_option_id, $b->integrity_hash])."\n")->implode('');
        $this->assertSame(hash('sha256', "ballot-box-v1|{$this->election->id}|{$this->president->id}\n".$lines), $seal->digest);

        // The same ballots stored in another order give the same digest.
        $rows = DB::table('ballot_records')->where('election_position_id', $this->president->id)->get()->map(fn ($r) => (array) $r)->all();
        DB::table('ballot_records')->where('election_position_id', $this->president->id)->delete();
        DB::table('ballot_records')->insert(array_reverse($rows));
        $this->assertSame(['count' => 5, 'digest' => $seal->digest], app(AnonymousBallotStore::class)->digest($this->election->id, $this->president->id));
        $this->assertTrue(app(BallotBoxSealService::class)->verify($seal));
        $this->assertNotSame($seal->digest, $this->seal($this->secretary->id)->digest);
    }

    public function test_a_box_with_more_ballots_than_one_page_is_read_completely(): void
    {
        $rows = [];
        for ($i = 0; $i < 4100; $i++) {
            $id = BallotId::generate();
            $option = $this->options[$this->president->id][$i % 3];
            $rows[] = ['id' => $id, 'election_id' => $this->election->id, 'election_position_id' => $this->president->id, 'ballot_option_id' => $option, 'integrity_hash' => BallotIntegrity::hash($id, $this->election->id, $this->president->id, $option)];
        }
        foreach (array_chunk($rows, 1000) as $chunk) {
            DB::table('ballot_records')->insert($chunk);
        }
        $store = app(AnonymousBallotStore::class);
        foreach ([false, true] as $latest) {
            $this->assertSame(4100, $store->digest($this->election->id, $this->president->id, $latest)['count']);
        }
        $this->assertSame($store->digest($this->election->id, $this->president->id), $store->digest($this->election->id, $this->president->id, true));
        $this->assertSame(0, $store->damaged($this->election->id, $this->president->id));
    }

    public function test_every_kind_of_tampering_is_found(): void
    {
        $this->everybodyVotes();
        $this->closeVoting();
        $row = fn (): object => DB::table('ballot_records')->where('election_position_id', $this->president->id)->orderBy('id')->first();
        $other = fn (object $b): int => collect($this->options[$this->president->id])->first(fn ($o) => $o !== $b->ballot_option_id);

        $tampering = [
            'choice changed' => [fn () => DB::table('ballot_records')->where('id', $row()->id)->update(['ballot_option_id' => $other($row())]), ['damaged_ballots', 'seal_broken']],
            'choice and plain hash changed' => [fn () => DB::table('ballot_records')->where('id', $row()->id)->update(['ballot_option_id' => $other($row()), 'integrity_hash' => hash('sha256', $row()->id)]), ['damaged_ballots', 'seal_broken']],
            'ballot removed' => [fn () => DB::table('ballot_records')->where('id', $row()->id)->delete(), ['count_mismatch', 'seal_broken']],
            'ballot added' => [fn () => DB::table('ballot_records')->insert(['id' => BallotId::generate(), 'election_id' => $this->election->id, 'election_position_id' => $this->president->id, 'ballot_option_id' => $this->options[$this->president->id][0], 'integrity_hash' => str_repeat('a', 64)]), ['count_mismatch', 'damaged_ballots', 'seal_broken']],
            'ballot exchanged by somebody with the key' => [function () use ($row, $other): void {
                $old = $row();
                $id = BallotId::generate();
                DB::table('ballot_records')->where('id', $old->id)->delete();
                DB::table('ballot_records')->insert(['id' => $id, 'election_id' => $old->election_id, 'election_position_id' => $old->election_position_id, 'ballot_option_id' => $other($old), 'integrity_hash' => BallotIntegrity::hash($id, $old->election_id, $old->election_position_id, $other($old))]);
            }, ['seal_broken']],
            'ballot with a speaking id' => [fn () => DB::table('ballot_records')->where('id', $row()->id)->update(['id' => '018f3c4e-7b2a-7c3d-8e4f-123456789abc']), ['damaged_ballots', 'seal_broken']],
            'ballot with a speaking id by somebody with the key' => [function () use ($row): void {
                $old = $row();
                $id = '018f3c4e-7b2a-7c3d-8e4f-123456789abc';
                DB::table('ballot_records')->where('id', $old->id)->update(['id' => $id, 'integrity_hash' => BallotIntegrity::hash($id, $old->election_id, $old->election_position_id, $old->ballot_option_id)]);
            }, ['damaged_ballots', 'seal_broken']],
            'seal count' => [fn () => DB::table('ballot_box_seals')->where('election_position_id', $this->president->id)->update(['ballot_count' => 4]), ['seal_broken']],
            'seal digest' => [fn () => DB::table('ballot_box_seals')->where('election_position_id', $this->president->id)->update(['digest' => str_repeat('0', 64)]), ['seal_broken']],
            'seal algorithm' => [fn () => DB::table('ballot_box_seals')->where('election_position_id', $this->president->id)->update(['algorithm' => 'none']), ['seal_broken']],
        ];

        foreach ($tampering as $name => [$change, $found]) {
            $this->assertSame([], $this->problems());
            DB::beginTransaction();
            $change();
            $this->assertEqualsCanonicalizing($found, $this->problems(), $name);
            $this->artisan('eams:voting:check-boxes', ['election' => $this->election->id])->assertFailed();
            DB::rollBack();
        }
    }

    public function test_a_seal_is_made_once_and_never_changed(): void
    {
        $this->everybodyVotes();
        $this->closeVoting();
        $seal = $this->seal($this->president->id);

        $this->assertCount(2, app(BallotBoxSealService::class)->seal($this->election));
        $this->assertSame(2, BallotBoxSeal::query()->count(), 'Sealing again changes nothing.');
        $this->assertTrue($this->seal($this->president->id)->is($seal));

        foreach (['digest' => str_repeat('0', 64), 'ballot_count' => 1, 'sealed_at' => now()->addDay(), 'algorithm' => 'x'] as $field => $value) {
            $this->assertThrows(fn () => $seal->fresh()->forceFill([$field => $value])->save(), LogicException::class);
        }
        $this->assertThrows(fn () => $seal->fresh()->delete(), LogicException::class);
        $seal->fresh()->forceFill(['verified_at' => now()])->save();
        $this->assertNotNull($seal->fresh()->verified_at);
    }

    public function test_nothing_is_sealed_before_voting_closes(): void
    {
        foreach (array_filter(ElectionStatus::cases(), fn ($s) => ! $s->reached(ElectionStatus::VotingClosed)) as $status) {
            $this->assertThrows(fn () => app(BallotBoxSealService::class)->seal($this->inStatus($this->election, $status)), BallotBoxLocked::class);
        }
        $this->assertSame(0, BallotBoxSeal::query()->count());
    }

    public function test_no_vote_after_the_seal_even_if_voting_looks_open(): void
    {
        $token = $this->sessionFor($this->voters[0]);
        $this->closeVoting();
        DB::table('elections')->where('id', $this->election->id)->update(['status' => ElectionStatus::VotingOpen->value, 'voting_ends_at' => now()->addDay()]);
        VotingSession::query()->update(['expires_at' => now()->addHour()]);

        try {
            $this->castVote($this->voters[0], [$this->president->id => $this->options[$this->president->id][0]], $token);
            $this->fail('The box is sealed.');
        } catch (VotingDenied $denied) {
            $this->assertSame('voting.errors.not_open', $denied->messageKey);
        }
        $this->assertSame(['ballots' => 0, 'voted' => 0, 'rows' => 0], $this->stored());
    }

    public function test_an_empty_box_is_sealed_too(): void
    {
        $this->closeVoting();
        $this->assertSame([0, 0], BallotBoxSeal::query()->pluck('ballot_count')->all());
        $this->assertSame([], $this->problems());
    }

    public function test_the_audit_trail_gets_numbers_and_check_values_only(): void
    {
        $this->everybodyVotes();
        $this->closeVoting();

        $entries = AdminActivityLog::query()->where('action', 'ballot_box.sealed')->orderBy('id')->get();
        $this->assertCount(2, $entries);
        $this->assertNull($entries[0]->actor_user_id);
        $this->assertEqualsCanonicalizing(['contest_id', 'count', 'digest', 'algorithm'], array_keys($entries[0]->new_value));
        $this->assertSame([5, $this->seal($this->president->id)->digest], [$entries[0]->new_value['count'], $entries[0]->new_value['digest']]);
        $all = (string) json_encode(AdminActivityLog::query()->get());
        foreach (array_merge(...array_values($this->options)) as $option) {
            $this->assertStringNotContainsString((string) $option, $all);
        }
    }

    public function test_a_problem_at_closing_is_reported_and_voting_stays_closed(): void
    {
        $this->everybodyVotes();
        DB::table('ballot_records')->where('election_position_id', $this->secretary->id)->limit(1)->delete();
        $logs = $this->captureLogs();
        $this->closeVoting();

        $records = array_values(array_filter($logs->getRecords(), fn ($r) => str_contains($r->message, 'integrity check')));
        $this->assertCount(1, $records);
        $this->assertSame(Level::Critical, $records[0]->level);
        foreach (array_merge(...array_values($this->options)) as $option) {
            $this->assertLogsDoNotContain((string) $option);
        }
    }

    public function test_if_sealing_fails_voting_is_not_marked_closed_and_is_tried_again(): void
    {
        $this->everybodyVotes();
        $this->app->bind(AnonymousBallotStore::class, fn () => new class extends AnonymousBallotStore
        {
            public function digest(int $electionId, int $contestId, bool $latest = false): array
            {
                throw new \RuntimeException('digest');
            }
        });
        $this->travelTo($this->election->voting_ends_at);
        app(ElectionLifecycle::class)->advanceAll();
        $this->assertSame(ElectionStatus::VotingOpen, $this->election->fresh()->status);
        $this->assertFalse(ElectionLifecycle::votingOpen($this->election->fresh()), 'Server time has closed voting anyway.');
        $this->assertSame(0, BallotBoxSeal::query()->count());

        unset($this->app[AnonymousBallotStore::class]);
        app(ElectionLifecycle::class)->advanceAll();
        $this->assertSame(ElectionStatus::VotingClosed, $this->election->fresh()->status);
        $this->assertSame(2, BallotBoxSeal::query()->count());
    }

    public function test_votes_are_not_counted_before_the_box_is_closed_and_sealed(): void
    {
        $this->everybodyVotes();
        $store = app(AnonymousBallotStore::class);
        $this->assertThrows(fn () => $store->tally($this->election, $this->president->id), BallotBoxLocked::class);
        $this->assertSame(5, $store->count($this->president->id), 'Turnout may be known (SRS §14).');
        $this->artisan('eams:voting:check-boxes', ['election' => $this->election->id])->assertFailed();

        // An old copy of the election, or closed without a seal, changes nothing.
        $old = clone $this->election;
        $old->status = ElectionStatus::Counting;
        $this->assertThrows(fn () => $store->tally($old, $this->president->id), BallotBoxLocked::class);
        $this->inStatus($this->election, ElectionStatus::VotingClosed);
        $this->assertThrows(fn () => $store->tally($this->election, $this->president->id), BallotBoxLocked::class);
        $this->inStatus($this->election, ElectionStatus::VotingOpen);

        $this->closeVoting();
        $this->assertSame(array_combine($this->options[$this->president->id], [2, 2, 1]), $store->tally($this->election, $this->president->id));
        $this->assertSame(array_combine($this->options[$this->secretary->id], [3, 0, 0]), $store->tally($this->election, $this->secretary->id));
    }

    public function test_live_tallies_are_off_unless_decided(): void
    {
        $this->everybodyVotes();
        $this->assertFalse(config('voting.live_tallies'));
        foreach (['true', 1, 'yes'] as $notADecision) {
            config(['voting.live_tallies' => $notADecision]);
            $this->assertThrows(fn () => app(AnonymousBallotStore::class)->tally($this->election, $this->president->id), BallotBoxLocked::class);
        }
        config(['voting.live_tallies' => true]);
        $this->assertSame(5, array_sum(app(AnonymousBallotStore::class)->tally($this->election, $this->president->id)));
    }

    public function test_the_ballot_paper_itself_is_never_changed(): void
    {
        $option = BallotOption::query()->firstOrFail();
        $option->display_order = 9;
        $this->assertThrows(fn () => $option->save(), LogicException::class);
        $this->assertThrows(fn () => $option->fresh()->delete(), LogicException::class);
    }
}
