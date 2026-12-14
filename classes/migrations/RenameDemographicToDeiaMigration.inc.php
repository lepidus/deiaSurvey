<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Schema\Blueprint;

class RenameDemographicToDeiaMigration extends Migration
{
    public function up(): void
    {
        $this->renameTables();
        $this->renameColumns();
        $this->renameSettings();
    }

    private function renameTables(): void
    {
        $renames = [
            'demographic_questions' => 'deia_questions',
            'demographic_question_settings' => 'deia_question_settings',
            'demographic_response_options' => 'deia_response_options',
            'demographic_response_option_settings' => 'deia_response_option_settings',
            'demographic_responses' => 'deia_responses',
            'demographic_response_settings' => 'deia_response_settings',
            'demographic_forms' => 'deia_question_blocks',
            'demographic_form_settings' => 'deia_question_block_settings',
        ];

        foreach ($renames as $oldTable => $newTable) {
            if (Capsule::schema()->hasTable($oldTable) && !Capsule::schema()->hasTable($newTable)) {
                Capsule::schema()->rename($oldTable, $newTable);
            }
        }
    }

    private function renameColumns(): void
    {
        $renames = [
            'deia_questions' => [
                'demographic_question_id' => 'deia_question_id',
            ],
            'deia_question_settings' => [
                'demographic_question_setting_id' => 'deia_question_setting_id',
                'demographic_question_id' => 'deia_question_id',
            ],
            'deia_response_options' => [
                'demographic_response_option_id' => 'deia_response_option_id',
                'demographic_question_id' => 'deia_question_id',
            ],
            'deia_response_option_settings' => [
                'demographic_response_option_setting_id' => 'deia_response_option_setting_id',
                'demographic_response_option_id' => 'deia_response_option_id',
            ],
            'deia_responses' => [
                'demographic_response_id' => 'deia_response_id',
                'demographic_question_id' => 'deia_question_id',
            ],
            'deia_response_settings' => [
                'demographic_response_setting_id' => 'deia_response_setting_id',
                'demographic_response_id' => 'deia_response_id',
            ],
            'deia_question_blocks' => [
                'demographic_form_id' => 'deia_question_block_id',
            ],
            'deia_question_block_settings' => [
                'demographic_form_setting_id' => 'deia_question_block_setting_id',
                'demographic_form_id' => 'deia_question_block_id',
            ],
        ];

        foreach ($renames as $tableName => $columns) {
            if (!Capsule::schema()->hasTable($tableName)) {
                continue;
            }

            Capsule::schema()->table($tableName, function (Blueprint $table) use ($columns, $tableName) {
                foreach ($columns as $oldColumn => $newColumn) {
                    if (Capsule::schema()->hasColumn($tableName, $oldColumn)
                        && !Capsule::schema()->hasColumn($tableName, $newColumn)
                    ) {
                        $table->renameColumn($oldColumn, $newColumn);
                    }
                }
            });
        }
    }

    private function renameSettings(): void
    {
        if (Capsule::schema()->hasTable('author_settings')) {
            Capsule::table('author_settings')
                ->where('setting_name', '=', 'demographicToken')
                ->update(['setting_name' => 'deiaToken']);
            Capsule::table('author_settings')
                ->where('setting_name', '=', 'demographicOrcid')
                ->update(['setting_name' => 'deiaOrcid']);
        }
    }
}
