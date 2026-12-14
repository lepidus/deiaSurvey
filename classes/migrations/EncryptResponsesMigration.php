<?php

namespace APP\plugins\generic\deiaSurvey\classes\migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class EncryptResponsesMigration extends Migration
{
    public function up(): void
    {
        (new ResponseEncryptionRepair())->run(DB::connection());
    }
}
