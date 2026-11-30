<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUpTraits()
    {
        $this->guardTestDatabaseConfiguration();

        return parent::setUpTraits();
    }

    protected function guardTestDatabaseConfiguration(): void
    {
        $config = $this->app['config'];
        $connectionName = $config->get('database.default');
        $connection = $config->get("database.connections.{$connectionName}", []);

        if (
            $this->app->environment() !== 'testing'
            || $connectionName !== 'sqlite'
            || ($connection['driver'] ?? null) !== 'sqlite'
            || ($connection['database'] ?? null) !== ':memory:'
            || filled($connection['url'] ?? null)
            || isset($connection['read'])
            || isset($connection['write'])
        ) {
            throw new RuntimeException(
                'Unsafe test database configuration. Expected APP_ENV=testing and SQLite :memory:; refusing to run database test traits.'
            );
        }
    }
}
