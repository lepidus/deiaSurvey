<?php

namespace APP\plugins\generic\deiaSurvey\classes\migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class RepairPostgresSchemaMigration extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            (new SchemaMigration())->up();
        }
    }

    public function down(): void
    {
        // Keep existing schema and survey data if a subsequent upgrade step fails.
    }
}
