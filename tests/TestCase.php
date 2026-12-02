<?php

namespace Tests;

use App\Services\Otp\Channels\FakeOtpChannel;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Boot the application and refuse to continue unless the tests point at a
     * dedicated test database. This runs before RefreshDatabase, so a cached
     * config, a stray DB_DATABASE variable or an edited phpunit.xml can never
     * make migrate:fresh wipe the real `eams` database.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $connection = (string) $app['config']->get('database.default');
        $database = (string) $app['config']->get("database.connections.{$connection}.database");

        $isTestDatabase = str_ends_with($database, '_testing') || $database === ':memory:';

        if (! $app->environment('testing') || ! $isTestDatabase) {
            throw new RuntimeException(sprintf(
                'Refusing to run tests: environment [%s], connection [%s], database [%s]. '
                .'Tests must use a database whose name ends in "_testing" (see phpunit.xml).',
                $app->environment(),
                $connection,
                $database,
            ));
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Blade layouts call @vite; tests must not depend on a built manifest.
        $this->withoutVite();

        // The fake OTP channel keeps codes in a static store; start each test clean.
        FakeOtpChannel::reset();
    }
}
