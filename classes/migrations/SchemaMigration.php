<?php

namespace APP\plugins\generic\deiaSurvey\classes\migrations;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Migrations\Migration;

// PKP loads this class before replacing the files. Upgrade migrations must not call back into it.
class SchemaMigration extends Migration
{
    public function up(): void
    {
        require_once __DIR__ . '/RepairSurveySchemaMigration.inc.php';

        (new \RepairSurveySchemaMigration())->up();
        (new ResponseEncryptionRepair())->run(Capsule::connection());
    }
}
