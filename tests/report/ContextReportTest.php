<?php

namespace APP\plugins\generic\deiaSurvey\tests\report;

use APP\core\Application;
use APP\core\PageRouter;
use APP\plugins\generic\deiaSurvey\classes\deiaQuestion\DeiaQuestion;
use APP\plugins\generic\deiaSurvey\classes\deiaQuestionBlock\DeiaQuestionBlock;
use APP\plugins\generic\deiaSurvey\classes\deiaResponse\DeiaResponse;
use APP\plugins\generic\deiaSurvey\classes\deiaResponseOption\DeiaResponseOption;
use APP\plugins\generic\deiaSurvey\DeiaSurveyPlugin;
use APP\plugins\generic\deiaSurvey\report\classes\ContextReport;
use PKP\core\Dispatcher;
use PKP\core\Registry;
use PKP\tests\PKPTestCase;

class ContextReportTest extends PKPTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Registry::delete('request');
        $application = Application::get();
        $router = new PageRouter();
        $router->setApplication($application);
        $dispatcher = new Dispatcher();
        $dispatcher->setApplication($application);
        $router->setDispatcher($dispatcher);
        $application->getRequest()->setRouter($router);
    }

    protected function tearDown(): void
    {
        Registry::delete('request');
        parent::tearDown();
    }

    public function testWritesCountsForOptionsAndFilledText(): void
    {
        $plugin = new DeiaSurveyPlugin();
        $plugin->pluginPath = 'plugins/generic/deiaSurvey';
        $plugin->addLocaleData();
        $locale = 'en';
        $report = new ContextReport();
        $block = new DeiaQuestionBlock();
        $block->setAllData(['id' => 1, 'title' => [$locale => 'Survey']]);
        $report->addQuestionBlock($block);

        $questions = [
            1 => [DeiaQuestion::TYPE_CHECKBOXES, 'Languages'],
            2 => [DeiaQuestion::TYPE_TEXTAREA, '+Comment'],
            3 => [DeiaQuestion::TYPE_DROP_DOWN_BOX, 'Preferred'],
            4 => [DeiaQuestion::TYPE_RADIO_BUTTONS, 'No choices'],
        ];
        foreach ($questions as $id => [$type, $title]) {
            $question = new DeiaQuestion();
            $question->setAllData([
                'id' => $id, 'questionBlockId' => 1, 'questionType' => $type,
                'questionText' => [$locale => $title], 'isTranslated' => true,
            ]);
            $report->addQuestion($question);
        }

        foreach ([[1, 11, 'A (north)'], [1, 12, 'A (south)'], [1, 13, 'Unused'], [3, 31, 'First, "quoted"']] as [$qid, $id, $label]) {
            $option = new DeiaResponseOption();
            $option->setAllData([
                'id' => $id, 'deiaQuestionId' => $qid, 'isTranslated' => true,
                'optionText' => [$locale => $label],
            ]);
            $report->addResponseOption($option);
        }
        $rows = [
            [1, 17, null, [11, 12, '12']], [1, null, 'contributor@example.invalid', [12]],
            [2, 17, null, [$locale => 'Individual comment']], [2, 18, null, [$locale => '   ']],
            [3, 17, null, '31'],
        ];
        foreach ($rows as [$qid, $userId, $externalId, $value]) {
            $response = new DeiaResponse();
            $response->setAllData([
                'deiaQuestionId' => $qid, 'userId' => $userId, 'externalId' => $externalId,
                'responseValue' => $value,
            ]);
            $report->addResponse($response);
        }

        $file = tempnam(sys_get_temp_dir(), 'deia-report-');
        try {
            $report->writeReport($file);
            $csv = file_get_contents($file);
            $this->assertSame("\xEF\xBB\xBF", substr($csv, 0, 3));
            $lines = explode("\n", rtrim(substr($csv, 3), "\n"));
            $header = array_shift($lines);
            $this->assertSame(['Question Block', 'Question text', 'Response options', 'Responses'], str_getcsv($header, ',', '"', '\\'));
            $this->assertSame([
                '"Survey","Languages","A (north)","1"',
                '"Survey","Languages","A (south)","2"',
                '"Survey","Languages","Unused","0"',
                '"Survey","\'+Comment","","1"',
                '"Survey","Preferred","First, ""quoted""","1"',
                '"Survey","No choices","","0"',
            ], $lines);
        } finally {
            unlink($file);
        }
    }
}
