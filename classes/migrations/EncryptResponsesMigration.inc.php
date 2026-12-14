<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Capsule\Manager as Capsule;
use APP\plugins\generic\deiaSurvey\classes\migrations\ResponseEncryptionRepair;

class EncryptResponsesMigration extends Migration
{
    public function up(): void
    {
        (new ResponseEncryptionRepair())->run(Capsule::connection());
    }
}
