<?php

namespace APP\plugins\generic\deiaSurvey\tests\helpers;

require_once(__DIR__ . '/../../autoload.php');
import('lib.pkp.tests.PKPTestCase');

use Illuminate\Database\Capsule\Manager as DB;
use PKPTestCase;
use Illuminate\Database\Connection;

abstract class RepairTestCase extends PKPTestCase
{
    private $fixture;
    private $tables = [];

    protected function fixtureDatabase(): Connection
    {
        // Schema inspection needs real tables. Keep the application's connection prefix untouched.
        $connection = DB::connection();
        $class = get_class($connection);
        $this->fixture = new $class(
            $connection->getPdo(),
            $connection->getDatabaseName(),
            'deia_test_' . bin2hex(random_bytes(6)) . '_',
            $connection->getConfig()
        );
        return $this->fixture;
    }

    protected function createFixtureTable(string $table, callable $definition): void
    {
        $this->fixture->getSchemaBuilder()->create($table, $definition);
        $this->tables[] = $table;
    }

    protected function tearDown(): void
    {
        try {
            foreach (array_reverse($this->tables) as $table) {
                $this->fixture->getSchemaBuilder()->dropIfExists($table);
            }
        } finally {
            parent::tearDown();
        }
    }
}
