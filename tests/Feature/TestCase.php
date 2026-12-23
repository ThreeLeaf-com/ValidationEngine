<?php

namespace Tests\Feature;

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Orchestra\Testbench\TestCase as OrchestraTestCase;
use ThreeLeaf\ValidationEngine\Providers\ValidationServiceProvider;

abstract class TestCase extends OrchestraTestCase
{

    /**
     * Setup the test environment.
     */
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite') {
            /* Enable foreign key constraints for SQLite */
            DB::statement('PRAGMA foreign_keys=ON;');
        }
    }

    /**
     * Get package providers.
     *
     * @param Application $app
     *
     * @return array
     */
    protected function getPackageProviders($app): array
    {
        return [
            ValidationServiceProvider::class,
        ];
    }

    /**
     * Define environment setup.
     *
     * @param Application $app
     *
     * @return void
     */
    protected function getEnvironmentSetUp($app): void
    {
        /* Use SQLite in-memory database for testing. */
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        $this->setUpRoutes($app);
    }

    /**
     * Turn on the API with middleware that allows every request. RouteProtectionTest covers the protection.
     *
     * @param Application $app
     *
     * @return void
     */
    protected function setUpRoutes($app): void
    {
        $app['config']->set('validation-engine.routes', [
            'enabled' => true,
            'middleware' => ['api', AllowEveryRequest::class],
        ]);
    }
}
