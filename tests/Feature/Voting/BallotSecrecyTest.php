<?php

namespace Tests\Feature\Voting;

use App\Models\AdminActivityLog;
use App\Models\ElectionAuditLog;
use App\Models\Member;
use App\Services\Voting\Ballot\AnonymousBallotStore;
use App\Services\Voting\Ballot\BallotIntegrity;
use App\Services\Voting\Ballot\BallotStoreFailed;
use App\Support\Ballot\BallotId;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use PDO;
use PDOStatement;
use Symfony\Component\VarDumper\Cloner\VarCloner;
use Symfony\Component\VarDumper\Dumper\CliDumper;
use Tests\Concerns\BuildsElections;
use Tests\Concerns\BuildsVoting;
use Tests\Concerns\CapturesLogs;
use Tests\Support\RecordingStatement;
use Tests\TestCase;

/**
 * Roadmap Phase 17, leakage controls: a choice appears in ballot_records and
 * nowhere else, and nothing connects it to a voter.
 */
class BallotSecrecyTest extends TestCase
{
    use BuildsElections, BuildsVoting, CapturesLogs, RefreshDatabase;

    private Member $asha;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 06:00:00');
        $this->openVoting(voters: 4);
        $this->asha = $this->voters[0];
    }

    protected function tearDown(): void
    {
        DB::connection()->getPdo()->setAttribute(PDO::ATTR_STATEMENT_CLASS, [PDOStatement::class]);
        RecordingStatement::$executed = [];
        parent::tearDown();
    }

    public function test_no_log_query_event_message_or_job_contains_a_choice(): void
    {
        $choice = $this->options[$this->president->id][1];
        $token = $this->sessionFor($this->asha);

        $this->captureLogs();
        Queue::fake();
        Mail::fake();
        Notification::fake();
        $queries = [];
        Event::listen(QueryExecuted::class, function (QueryExecuted $query) use (&$queries): void {
            $queries[] = [$query->sql, $query->bindings];
        });
        $events = [];
        Event::listen('*', function (string $name, array $payload) use (&$events): void {
            if (! str_starts_with($name, QueryExecuted::class)) {
                $events[] = $name;
            }
        });
        DB::enableQueryLog();

        $this->castVote($this->asha, [$this->president->id => $choice], $token);

        $log = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertNotEmpty($queries, 'The capture works.');
        foreach ([json_encode($queries), json_encode($log)] as $record) {
            $this->assertStringNotContainsString((string) $choice, $record);
            $this->assertDoesNotMatchRegularExpression('/insert into `?ballot_records|[0-9a-f]{8}-[0-9a-f]{4}-4/', $record);
        }
        $this->assertLogsDoNotContain((string) $choice);
        $this->assertSame([], array_values(array_filter($events, fn (string $name) => str_contains($name, 'BallotRecord'))), 'No event is fired for a ballot.');
        Queue::assertNothingPushed();
        Mail::assertNothingOutgoing();
        Notification::assertNothingSent();
    }

    public function test_the_choice_is_stored_on_the_ballot_and_nowhere_else(): void
    {
        $choice = $this->options[$this->president->id][1];
        $audit = AdminActivityLog::query()->count() + ElectionAuditLog::query()->count();
        $this->castVote($this->asha, [$this->president->id => $choice]);
        $ballot = DB::table('ballot_records')->sole();

        $tables = array_map(fn (object $row): string => (string) current((array) $row), DB::select('show tables'));
        $this->assertContains('voter_participations', $tables);
        foreach (array_diff($tables, ['ballot_records', 'ballot_options']) as $table) {
            $rows = (string) json_encode(DB::table($table)->get());
            foreach ([(string) $choice, $ballot->id, $ballot->integrity_hash] as $private) {
                $this->assertStringNotContainsString($private, $rows, $table);
            }
        }
        $this->assertSame($audit, AdminActivityLog::query()->count() + ElectionAuditLog::query()->count(), 'Casting writes no audit entry.');
    }

    public function test_the_voter_side_rows_do_not_depend_on_the_choice(): void
    {
        $columns = ['election_id', 'election_position_id', 'has_voted', 'voted_at', 'created_at'];
        foreach ([0, 1, 2] as $i) {
            $this->castVote($this->voters[$i], [$this->president->id => $this->options[$this->president->id][$i]]);
        }
        $this->assertSame(1, DB::table('voter_participations')->get($columns)->map(fn ($row) => json_encode($row))->unique()->count());
    }

    public function test_ballots_have_random_ids_and_no_order_of_casting(): void
    {
        $cast = [];
        for ($i = 0; $i < 4; $i++) {
            $before = DB::table('ballot_records')->pluck('id')->all();
            $this->castVote($this->voters[$i], [$this->president->id => $this->options[$this->president->id][0], $this->secretary->id => $this->options[$this->secretary->id][0]]);
            $new = array_values(array_diff(DB::table('ballot_records')->pluck('id')->all(), $before));
            $this->assertCount(2, $new);
            $cast[] = $new;
        }
        $ids = array_merge(...$cast);
        foreach ($ids as $id) {
            $this->assertTrue(BallotId::isValid($id), $id);
        }
        $this->assertCount(8, array_unique(array_map(fn (string $id) => substr($id, 0, 8), $ids)), 'No common or rising beginning.');

        // In many ballots, the ids are in no way sorted by their creation.
        $many = array_map(fn () => BallotId::generate(), range(1, 400));
        $rising = 0;
        foreach (range(1, 399) as $i) {
            $rising += $many[$i] > $many[$i - 1] ? 1 : 0;
        }
        $this->assertGreaterThan(140, $rising);
        $this->assertLessThan(260, $rising);
    }

    public function test_the_statement_never_reaches_the_slow_query_log(): void
    {
        $token = $this->sessionFor($this->asha);
        $pdo = DB::connection()->getPdo();
        $global = (string) $pdo->query('select @@global.long_query_time')->fetchColumn();
        $pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [RecordingStatement::class, [$pdo]]);

        $this->castVote($this->asha, [$this->president->id => $this->options[$this->president->id][0]], $token);

        $inserts = array_values(array_filter(RecordingStatement::$executed, fn (array $s) => str_starts_with($s['sql'], 'insert into `ballot_records`')));
        $this->assertCount(1, $inserts, 'The capture works.');
        $this->assertSame(31536000.0, (float) $inserts[0]['long_query_time']);
        $this->assertStringNotContainsString('9000000', implode('', array_column(RecordingStatement::$executed, 'sql')), 'Choices are bound, never part of the SQL.');
        $this->assertSame($global, (string) DB::connection()->getPdo()->query('select @@session.long_query_time')->fetchColumn(), 'Restored afterwards.');
    }

    public function test_the_slow_log_setting_is_restored_after_a_failure(): void
    {
        try {
            DB::transaction(fn () => app(AnonymousBallotStore::class)->put($this->election->id, $this->president->id, $this->options[$this->secretary->id][0]));
            $this->fail('The database must refuse it.');
        } catch (BallotStoreFailed) {
            $this->assertSame(DB::selectOne('select @@global.long_query_time as t')->t, DB::selectOne('select @@session.long_query_time as t')->t);
        }
    }

    public function test_an_error_says_nothing_about_the_choice(): void
    {
        $choice = $this->options[$this->secretary->id][2];
        $this->captureLogs();
        $this->app->instance(AnonymousBallotStore::class, new class extends AnonymousBallotStore
        {
            public function offers(int $electionId, int $contestId, int $optionId): bool
            {
                return true;
            }
        });
        $token = $this->sessionFor($this->asha);
        ini_set('zend.exception_ignore_args', '0'); // the worst case

        try {
            $this->castVote($this->asha, [$this->president->id => $choice], $token);
            $this->fail('The database must refuse it.');
        } catch (BallotStoreFailed $e) {
            report($e);
            $this->assertNull($e->getPrevious());
            $this->assertSame('A ballot could not be stored.', $e->getMessage());
            $this->assertStringNotContainsString((string) $choice, $e->getTraceAsString());

            // Everything an error tracker could find in the frames of the application.
            $frames = array_filter($e->getTrace(), fn (array $frame) => str_starts_with($frame['class'] ?? '', 'App\\') || str_starts_with($frame['class'] ?? '', 'Illuminate\\Database'));
            $this->assertNotEmpty(array_filter($frames, fn (array $frame) => ($frame['args'] ?? []) !== []), 'The capture works.');
            $dumper = new CliDumper;
            foreach ($frames as $frame) {
                if (! isset($frame['args'])) {
                    continue;
                }
                foreach ($frame['args'] as $argument) {
                    $cloner = new VarCloner;
                    $cloner->setMaxItems(20000);
                    $dump = (string) $dumper->dump($cloner->cloneVar($argument instanceof \Closure ? (new \ReflectionFunction($argument))->getStaticVariables() : $argument), true);
                    $this->assertStringNotContainsString((string) $choice, $dump, ($frame['class'] ?? '').'::'.$frame['function']);
                    $this->assertStringNotContainsString($token, $dump, ($frame['class'] ?? '').'::'.$frame['function']);
                }
            }
        } finally {
            ini_restore('zend.exception_ignore_args');
        }
        $this->assertLogsDoNotContain((string) $choice);
        $this->assertLogsDoNotContain($token);
    }

    public function test_integrity_hash_is_keyed(): void
    {
        $this->castVote($this->asha, [$this->president->id => $this->options[$this->president->id][0]]);
        $ballot = DB::table('ballot_records')->sole();
        $hash = fn (): string => BallotIntegrity::hash($ballot->id, $ballot->election_id, $ballot->election_position_id, $ballot->ballot_option_id);
        $this->assertSame($ballot->integrity_hash, $hash());

        config(['voting.integrity_key' => 'another key']);
        $this->assertNotSame($ballot->integrity_hash, $hash());
        config(['voting.integrity_key' => '', 'app.key' => '']);
        $this->assertThrows(fn () => $hash(), \RuntimeException::class);
    }

    public function test_choices_are_never_flashed_back_after_an_error(): void
    {
        Route::post('/test-ballot', fn () => request()->validate(['missing' => ['required']]))->middleware('web');
        $this->post('/test-ballot', ['choices' => [1 => 900000017], 'selection' => 900000017, 'selections' => [900000017], 'ballot' => 900000017, 'ballot_option_id' => 900000017, 'voting_token' => 'secret-token', 'confirmation' => 'secret-token', 'other' => 'kept'])->assertSessionHasErrors('missing');

        $this->assertSame('kept', old('other'));
        $this->assertStringNotContainsString('900000017', (string) json_encode(session()->all()));
        $this->assertStringNotContainsString('secret-token', (string) json_encode(session()->all()));
    }

    public function test_choices_are_redacted_if_they_ever_reach_a_log_or_the_audit_trail(): void
    {
        foreach (['ballot_option_id', 'selection', 'selections', 'choices', 'ballot', 'voting_token', 'session_token', 'voting_session', 'X-Voting-Session', 'confirmation'] as $key) {
            $redacted = (new \App\Logging\SensitiveDataProcessor((array) config('logging.redact_keys', [])))->redact([$key => 900000017]);
            $this->assertStringNotContainsString('900000017', (string) json_encode($redacted), $key);
        }
    }
}
