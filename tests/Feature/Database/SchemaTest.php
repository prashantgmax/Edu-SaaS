<?php

namespace Tests\Feature\Database;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InspectsSchema;
use Tests\TestCase;

/**
 * Phase 2: R-18-01 (all SRS tables), R-18-02 (keys, uniques), utf8mb4,
 * DECIMAL(12,2) money, no FLOAT/DOUBLE anywhere.
 */
class SchemaTest extends TestCase
{
    use InspectsSchema, RefreshDatabase;

    public function test_every_srs_table_exists(): void
    {
        $missing = array_diff(self::SRS_TABLES, $this->existingTables());

        $this->assertSame([], array_values($missing), 'Missing SRS §18 tables');
        $this->assertCount(38, self::SRS_TABLES);
    }

    public function test_every_supporting_table_exists(): void
    {
        $missing = array_diff(self::SUPPORTING_TABLES, $this->existingTables());

        $this->assertSame([], array_values($missing), 'Missing supporting tables');
    }

    public function test_every_table_is_innodb_utf8mb4_unicode_ci(): void
    {
        $rows = DB::select(
            "select table_name as t, engine as e, table_collation as c from information_schema.tables
             where table_schema = database() and table_type = 'BASE TABLE'"
        );

        foreach ($rows as $row) {
            $this->assertSame('InnoDB', $row->e, "{$row->t} engine");
            $this->assertSame('utf8mb4_unicode_ci', $row->c, "{$row->t} collation");
        }

        $badColumns = DB::select(
            "select concat(table_name, '.', column_name) as col, collation_name as c from information_schema.columns
             where table_schema = database() and collation_name is not null and collation_name <> 'utf8mb4_unicode_ci'
               and collation_name <> 'utf8mb4_bin'"
        );
        $this->assertSame([], array_map(fn ($r) => "{$r->col} ({$r->c})", $badColumns));
    }

    public function test_no_float_or_double_columns_exist(): void
    {
        $rows = DB::select(
            "select concat(table_name, '.', column_name) as col from information_schema.columns
             where table_schema = database() and data_type in ('float', 'double', 'real')"
        );

        $this->assertSame([], array_map(fn ($r) => $r->col, $rows));
    }

    public function test_every_money_column_is_decimal_12_2(): void
    {
        $rows = DB::select(
            "select concat(table_name, '.', column_name) as col, column_type as type from information_schema.columns
             where table_schema = database()
               and (column_name in ('amount', 'registration_fee', 'renewal_fee', 'nomination_fee', 'fee_amount'))"
        );

        $this->assertGreaterThanOrEqual(12, count($rows));
        foreach ($rows as $row) {
            $this->assertSame('decimal(12,2)', $row->type, $row->col);
        }
    }

    /**
     * Roadmap Phase 2 minimum unique constraints.
     *
     * @return array<string, array{string, list<string>}>
     */
    public static function requiredUniques(): array
    {
        return [
            'users.email' => ['users', ['email']],
            'users.mobile' => ['users', ['mobile']],
            'members.membership_id' => ['members', ['membership_id']],
            'members.registration_reference' => ['members', ['registration_reference']],
            'members.user_id' => ['members', ['user_id']],
            'nominations.nomination_id' => ['nominations', ['nomination_id']],
            'nominations (election, post, member)' => ['nominations', ['election_id', 'election_position_id', 'member_id']],
            'candidates (election, post, member)' => ['candidates', ['election_id', 'election_position_id', 'member_id']],
            'voter_eligibility (version, member)' => ['voter_eligibility', ['voter_list_version_id', 'member_id']],
            'voter_participations (election, post, member)' => ['voter_participations', ['election_id', 'election_position_id', 'member_id']],
            'payment_transactions.gateway_order_id' => ['payment_transactions', ['gateway_order_id']],
            'payment_transactions.gateway_payment_id' => ['payment_transactions', ['gateway_payment_id']],
            'payment_webhooks.gateway_event_id' => ['payment_webhooks', ['gateway_event_id']],
            'payment_receipts.receipt_number' => ['payment_receipts', ['receipt_number']],
            'elections.code' => ['elections', ['code']],
            'election_positions (election, position)' => ['election_positions', ['election_id', 'position_id']],
            'membership_cards.verification_token' => ['membership_cards', ['verification_token']],
            'id_sequences.sequence_key' => ['id_sequences', ['sequence_key']],
        ];
    }

    /**
     * @param  list<string>  $columns
     */
    #[DataProvider('requiredUniques')]
    public function test_required_unique_constraint_exists(string $table, array $columns): void
    {
        $this->assertContains($columns, $this->uniqueIndexes($table), "No UNIQUE({$table}: ".implode(', ', $columns).')');
    }

    public function test_audit_tables_have_no_foreign_keys_and_hash_chain_columns(): void
    {
        foreach (['admin_activity_logs', 'login_logs', 'election_audit_logs', 'election_result_logs'] as $table) {
            $this->assertSame([], $this->foreignKeys($table), "{$table} must not have foreign keys");

            $columns = $this->columns($table);
            $this->assertArrayHasKey('prev_hash', $columns, $table);
            $this->assertArrayHasKey('hash', $columns, $table);
            $this->assertArrayHasKey('created_at', $columns, $table);
            $this->assertArrayNotHasKey('updated_at', $columns, "{$table} is append-only");
        }
    }

    public function test_never_deleted_tables_have_no_soft_delete_column(): void
    {
        $tables = [
            'ballot_records', 'ballot_options', 'ballot_box_seals', 'admin_activity_logs', 'login_logs',
            'election_audit_logs', 'election_result_logs', 'payment_transactions', 'payment_refunds',
            'payment_receipts', 'payment_webhooks', 'voter_list_versions', 'voter_eligibility', 'election_results',
        ];

        foreach ($tables as $table) {
            $this->assertArrayNotHasKey('deleted_at', $this->columns($table), "{$table} must never be (soft) deleted");
        }
    }

    public function test_no_location_based_scoping_columns_exist(): void
    {
        // C-02: the Location Master is address reference only.
        foreach (['roles', 'admin_assignments', 'elections', 'election_positions', 'voter_list_versions'] as $table) {
            $this->assertArrayNotHasKey('location_id', $this->columns($table), "{$table} must not be location-scoped");
            $this->assertArrayNotHasKey('state_id', $this->columns($table));
            $this->assertArrayNotHasKey('district_id', $this->columns($table));
        }
    }
}
