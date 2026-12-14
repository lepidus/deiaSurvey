<?php

namespace APP\plugins\generic\deiaSurvey\classes\migrations;

use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;

class QuestionStructureRepair
{
    public function repair(Connection $db): void
    {
        $schema = $db->getSchemaBuilder();
        if (!$schema->hasColumn('deia_questions', 'deia_question_block_id')) {
            $schema->table('deia_questions', function (Blueprint $table) {
                $table->bigInteger('deia_question_block_id')->nullable();
            });
        }
        foreach (['deia_question_blocks', 'deia_questions', 'deia_response_options'] as $name) {
            if (!$schema->hasColumn($name, 'seq')) {
                $schema->table($name, function (Blueprint $table) {
                    $table->float('seq', 8, 2)->nullable();
                });
            }
        }

        $db->transaction(function () use ($db) {
            $this->assignUnlinkedQuestions($db);
            $this->fillSequence($db, 'deia_question_blocks', 'context_id', 'deia_question_block_id');
            $this->fillSequence($db, 'deia_questions', 'deia_question_block_id', 'deia_question_id');
            $this->fillSequence($db, 'deia_response_options', 'deia_question_id', 'deia_response_option_id');
        });
    }

    private function assignUnlinkedQuestions(Connection $db): void
    {
        $unlinked = $db->table('deia_questions')->whereNull('deia_question_block_id');
        foreach ((clone $unlinked)->distinct()->pluck('context_id') as $contextId) {
            $blocks = $db->table('deia_question_blocks')->where('context_id', $contextId);
            $blockId = $blocks->orderByRaw('CASE WHEN is_active = 1 THEN 0 ELSE 1 END')
                ->orderBy('seq')
                ->orderBy('deia_question_block_id')->value('deia_question_block_id');
            if (!$blockId) {
                $blockId = $db->table('deia_question_blocks')->insertGetId([
                    'context_id' => $contextId,
                    'seq' => 1,
                    'is_active' => 1,
                ], 'deia_question_block_id');
                $this->insertDefaultQuestionBlockSettings($db, $blockId);
            }
            (clone $unlinked)->where('context_id', $contextId)->update(['deia_question_block_id' => $blockId]);
        }
    }

    private function fillSequence(Connection $db, string $table, string $parent, string $id): void
    {
        $missing = $db->table($table)->whereNull('seq');
        foreach ((clone $missing)->distinct()->pluck($parent) as $parentId) {
            $sequence = (float) $db->table($table)->where($parent, $parentId)->max('seq');
            $ids = (clone $missing)->where($parent, $parentId)->orderBy($id)->pluck($id);
            foreach ($ids as $rowId) {
                (clone $missing)->where($id, $rowId)->update(['seq' => ++$sequence]);
            }
        }
    }

    private function insertDefaultQuestionBlockSettings(Connection $db, int $questionBlockId): void
    {
        $defaultTitles = [
            'en_US' => 'SciELO Questions',
            'pt_BR' => 'Perguntas SciELO',
            'es_ES' => 'Preguntas SciELO',
        ];
        $defaultDescriptions = [
            'en_US' => 'Standard SciELO questions for collecting demographic and identity data.',
            'pt_BR' => 'Perguntas padrão SciELO para coletar dados demográficos e identitários.',
            'es_ES' => 'Preguntas estándar SciELO para recopilar datos demográficos e identitarios.',
        ];

        foreach ($defaultTitles as $locale => $title) {
            $db->table('deia_question_block_settings')->insert([
                'deia_question_block_id' => $questionBlockId,
                'locale' => $locale,
                'setting_name' => 'title',
                'setting_value' => $title,
            ]);
            $db->table('deia_question_block_settings')->insert([
                'deia_question_block_id' => $questionBlockId,
                'locale' => $locale,
                'setting_name' => 'description',
                'setting_value' => $defaultDescriptions[$locale],
            ]);
        }
    }
}
