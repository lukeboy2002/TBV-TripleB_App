<?php

namespace Tests;

use Illuminate\Database\Migrations\Migrator;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Tests verversen de database (RefreshDatabase). Ze mogen daarom nooit de gedeelde MySQL-database
     * van de site raken, ook niet als de config gecachet is. Deze controle draait vóór het verversen.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $connection = $app['config']->get('database.default');

        if ($connection !== 'sqlite' || $app['config']->get("database.connections.{$connection}.database") !== ':memory:') {
            throw new RuntimeException("Tests draaien alleen op sqlite in het geheugen, niet op [{$connection}].");
        }

        // De site is eigenaar van de tabellen; de app heeft alleen kopieën van haar migraties voor de tests.
        $app->afterResolving('migrator', fn (Migrator $migrator) => $migrator->path(base_path('tests/database/migrations')));

        return $app;
    }
}
