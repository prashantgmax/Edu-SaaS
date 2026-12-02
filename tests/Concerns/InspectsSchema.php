<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * Reads the real MySQL schema (information_schema) of the test database.
 */
trait InspectsSchema
{
    /**
     * SRS §18 tables — all must exist.
     */
    protected const SRS_TABLES = [
        // User & Membership
        'users', 'members', 'member_documents', 'member_addresses', 'member_memberships',
        'membership_plans', 'membership_payments', 'membership_cards', 'locations',
        // Administration
        'roles', 'permissions', 'role_permissions', 'admin_assignments', 'admin_activity_logs', 'login_logs',
        // Election
        'elections', 'election_levels', 'election_positions', 'election_rules', 'nominations',
        'nomination_documents', 'nomination_payments', 'candidates',
        // Voter & Ballot
        'voter_eligibility', 'voter_list_versions', 'voting_sessions', 'ballot_records', 'ballot_options',
        // Results & Audit
        'election_results', 'election_result_logs', 'election_audit_logs',
        // Other
        'notifications', 'notification_templates', 'payment_transactions', 'support_tickets',
        'support_replies', 'website_settings', 'file_uploads',
    ];

    /**
     * Supporting tables (roadmap Phase 2 + C-25 position master).
     */
    protected const SUPPORTING_TABLES = [
        'otp_verifications', 'password_reset_tokens', 'sessions', 'jobs', 'job_batches', 'failed_jobs',
        'cache', 'cache_locks', 'personal_access_tokens', 'master_options', 'membership_status_history',
        'nomination_status_history', 'election_status_history', 'voter_participations', 'approval_requests',
        'payment_webhooks', 'payment_refunds', 'payment_receipts', 'id_sequences', 'notification_logs',
        'communication_consents', 'website_pages', 'notices', 'gallery_albums', 'gallery_images',
        'leadership_profiles', 'support_ticket_categories', 'ballot_box_seals', 'positions',
    ];

    /**
     * @return list<string>
     */
    protected function existingTables(): array
    {
        return array_map(
            fn ($row) => $row->t,
            DB::select("select table_name as t from information_schema.tables where table_schema = database() and table_type = 'BASE TABLE'"),
        );
    }

    /**
     * @return array<string, object> column name => {data_type, column_type, is_nullable, extra, collation_name}
     */
    protected function columns(string $table): array
    {
        $rows = DB::select(
            'select column_name as name, data_type as data_type, column_type as column_type,
                    is_nullable as is_nullable, extra as extra, collation_name as collation_name,
                    numeric_precision as numeric_precision, numeric_scale as numeric_scale
             from information_schema.columns where table_schema = database() and table_name = ? order by ordinal_position',
            [$table],
        );

        $columns = [];
        foreach ($rows as $row) {
            $columns[$row->name] = $row;
        }

        return $columns;
    }

    /**
     * @return list<list<string>> column lists of every UNIQUE index (incl. primary key)
     */
    protected function uniqueIndexes(string $table): array
    {
        $rows = DB::select(
            'select index_name as name, column_name as col from information_schema.statistics
             where table_schema = database() and table_name = ? and non_unique = 0 order by index_name, seq_in_index',
            [$table],
        );

        $indexes = [];
        foreach ($rows as $row) {
            $indexes[$row->name][] = $row->col;
        }

        return array_values($indexes);
    }

    /**
     * @return list<array{name: string, columns: list<string>, referenced_table: string, referenced_columns: list<string>}>
     */
    protected function foreignKeys(string $table): array
    {
        $rows = DB::select(
            'select constraint_name as name, column_name as col, referenced_table_name as ref_table, referenced_column_name as ref_col
             from information_schema.key_column_usage
             where table_schema = database() and table_name = ? and referenced_table_name is not null
             order by constraint_name, ordinal_position',
            [$table],
        );

        $keys = [];
        foreach ($rows as $row) {
            $keys[$row->name]['name'] = $row->name;
            $keys[$row->name]['columns'][] = $row->col;
            $keys[$row->name]['referenced_table'] = $row->ref_table;
            $keys[$row->name]['referenced_columns'][] = $row->ref_col;
        }

        return array_values($keys);
    }

    /**
     * Tables that hold a foreign key pointing at $table.
     *
     * @return list<string>
     */
    protected function tablesReferencing(string $table): array
    {
        return array_values(array_unique(array_map(
            fn ($row) => $row->t,
            DB::select(
                'select table_name as t from information_schema.key_column_usage
                 where table_schema = database() and referenced_table_name = ?',
                [$table],
            ),
        )));
    }
}
