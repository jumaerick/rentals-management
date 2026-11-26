<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Refuse to run against anything but a dedicated test database, so
     * RefreshDatabase can never wipe the dev database (e.g. when config is cached).
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $connection = $app['config']->get('database.default');
        $database = (string) $app['config']->get("database.connections.{$connection}.database");

        $isSafe = $database === ':memory:' || str_ends_with($database, '_test') || str_ends_with($database, '_testing');

        if (! $isSafe) {
            throw new RuntimeException(
                "Refusing to run tests against database [{$database}] on [{$connection}]. "
                .'Use an in-memory SQLite DB or one whose name ends in _test (and run `php artisan config:clear`).'
            );
        }

        return $app;
    }
}
