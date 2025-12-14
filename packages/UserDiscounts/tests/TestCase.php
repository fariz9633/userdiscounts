<?php

namespace UserDiscounts\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use UserDiscounts\UserDiscountsServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->loadMigrationsFrom(__DIR__ . '/../src/Database/Migrations');
        $this->artisan('migrate', ['--database' => 'testing'])->run();
    }

    protected function getPackageProviders($app)
    {
        return [
            UserDiscountsServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app)
    {
        // Setup default database to use sqlite :memory:
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver'   => 'sqlite',
            'database' => ':memory:',
            'prefix'   => '',
        ]);

        // Setup cache driver
        $app['config']->set('cache.default', 'array');

        // Setup auth user model
        $app['config']->set('auth.providers.users.model', \UserDiscounts\Tests\Fixtures\User::class);
    }
}

