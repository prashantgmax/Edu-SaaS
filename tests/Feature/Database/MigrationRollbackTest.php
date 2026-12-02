<?php

namespace Tests\Feature\Database;

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\InspectsSchema;
use Tests\TestCase;

/**
 * Phase 2: every migration rolls back cleanly and re-applies on an empty
 * database. Runs only against the guarded *_testing database (TestCase).
 * Deliberately does not use RefreshDatabase: DDL cannot run in a transaction.
 */
class MigrationRollbackTest extends TestCase
{
    use InspectsSchema;

    public function test_full_rollback_and_remigration(): void
    {
        Artisan::call('migrate:fresh', ['--force' => true]);
        $this->assertContains('ballot_records', $this->existingTables());

        // Roll back everything (each migration's down() runs, newest first).
        $this->assertSame(0, Artisan::call('migrate:reset', ['--force' => true]));
        $this->assertSame(['migrations'], array_values(array_diff($this->existingTables(), [])));

        // Re-apply on the now-empty schema.
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $tables = $this->existingTables();
        foreach (array_merge(self::SRS_TABLES, self::SUPPORTING_TABLES) as $table) {
            $this->assertContains($table, $tables);
        }

        // Phase 1 table altered in Phase 2: the added columns come and go cleanly.
        $this->assertTrue(Schema::hasColumns('users', ['mobile', 'mobile_verified_at', 'role_id', 'account_status']));

        // Leave the schema migrated for any test that runs after this one.
        RefreshDatabaseState::$migrated = true;
    }

    public function test_phase_two_rollback_restores_the_phase_one_users_table(): void
    {
        Artisan::call('migrate:fresh', ['--force' => true]);

        // Roll back every migration from Phase 2 onwards (first Phase 2 file: 2026_11_29_200100).
        $steps = count(array_filter(
            array_map('basename', glob(database_path('migrations/*.php')) ?: []),
            fn (string $file): bool => strcmp($file, '2026_11_29_200100') >= 0,
        ));
        $this->assertGreaterThanOrEqual(15, $steps);
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--step' => $steps, '--force' => true]));

        $this->assertNotContains('roles', $this->existingTables());
        $this->assertNotContains('ballot_records', $this->existingTables());
        $this->assertContains('users', $this->existingTables());
        $this->assertFalse(Schema::hasColumn('users', 'mobile'));
        $this->assertFalse(Schema::hasColumn('users', 'role_id'));
        $this->assertTrue(Schema::hasColumn('users', 'locale'));

        Artisan::call('migrate', ['--force' => true]);
        $this->assertTrue(Schema::hasColumn('users', 'role_id'));

        RefreshDatabaseState::$migrated = true;
    }
}
