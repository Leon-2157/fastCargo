<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();

        // Prevent RefreshDatabase from ever touching the live database when config:cache overrides phpunit.xml.
        $defaultConnection = $app['config']->get('database.default');
        $activeDatabase = (string) $app['config']->get("database.connections.{$defaultConnection}.database");
        if ($defaultConnection === 'mysql' && $activeDatabase !== 'FastCargo_test') {
            throw new \RuntimeException(
                "Refusing to run tests against non-test MySQL database '{$activeDatabase}'. Clear config cache (php artisan optimize:clear) first."
            );
        }

        return $app;
    }
}
