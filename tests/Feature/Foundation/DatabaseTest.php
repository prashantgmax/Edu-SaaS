<?php

namespace Tests\Feature\Foundation;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 1: database connects on MySQL 8 with utf8mb4 (required for Hindi).
 */
class DatabaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_connection_is_mysql_8(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());

        $version = (string) DB::selectOne('select version() as v')->v;
        $this->assertMatchesRegularExpression('/^8\./', $version);
    }

    public function test_connection_and_database_use_utf8mb4_unicode_ci(): void
    {
        $this->assertSame('utf8mb4', config('database.connections.mysql.charset'));
        $this->assertSame('utf8mb4_unicode_ci', config('database.connections.mysql.collation'));

        $row = DB::selectOne('select @@character_set_connection as cs, @@collation_connection as co, @@character_set_database as dbcs, @@collation_database as dbco');
        $this->assertSame('utf8mb4', $row->cs);
        $this->assertSame('utf8mb4_unicode_ci', $row->co);
        $this->assertSame('utf8mb4', $row->dbcs);
        $this->assertSame('utf8mb4_unicode_ci', $row->dbco);
    }

    public function test_tables_are_created_with_utf8mb4_innodb(): void
    {
        $row = DB::selectOne(
            'select engine as table_engine, table_collation as collation_name from information_schema.tables where table_schema = database() and table_name = ?',
            ['users'],
        );

        $this->assertSame('InnoDB', $row->table_engine);
        $this->assertSame('utf8mb4_unicode_ci', $row->collation_name);
    }

    public function test_hindi_text_round_trips_unchanged(): void
    {
        $name = 'श्रीमती क्षमा द्विवेदी';

        $user = User::factory()->create(['name' => $name]);

        $this->assertSame($name, User::query()->findOrFail($user->id)->name);
    }

    public function test_session_time_zone_is_utc(): void
    {
        $this->assertSame('+00:00', DB::selectOne('select @@session.time_zone as tz')->tz);
    }
}
