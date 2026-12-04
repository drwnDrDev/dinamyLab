<?php

namespace Tests\Feature;

use RuntimeException;
use Tests\TestCase;

class TestDatabaseSafetyTest extends TestCase
{
    public function test_rechaza_mysql_antes_de_ejecutar_los_rasgos_de_base_de_datos(): void
    {
        $this->app['config']->set('database.default', 'mysql');
        $this->app['config']->set('database.connections.mysql', [
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'port' => '1',
            'database' => 'guard_probe_only',
            'username' => 'guard_probe_only',
            'password' => '',
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
        ]);

        try {
            $this->setUpTraits();
            $this->fail('Se esperaba que el guard rechazara la conexión MySQL.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'Unsafe test database configuration. Expected APP_ENV=testing and SQLite :memory:; refusing to run database test traits.',
                $exception->getMessage()
            );
        }

        $this->assertArrayNotHasKey('mysql', $this->app['db']->getConnections());
    }
}
