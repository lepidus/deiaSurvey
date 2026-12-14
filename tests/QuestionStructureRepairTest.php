<?php

namespace APP\plugins\generic\deiaSurvey\tests;

require_once(__DIR__ . '/../autoload.php');

use APP\plugins\generic\deiaSurvey\classes\migrations\QuestionStructureRepair;
use Illuminate\Database\SQLiteConnection;
use PDO;
use PHPUnit\Framework\TestCase;

class QuestionStructureRepairTest extends TestCase
{
    public function testRepairsMissingColumnsAndPartialSequencesWithoutReordering(): void
    {
        $db = new SQLiteConnection(new PDO('sqlite::memory:'));
        $db->statement('CREATE TABLE deia_question_blocks (deia_question_block_id INTEGER PRIMARY KEY,
            context_id INTEGER, is_active INTEGER, seq REAL)');
        $db->statement('CREATE TABLE deia_question_block_settings (deia_question_block_id INTEGER,
            locale TEXT, setting_name TEXT, setting_value TEXT)');
        $db->statement('CREATE TABLE deia_questions (deia_question_id INTEGER PRIMARY KEY, context_id INTEGER)');
        $db->statement('CREATE TABLE deia_response_options (deia_response_option_id INTEGER, deia_question_id INTEGER)');
        $db->statement('INSERT INTO deia_question_blocks VALUES (1, 1, 0, 1), (2, 1, 1, NULL)');
        $db->statement('INSERT INTO deia_questions VALUES (1, 1), (2, 1), (3, 2)');
        $db->statement('INSERT INTO deia_response_options VALUES (2, 1), (1, 1), (3, 2)');
        $repair = new QuestionStructureRepair();
        $repair->repair($db);
        self::assertEquals([2, 2, 3], $db->table('deia_questions')->orderBy('deia_question_id')
            ->pluck('deia_question_block_id')->all());
        self::assertEquals([1, 2, 1], $db->table('deia_response_options')->orderBy('deia_response_option_id')
            ->pluck('seq')->all());

        $db->statement('UPDATE deia_questions SET seq = 8 WHERE deia_question_id = 1');
        $db->statement('UPDATE deia_questions SET seq = NULL WHERE deia_question_id = 2');
        $repair->repair($db);
        $repair->repair($db);
        self::assertEquals([8, 9, 1], $db->table('deia_questions')->orderBy('deia_question_id')->pluck('seq')->all());
        self::assertSame(3, $db->table('deia_question_blocks')->count());
        self::assertSame(6, $db->table('deia_question_block_settings')->count());
    }
}
