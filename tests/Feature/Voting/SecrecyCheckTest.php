<?php

namespace Tests\Feature\Voting;

use App\Enums\ElectionStatus;
use App\Services\Elections\ElectionLifecycle;
use App\Services\Voting\SecrecyCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\BuildsElections;
use Tests\Concerns\BuildsVoting;
use Tests\Concerns\CapturesLogs;
use Tests\TestCase;

/**
 * `eams:voting:secrecy-check` and the rule that voting never opens in
 * production on a server that records choices.
 */
class SecrecyCheckTest extends TestCase
{
    use BuildsElections, BuildsVoting, CapturesLogs, RefreshDatabase;

    /** An installation that follows docs/VOTING_AND_BALLOT_SECRECY.md. */
    private const GOOD = [
        'columns' => ['id', 'election_id', 'election_position_id', 'ballot_option_id', 'integrity_hash'],
        'references' => ['ballot_options', 'election_positions'],
        'referenced_by' => [],
        'engines' => ['InnoDB'],
        'insert_triggers' => [],
        'triggers' => ['ballot_records_no_update', 'ballot_records_no_delete', 'ballot_box_seals_no_change', 'ballot_box_seals_no_delete', 'voter_participations_no_change', 'voter_participations_no_delete'],
        'general_log' => 'OFF',
        'log_bin' => 'ON',
        'binlog_seconds' => 259200,
        'binlog_queries' => 'OFF',
        'emulated_prepares' => false,
        'recorders' => [],
        'integrity_key' => true,
        'exception_arguments' => false,
    ];

    /**
     * @param  array<string, mixed>  $facts
     */
    private function check(array $facts = []): SecrecyCheck
    {
        return new class(array_replace(self::GOOD, $facts)) extends SecrecyCheck
        {
            public function __construct(private array $known) {}

            protected function facts(): array
            {
                return $this->known;
            }
        };
    }

    /**
     * @return array<string, string> check => level
     */
    private function levels(SecrecyCheck $check): array
    {
        return array_column($check->results(), 'level', 'check');
    }

    public function test_a_good_installation_passes_every_check(): void
    {
        $this->assertSame([SecrecyCheck::OK], array_values(array_unique($this->levels($this->check()))));
        $this->app->instance(SecrecyCheck::class, $this->check());
        $this->artisan('eams:voting:secrecy-check --strict')->assertSuccessful();
        $this->assertSame(SecrecyCheck::OK, $this->levels($this->check(['log_bin' => 'OFF', 'binlog_seconds' => 0]))['binlog']);
    }

    public function test_what_would_reveal_choices_is_an_error(): void
    {
        foreach ([
            'ballot_columns' => [['columns' => [...self::GOOD['columns'], 'created_at']], ['columns' => [...self::GOOD['columns'], 'member_id']], ['columns' => []]],
            'ballot_references' => [['references' => ['ballot_options', 'election_positions', 'members']], ['references' => []], ['referenced_by' => ['voter_participations']]],
            'engine' => [['engines' => ['InnoDB', 'MyISAM']], ['engines' => []]],
            'insert_triggers' => [['insert_triggers' => ['copy_votes']]],
            'general_log' => [['general_log' => 'ON'], ['general_log' => null]],
            'binlog_queries' => [['binlog_queries' => 'ON']],
            'emulated_prepares' => [['emulated_prepares' => true]],
            'recorders' => [['recorders' => ['Laravel\\Telescope\\Telescope']]],
        ] as $name => $cases) {
            foreach ($cases as $facts) {
                $check = $this->check($facts);
                $this->assertSame([$name => SecrecyCheck::ERROR], array_filter($this->levels($check), fn ($level) => $level !== SecrecyCheck::OK), json_encode($facts));
                $this->assertFalse($check->passes());
                $this->app->instance(SecrecyCheck::class, $check);
                $this->artisan('eams:voting:secrecy-check')->assertFailed();
            }
        }
    }

    public function test_missing_hardening_is_a_warning(): void
    {
        foreach ([
            'binlog' => [['binlog_seconds' => 8 * 86400], ['binlog_seconds' => 0]],
            'integrity_key' => [['integrity_key' => false]],
            'exception_arguments' => [['exception_arguments' => true]],
            'protection' => [['triggers' => []], ['triggers' => array_slice(self::GOOD['triggers'], 1)]],
        ] as $name => $cases) {
            foreach ($cases as $facts) {
                $check = $this->check($facts);
                $this->assertSame([$name => SecrecyCheck::WARNING], array_filter($this->levels($check), fn ($level) => $level !== SecrecyCheck::OK), json_encode($facts));
                $this->assertTrue($check->passes());
                $this->app->instance(SecrecyCheck::class, $check);
                $this->artisan('eams:voting:secrecy-check')->assertSuccessful();
                $this->artisan('eams:voting:secrecy-check --strict')->assertFailed();
            }
        }
    }

    public function test_a_check_that_cannot_run_is_an_error(): void
    {
        $check = new class extends SecrecyCheck
        {
            protected function facts(): array
            {
                throw new RuntimeException('no permission');
            }
        };
        $this->assertSame(['readable' => SecrecyCheck::ERROR], $this->levels($check));
        $this->assertFalse($check->passes());
    }

    public function test_the_real_structure_passes_and_the_check_reads_the_real_server(): void
    {
        $levels = $this->levels(app(SecrecyCheck::class));
        foreach (['ballot_columns', 'ballot_references', 'engine', 'insert_triggers', 'emulated_prepares', 'recorders'] as $name) {
            $this->assertSame(SecrecyCheck::OK, $levels[$name], $name);
        }
        $this->assertSame(array_keys($this->levels($this->check())), array_keys($levels));
        $this->assertSame(DB::selectOne('select @@global.general_log as v')->v === 0 ? SecrecyCheck::OK : SecrecyCheck::ERROR, $levels['general_log']);

        config(['voting.integrity_key' => 'set']);
        $this->assertSame(SecrecyCheck::OK, $this->levels(app(SecrecyCheck::class))['integrity_key']);
    }

    public function test_the_check_reads_no_ballot_and_changes_nothing(): void
    {
        DB::enableQueryLog();
        app(SecrecyCheck::class)->results();
        $queries = DB::getQueryLog();
        $this->assertCount(7, $queries);
        foreach ($queries as $query) {
            $this->assertMatchesRegularExpression('/^(select .* from information_schema\.|show global variables)/is', $query['query']);
        }
    }

    public function test_in_production_voting_does_not_open_on_a_server_that_records_choices(): void
    {
        $logs = $this->captureLogs();
        $this->travelTo('2026-12-15 06:00:00');
        $this->election = $this->inStatus($this->draftElection(), ElectionStatus::FinalCandidatesPublished);
        foreach ($this->election->positions as $i => $contest) {
            $this->putOnBallot($contest, 900000017 + $i, 1);
        }
        $this->frozenList($this->election, []);
        $this->travelTo($this->election->voting_starts_at);
        $this->app->instance(SecrecyCheck::class, $this->check(['general_log' => 'ON']));
        $this->assertSame([], ElectionLifecycle::votingBlockers($this->election), 'Only production is held back.');

        $this->app->detectEnvironment(fn () => 'production');
        $this->assertSame(['elections.blockers.secrecy'], ElectionLifecycle::votingBlockers($this->election));
        app(ElectionLifecycle::class)->advanceAll();
        $this->assertSame(ElectionStatus::FinalCandidatesPublished, $this->election->fresh()->status);
        $this->assertCount(1, array_filter($logs->getRecords(), fn ($r) => str_contains($r->message, 'Voting could not be opened')));
        foreach (['en', 'hi'] as $locale) {
            $this->assertNotSame('elections.blockers.secrecy', trans('elections.blockers.secrecy', [], $locale));
        }

        $this->app->instance(SecrecyCheck::class, $this->check(['triggers' => []])); // a warning is no blocker
        app(ElectionLifecycle::class)->advanceAll();
        $this->assertSame(ElectionStatus::VotingOpen, $this->election->fresh()->status);
        $this->app->detectEnvironment(fn () => 'testing');
    }

    /**
     * The application's account may not create triggers, so the template is
     * checked by its form (its syntax was checked once against MySQL 8.0).
     */
    public function test_the_protection_template_covers_every_trigger_the_check_asks_for(): void
    {
        $sql = (string) file_get_contents(database_path('sql/ballot_protection.sql'));
        $this->assertStringNotContainsString("\xEF\xBB\xBF", $sql, 'No BOM.');
        $this->assertSame([1, 1], [substr_count($sql, 'DELIMITER $$'), substr_count($sql, 'DELIMITER ;')]);

        $body = substr($sql, strpos($sql, 'DELIMITER $$') + 12, strpos($sql, 'DELIMITER ;') - strpos($sql, 'DELIMITER $$') - 12);
        $statements = array_filter(array_map(fn (string $s): string => trim((string) preg_replace('/^--.*$/m', '', $s)), explode('$$', $body)));
        $names = [];
        foreach ($statements as $statement) {
            $this->assertSame(1, preg_match('/^CREATE TRIGGER (\w+) BEFORE (UPDATE|DELETE) ON (ballot_records|ballot_box_seals|voter_participations)\s+FOR EACH ROW\s+(SIGNAL|BEGIN\s+IF)/', $statement, $match), $statement);
            $this->assertStringContainsString("SIGNAL SQLSTATE '45000'", $statement);
            $names[] = $match[1];
        }
        $this->assertEqualsCanonicalizing(self::GOOD['triggers'], $names);
        $this->assertDoesNotMatchRegularExpression('/^\s*(GRANT|REVOKE|INSERT|UPDATE|DELETE|DROP|ALTER)\b/mi', $sql, 'Nothing else is run.');
    }
}
