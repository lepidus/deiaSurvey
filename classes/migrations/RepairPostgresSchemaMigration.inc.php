<?php

use Illuminate\Database\Migrations\Migration;
use APP\plugins\generic\deiaSurvey\classes\migrations\SchemaMigration;
use Illuminate\Database\Capsule\Manager as Capsule;

class RepairPostgresSchemaMigration extends Migration
{
    public function up(): void
    {
        if (Capsule::connection()->getDriverName() === 'pgsql') {
            (new SchemaMigration())->up();
        }
    }

    public function down(): void
    {
        // Keep existing schema and survey data if a subsequent upgrade step fails.
    }
}
