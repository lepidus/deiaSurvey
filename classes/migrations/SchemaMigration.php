<?php

namespace APP\plugins\generic\deiaSurvey\classes\migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// PKP loads this class before replacing the files. Upgrade migrations must not call back into it.
class SchemaMigration extends Migration
{
    public function up(): void
    {
        (new RepairSurveySchemaMigration())->up();
        (new ResponseEncryptionRepair())->run(DB::connection());
    }
}
