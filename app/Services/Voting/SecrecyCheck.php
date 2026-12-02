<?php

namespace App\Services\Voting;

use Illuminate\Support\Facades\DB;
use PDO;
use Throwable;

/**
 * Does this installation keep ballots secret? Reads the database structure and
 * server settings; changes nothing and reads no ballot.
 *
 *  error   — choices could be linked to members, or be recorded outside the
 *            ballot store. In production voting does not open.
 *  warning — a hardening step of docs/VOTING_AND_BALLOT_SECRECY.md is missing.
 */
class SecrecyCheck
{
    public const ERROR = 'error';

    public const WARNING = 'warning';

    public const OK = 'ok';

    private const BALLOT_COLUMNS = ['id', 'election_id', 'election_position_id', 'ballot_option_id', 'integrity_hash'];

    private const BALLOT_REFERENCES = ['ballot_options', 'election_positions'];

    /** Tools that record queries or requests. */
    private const RECORDERS = ['Laravel\\Telescope\\Telescope', 'Barryvdh\\Debugbar\\ServiceProvider', 'Fruitcake\\LaravelDebugbar\\ServiceProvider', 'Clockwork\\Clockwork', 'Laravel\\Pulse\\Pulse', 'Spatie\\LaravelRay\\Ray'];

    /** database/sql/ballot_protection.sql */
    private const PROTECTION = ['ballot_records_no_update', 'ballot_records_no_delete', 'ballot_box_seals_no_change', 'ballot_box_seals_no_delete', 'voter_participations_no_change', 'voter_participations_no_delete'];

    /** Days that binary logs may be kept before this is worth a warning. */
    private const BINLOG_DAYS = 7;

    public function passes(): bool
    {
        return array_filter($this->results(), fn (array $result): bool => $result['level'] === self::ERROR) === [];
    }

    /**
     * @return list<array{check: string, level: string, message: string}>
     */
    public function results(): array
    {
        try {
            return $this->evaluate($this->facts());
        } catch (Throwable $e) {
            report($e);

            return [['check' => 'readable', 'level' => self::ERROR, 'message' => 'The database settings could not be read.']];
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function facts(): array
    {
        $schema = DB::connection()->getDatabaseName();
        $rows = fn (string $sql): array => array_map(fn (object $row): array => array_change_key_case((array) $row), DB::select($sql, [$schema]));
        // SHOW takes no bound values.
        $variables = collect(DB::select("show global variables where variable_name in ('general_log', 'log_bin', 'binlog_expire_logs_seconds', 'binlog_rows_query_log_events')"))->pluck('Value', 'Variable_name');

        return [
            'columns' => array_column($rows("select column_name as c from information_schema.columns where table_schema = ? and table_name = 'ballot_records' order by ordinal_position"), 'c'),
            'references' => array_values(array_unique(array_column($rows("select distinct referenced_table_name as t from information_schema.key_column_usage where table_schema = ? and table_name = 'ballot_records' and referenced_table_name is not null"), 't'))),
            'referenced_by' => array_column($rows("select distinct table_name as t from information_schema.key_column_usage where referenced_table_schema = ? and referenced_table_name = 'ballot_records'"), 't'),
            'engines' => array_values(array_unique(array_column($rows("select engine as e from information_schema.tables where table_schema = ? and table_name in ('ballot_records', 'voter_participations', 'ballot_box_seals')"), 'e'))),
            'insert_triggers' => array_column($rows("select trigger_name as t from information_schema.triggers where trigger_schema = ? and event_manipulation = 'INSERT' and event_object_table in ('ballot_records', 'voter_participations')"), 't'),
            'triggers' => array_column($rows('select trigger_name as t from information_schema.triggers where trigger_schema = ?'), 't'),
            'general_log' => $variables->get('general_log'),
            'log_bin' => $variables->get('log_bin'),
            'binlog_seconds' => (int) $variables->get('binlog_expire_logs_seconds'),
            'binlog_queries' => $variables->get('binlog_rows_query_log_events'),
            'emulated_prepares' => (bool) DB::connection()->getPdo()->getAttribute(PDO::ATTR_EMULATE_PREPARES),
            'recorders' => array_values(array_filter(self::RECORDERS, 'class_exists')),
            'integrity_key' => (string) config('voting.integrity_key', '') !== '',
            'exception_arguments' => ! filter_var(ini_get('zend.exception_ignore_args'), FILTER_VALIDATE_BOOLEAN),
        ];
    }

    /**
     * @param  array<string, mixed>  $facts
     * @return list<array{check: string, level: string, message: string}>
     */
    private function evaluate(array $facts): array
    {
        $sort = function (array $values): array {
            sort($values);

            return $values;
        };
        $binlogDays = round($facts['binlog_seconds'] / 86400, 1);

        return [
            self::result('ballot_columns', $facts['columns'] === self::BALLOT_COLUMNS, self::ERROR,
                'The ballot table has exactly its five columns: no identity, no time.', 'The ballot table does not have exactly its five columns.'),
            self::result('ballot_references', $sort($facts['references']) === self::BALLOT_REFERENCES && $facts['referenced_by'] === [], self::ERROR,
                'Ballots are linked to contests and options only.', 'The ballot table is linked to other tables.'),
            self::result('engine', $facts['engines'] === ['InnoDB'], self::ERROR,
                'Participation and ballot are stored in one transaction.', 'A voting table does not support transactions.'),
            self::result('insert_triggers', $facts['insert_triggers'] === [], self::ERROR,
                'No trigger runs when a vote is stored.', 'A trigger runs when a vote is stored: '.implode(', ', $facts['insert_triggers'])),
            self::result('general_log', strtoupper((string) $facts['general_log']) === 'OFF', self::ERROR,
                'The general query log is off.', 'The general query log is on: it records every choice together with the session.'),
            self::result('binlog_queries', in_array(strtoupper((string) $facts['binlog_queries']), ['OFF', ''], true), self::ERROR,
                'The binary log does not record queries.', 'The binary log also records queries (binlog_rows_query_log_events).'),
            self::result('emulated_prepares', $facts['emulated_prepares'] === false, self::ERROR,
                'Choices are sent apart from the SQL text.', 'Prepared statements are emulated: choices become part of the SQL text.'),
            self::result('recorders', $facts['recorders'] === [], self::ERROR,
                'No tool that records queries or requests is installed.', 'A tool that records queries or requests is installed: '.implode(', ', $facts['recorders'])),
            self::result('binlog', strtoupper((string) $facts['log_bin']) !== 'ON' || ($binlogDays > 0 && $binlogDays <= self::BINLOG_DAYS), self::WARNING,
                'The binary log is off or kept for a short time.', "The binary log is kept for {$binlogDays} days (0 = without limit): it holds both sides of every vote. Limit access and retention."),
            self::result('integrity_key', $facts['integrity_key'] === true, self::WARNING,
                'Ballots have their own integrity key.', 'VOTING_INTEGRITY_KEY is not set; the application key is used and must never be changed.'),
            self::result('exception_arguments', $facts['exception_arguments'] === false, self::WARNING,
                'Errors do not carry function arguments.', 'zend.exception_ignore_args is off.'),
            self::result('protection', array_diff(self::PROTECTION, $facts['triggers']) === [], self::WARNING,
                'The database refuses to change or delete ballots.', 'database/sql/ballot_protection.sql has not been applied.'),
        ];
    }

    /**
     * @return array{check: string, level: string, message: string}
     */
    private static function result(string $check, bool $passed, string $level, string $good, string $bad): array
    {
        return ['check' => $check, 'level' => $passed ? self::OK : $level, 'message' => $passed ? $good : $bad];
    }
}
