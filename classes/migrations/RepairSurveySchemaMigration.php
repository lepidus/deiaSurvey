<?php

namespace APP\plugins\generic\deiaSurvey\classes\migrations;

use Illuminate\Database\Migrations\Migration;

class RepairSurveySchemaMigration extends Migration
{
    public function up(): void
    {
        (new SchemaMigration())->repairStructure();
    }

    public function down(): void
    {
        // Keep existing schema and survey data if a subsequent upgrade step fails.
    }
}
