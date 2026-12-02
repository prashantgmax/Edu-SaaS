<?php

namespace Tests\Feature\Foundation;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Jobs\RecordQueueProbe;
use Tests\TestCase;

/**
 * Phase 1: Laravel Queue (database driver) + failed jobs work.
 */
class QueueTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_queue_connection_is_database_outside_tests(): void
    {
        // phpunit.xml forces "sync"; the application default (.env.example) is "database".
        $this->assertSame('database', config('queue.connections.database.driver'));
        $this->assertSame('database-uuids', config('queue.failed.driver'));
    }

    public function test_job_is_stored_and_processed_by_a_worker(): void
    {
        RecordQueueProbe::dispatch('processed')->onConnection('database');

        $this->assertSame(1, DB::table('jobs')->count());

        Artisan::call('queue:work', ['connection' => 'database', '--once' => true, '--stop-when-empty' => true]);

        $this->assertSame('processed', Cache::get('queue-probe'));
        $this->assertSame(0, DB::table('jobs')->count());
    }

    public function test_failed_job_is_recorded_in_failed_jobs(): void
    {
        RecordQueueProbe::dispatch('x', fail: true)->onConnection('database');

        Artisan::call('queue:work', ['connection' => 'database', '--once' => true, '--stop-when-empty' => true]);

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(1, DB::table('failed_jobs')->count());
        $this->assertStringContainsString('RecordQueueProbe', (string) DB::table('failed_jobs')->value('payload'));
    }
}
