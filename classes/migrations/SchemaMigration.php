<?php

namespace APP\plugins\generic\deiaSurvey\classes\migrations;

use APP\plugins\generic\deiaSurvey\classes\ConsentSettings;
use APP\core\Application;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SchemaMigration extends Migration
{
    public function up(): void
    {
        $this->repairStructure();
        (new ResponseEncryptionRepair())->run(DB::connection());
    }

    public function repairStructure(): void
    {
        $connection = DB::connection();
        if ($connection->getDriverName() === 'pgsql') {
            $connection->transaction(function () use ($connection) {
                $this->createMissingTables();
                (new QuestionStructureRepair())->repair($connection);
                $this->restorePostgresSettingsIndexes();
            });
            return;
        }

        $this->createMissingTables();
        (new QuestionStructureRepair())->repair($connection);
    }

    private function createMissingTables(): void
    {
        $db = DB::connection();
        if ($db->getSchemaBuilder()->hasTable('user_settings')) {
            ConsentSettings::migrate($db);
        }

        $applicationName = Application::get()->getName();

        if (!Schema::hasTable('deia_question_blocks')) {
            Schema::create('deia_question_blocks', function (Blueprint $table) use ($applicationName) {
                $table->bigInteger('deia_question_block_id')->autoIncrement();
                $table->bigInteger('context_id');
                $table->float('seq', 8, 2)->nullable();
                $table->smallInteger('is_active')->nullable();

                if ($applicationName == 'ojs2') {
                    $table->foreign('context_id')
                        ->references('journal_id')
                        ->on('journals')
                        ->onDelete('cascade');
                } elseif ($applicationName == 'ops') {
                    $table->foreign('context_id')
                        ->references('server_id')
                        ->on('servers')
                        ->onDelete('cascade');
                }

                $table->index(['context_id'], 'deia_question_blocks_context_id');
            });
        }

        if (!Schema::hasTable('deia_question_block_settings')) {
            Schema::create('deia_question_block_settings', function (Blueprint $table) {
                $table->bigIncrements('deia_question_block_setting_id');
                $table->bigInteger('deia_question_block_id');
                $table->string('locale', 14)->default('');
                $table->string('setting_name', 255);
                $table->longText('setting_value')->nullable();

                $table->foreign('deia_question_block_id')
                    ->references('deia_question_block_id')
                    ->on('deia_question_blocks')
                    ->onDelete('cascade');
                $table->index(['deia_question_block_id'], 'deia_question_block_settings_id');
                $table->unique(
                    ['deia_question_block_id', 'locale', 'setting_name'],
                    'deia_question_block_settings_unique'
                );
            });
        }

        if (!Schema::hasTable('deia_questions')) {
            Schema::create('deia_questions', function (Blueprint $table) use ($applicationName) {
                $table->bigInteger('deia_question_id')->autoIncrement();
                $table->bigInteger('context_id');
                $table->bigInteger('deia_question_block_id')->nullable();
                $table->float('seq', 8, 2)->nullable();
                $table->bigInteger('question_type');

                if ($applicationName == 'ojs2') {
                    $table->foreign('context_id')
                        ->references('journal_id')
                        ->on('journals')
                        ->onDelete('cascade');
                } elseif ($applicationName == 'ops') {
                    $table->foreign('context_id')
                        ->references('server_id')
                        ->on('servers')
                        ->onDelete('cascade');
                }

                $table->index(['context_id'], 'deia_questions_context_id');
                $table->foreign('deia_question_block_id')
                    ->references('deia_question_block_id')
                    ->on('deia_question_blocks')
                    ->onDelete('cascade');
                $table->index(['deia_question_block_id'], 'deia_questions_block_id');
            });
        }

        if (!Schema::hasTable('deia_question_settings')) {
            Schema::create('deia_question_settings', function (Blueprint $table) {
                $table->bigIncrements('deia_question_setting_id');
                $table->bigInteger('deia_question_id');
                $table->string('locale', 14)->default('');
                $table->string('setting_name', 255);
                $table->longText('setting_value')->nullable();

                $table->foreign('deia_question_id')
                    ->references('deia_question_id')
                    ->on('deia_questions')
                    ->onDelete('cascade');
                $table->index(['deia_question_id'], 'deia_question_settings_id');
                $table->unique(['deia_question_id', 'locale', 'setting_name'], 'deia_question_settings_unique');
            });
        }

        if (!Schema::hasTable('deia_response_options')) {
            Schema::create('deia_response_options', function (Blueprint $table) {
                $table->bigInteger('deia_response_option_id')->autoIncrement();
                $table->bigInteger('deia_question_id');
                $table->float('seq', 8, 2)->nullable();

                $table->foreign('deia_question_id')
                    ->references('deia_question_id')
                    ->on('deia_questions')
                    ->onDelete('cascade');
                $table->index(['deia_question_id'], 'deia_response_options_deia_question_id');
            });
        }

        if (!Schema::hasTable('deia_response_option_settings')) {
            Schema::create('deia_response_option_settings', function (Blueprint $table) {
                $table->bigIncrements('deia_response_option_setting_id');
                $table->bigInteger('deia_response_option_id');
                $table->string('locale', 14)->default('');
                $table->string('setting_name', 255);
                $table->longText('setting_value')->nullable();

                $table->foreign('deia_response_option_id', 'deia_response_option_settings_option_id')
                    ->references('deia_response_option_id')
                    ->on('deia_response_options')
                    ->onDelete('cascade');
                $table->index(['deia_response_option_id'], 'deia_response_option_settings_option_id');
                $table->unique(
                    ['deia_response_option_id', 'locale', 'setting_name'],
                    'deia_response_option_settings_unique'
                );
            });
        }

        if (!Schema::hasTable('deia_responses')) {
            Schema::create('deia_responses', function (Blueprint $table) {
                $table->bigInteger('deia_response_id')->autoIncrement();
                $table->bigInteger('deia_question_id');
                $table->bigInteger('user_id')->nullable();
                $table->string('external_id', 255)->nullable();
                $table->string('external_type', 10)->nullable();

                $table->foreign('deia_question_id')
                    ->references('deia_question_id')
                    ->on('deia_questions')
                    ->onDelete('cascade');
                $table->index(['deia_question_id'], 'deia_responses_deia_question_id');

                $table->foreign('user_id')
                    ->references('user_id')
                    ->on('users')
                    ->onDelete('cascade');
                $table->index(['user_id'], 'deia_responses_user_id');
            });
        }

        if (!Schema::hasTable('deia_response_settings')) {
            Schema::create('deia_response_settings', function (Blueprint $table) {
                $table->bigIncrements('deia_response_setting_id');
                $table->bigInteger('deia_response_id');
                $table->string('locale', 14)->default('');
                $table->string('setting_name', 255);
                $table->longText('setting_value')->nullable();

                $table->foreign('deia_response_id')
                    ->references('deia_response_id')
                    ->on('deia_responses')
                    ->onDelete('cascade');
                $table->index(['deia_response_id'], 'deia_response_setting_id');
                $table->unique(['deia_response_id', 'locale', 'setting_name'], 'deia_response_settings_unique');
            });
        }
    }

    private function restorePostgresSettingsIndexes(): void
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'pgsql') {
            return;
        }

        // An interrupted CREATE left the settings table and its primary key in place.
        $settings = [
            'deia_question_block_settings' => 'deia_question_block_id',
            'deia_question_settings' => 'deia_question_id',
            'deia_response_option_settings' => 'deia_response_option_id',
            'deia_response_settings' => 'deia_response_id',
        ];
        $schema = $connection->getSchemaBuilder();
        foreach ($settings as $tableName => $entityKey) {
            $existing = $connection->selectOne(
                'SELECT 1 FROM pg_index
                  WHERE indrelid = to_regclass(?) AND indisunique AND indisvalid
                    AND indnatts = 3 AND indpred IS NULL AND indexprs IS NULL
                    AND pg_get_indexdef(indexrelid, 1, true) = ?
                    AND pg_get_indexdef(indexrelid, 2, true) = ?
                    AND pg_get_indexdef(indexrelid, 3, true) = ?',
                [$tableName, $entityKey, 'locale', 'setting_name']
            );
            if (!$existing) {
                $schema->table($tableName, function (Blueprint $table) use ($tableName, $entityKey) {
                    $table->unique([$entityKey, 'locale', 'setting_name'], $tableName . '_unique');
                });
            }
        }
    }
}
