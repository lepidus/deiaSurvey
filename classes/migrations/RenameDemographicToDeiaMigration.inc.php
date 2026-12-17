<?php

use Illuminate\Database\Connection;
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

        $db = Capsule::connection();
        foreach ($renames as $oldTable => $newTable) {
            if (Capsule::schema()->hasTable($oldTable) && !Capsule::schema()->hasTable($newTable)) {
                Capsule::schema()->rename($oldTable, $newTable);
            }
        }

        if ($db->getDriverName() === 'mysql') {
            $this->renameForeignKeys($db, array_values($renames));
            $this->removeEmptyLegacyTables($db, $renames);
        }
    }

    // The previous install migration may recreate demographic_* in this same request.
    // MySQL keeps explicitly named constraints on rename and requires schema-wide uniqueness.
    private function renameForeignKeys(Connection $db, array $tables): void
    {
        $keys = $db->table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', $db->getDatabaseName())
            ->whereIn('TABLE_NAME', $tables)
            ->whereIn('CONSTRAINT_NAME', [
                'demographic_questions_context_id_foreign',
                'demographic_question_settings_demographic_question_id_foreign',
                'demographic_response_options_demographic_question_id_foreign',
                'demographic_response_option_settings_option_id',
                'demographic_responses_demographic_question_id_foreign',
                'demographic_responses_user_id_foreign',
                'demographic_response_settings_demographic_response_id_foreign',
            ])
            ->whereNotNull('REFERENCED_TABLE_NAME')
            ->get();

        foreach ($keys as $key) {
            $name = $key->CONSTRAINT_NAME;
            // All seven legacy keys are single-column ON DELETE CASCADE constraints.
            // Replace each in one statement so a failed ADD cannot leave it unprotected.
            $grammar = $db->getQueryGrammar();
            $db->statement(sprintf(
                'ALTER TABLE %s DROP FOREIGN KEY %s, ADD CONSTRAINT %s FOREIGN KEY (%s) REFERENCES %s (%s) ON DELETE CASCADE',
                $grammar->wrap($key->TABLE_NAME),
                $grammar->wrap($name),
                $grammar->wrap(str_replace('demographic_', 'deia_', $name)),
                $grammar->wrap($key->COLUMN_NAME),
                $grammar->wrap($key->REFERENCED_TABLE_NAME),
                $grammar->wrap($key->REFERENCED_COLUMN_NAME)
            ));
        }
    }

    // Installer::postInstall on the previous upgrade may have recreated empty tables.
    private function removeEmptyLegacyTables(Connection $db, array $renames): void
    {
        $schema = $db->getSchemaBuilder();
        $empty = [];
        foreach ($renames as $old => $new) {
            if (!$schema->hasTable($old)) {
                continue;
            }
            if (!$schema->hasTable($new) || $db->table($old)->exists()) {
                return;
            }
            $empty[] = $old;
        }
        foreach (array_reverse($empty) as $table) {
            $schema->drop($table);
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
