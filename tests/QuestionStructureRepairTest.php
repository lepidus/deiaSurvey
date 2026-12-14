<?php

namespace APP\plugins\generic\deiaSurvey\tests;

require_once(__DIR__ . '/helpers/RepairTestCase.php');
use APP\plugins\generic\deiaSurvey\tests\helpers\RepairTestCase;
use Illuminate\Database\Schema\Blueprint;

use APP\plugins\generic\deiaSurvey\classes\migrations\QuestionStructureRepair;

class QuestionStructureRepairTest extends RepairTestCase
{
    public function testRepairsMissingColumnsAndPartialSequencesWithoutReordering(): void
    {
        $db = $this->fixtureDatabase();
        $this->createFixtureTable('deia_question_blocks', function (Blueprint $table) {
            $table->increments('deia_question_block_id');
            $table->integer('context_id');
            $table->integer('is_active');
            $table->float('seq')->nullable();
        });
        $this->createFixtureTable('deia_question_block_settings', function (Blueprint $table) {
            $table->integer('deia_question_block_id');
            $table->string('locale');
            $table->string('setting_name');
            $table->text('setting_value');
        });
        $this->createFixtureTable('deia_questions', function (Blueprint $table) {
            $table->integer('deia_question_id')->primary();
            $table->integer('context_id');
        });
        $this->createFixtureTable('deia_response_options', function (Blueprint $table) {
            $table->integer('deia_response_option_id');
            $table->integer('deia_question_id');
        });
        $db->table('deia_question_blocks')->insert([
            ['context_id' => 1, 'is_active' => 0, 'seq' => 1],
            ['context_id' => 1, 'is_active' => 1, 'seq' => null],
        ]);
        foreach ([1 => 1, 2 => 1, 3 => 2] as $id => $contextId) {
            $db->table('deia_questions')->insert(['deia_question_id' => $id, 'context_id' => $contextId]);
        }
        foreach ([2 => 1, 1 => 1, 3 => 2] as $id => $questionId) {
            $db->table('deia_response_options')->insert([
                'deia_response_option_id' => $id, 'deia_question_id' => $questionId,
            ]);
        }
        $repair = new QuestionStructureRepair();
        $repair->repair($db);
        self::assertEquals([2, 2, 3], $db->table('deia_questions')->orderBy('deia_question_id')
            ->pluck('deia_question_block_id')->all());
        self::assertEquals([1, 2, 1], $db->table('deia_response_options')->orderBy('deia_response_option_id')
            ->pluck('seq')->all());

        $db->table('deia_questions')->where('deia_question_id', 1)->update(['seq' => 8]);
        $db->table('deia_questions')->where('deia_question_id', 2)->update(['seq' => null]);
        $repair->repair($db);
        $repair->repair($db);
        self::assertEquals([8, 9, 1], $db->table('deia_questions')->orderBy('deia_question_id')->pluck('seq')->all());
        self::assertSame(3, $db->table('deia_question_blocks')->count());
        self::assertSame(6, $db->table('deia_question_block_settings')->count());
    }
}
