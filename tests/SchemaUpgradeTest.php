<?php

namespace APP\plugins\generic\deiaSurvey\tests;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class SchemaUpgradeTest extends TestCase
{
    public function testUpgradeReachesDatabaseWithPreviousInstallMigrationAlreadyLoaded(): void
    {
        // PHP cannot replace the previous plugin's class during the upload request.
        // Use a fresh process so the test bootstrap cannot load the new class first.
        $script = <<<'PHP'
namespace APP\plugins\generic\deiaSurvey\classes\migrations;

class SchemaMigration
{
    public function up(): void
    {
        throw new \LogicException('Upgrade invoked the previous installation code');
    }
}

class DatabaseProbe
{
    public static function connection()
    {
        throw new \RuntimeException('reached database');
    }
}

require $argv[1];
class_alias(DatabaseProbe::class, 'Illuminate\Database\Capsule\Manager');
require $argv[2];
try {
    (new \RepairSurveySchemaMigration())->up();
} catch (\RuntimeException $e) {
    echo $e->getMessage();
}
PHP;
        $migration = new \ReflectionClass(\Illuminate\Database\Migrations\Migration::class);
        $process = new Process([
            PHP_BINARY,
            '-r',
            $script,
            $migration->getFileName(),
            dirname(__DIR__) . '/classes/migrations/RepairSurveySchemaMigration.inc.php',
        ]);
        $process->run();
        self::assertTrue($process->isSuccessful(), $process->getErrorOutput());
        self::assertSame('reached database', $process->getOutput());
    }
}
