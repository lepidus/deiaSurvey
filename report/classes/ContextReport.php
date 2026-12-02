<?php

namespace APP\plugins\generic\deiaSurvey\report\classes;

use APP\plugins\generic\deiaSurvey\classes\CsvRowWriter;
use APP\plugins\generic\deiaSurvey\classes\deiaQuestionBlock\DeiaQuestionBlock;
use APP\plugins\generic\deiaSurvey\classes\deiaQuestion\DeiaQuestion;
use APP\plugins\generic\deiaSurvey\classes\deiaResponse\DeiaResponse;
use APP\plugins\generic\deiaSurvey\classes\deiaResponseOption\DeiaResponseOption;

class ContextReport
{
    private array $blocks = [];
    private array $questions = [];
    private array $statistics = [];
    private array $options = [];

    public function addQuestionBlock(DeiaQuestionBlock $block): void
    {
        $this->blocks[$block->getId()] = $block;
    }

    public function addQuestion(DeiaQuestion $question): void
    {
        $id = $question->getId();
        $this->questions[$id] = $question;
        $this->statistics[$id] = new QuestionStatistics();
    }

    public function addResponse(DeiaResponse $response): void
    {
        $id = $response->getDeiaQuestionId();
        $this->statistics[$id]->countResponse($this->questions[$id]->getQuestionType(), $response->getValue());
    }

    public function addResponseOption(DeiaResponseOption $option): void
    {
        $this->options[$option->getDeiaQuestionId()][] = $option;
    }

    public function writeReport(string $filePath): void
    {
        $file = fopen($filePath, 'wb');
        if ($file === false) {
            throw new \RuntimeException('Could not open the context report for writing.');
        }
        try {
            fwrite($file, "\xEF\xBB\xBF");
            CsvRowWriter::write($file, [
                __('plugins.generic.deiaSurvey.questionBlocks.edit'),
                __('plugins.generic.deiaSurvey.questionBlocks.questions.text'),
                __('plugins.generic.deiaSurvey.questionBlocks.questions.options'),
                __('plugins.generic.deiaSurvey.report.responsesCount'),
            ]);
            foreach ($this->questions as $id => $question) {
                $block = $this->blocks[$question->getQuestionBlockId()]->getLocalizedTitle();
                $text = $question->getLocalizedQuestionText();
                $stats = $this->statistics[$id];
                $options = $this->options[$id] ?? [];
                if (empty($options) || !QuestionStatistics::hasResponseOptions($question->getQuestionType())) {
                    CsvRowWriter::write($file, [$block, $text, '', $stats->getFilledResponseCount()]);
                    continue;
                }
                foreach ($options as $option) {
                    CsvRowWriter::write($file, [
                        $block, $text, $option->getLocalizedOptionText(), $stats->getOptionCount($option->getId()),
                    ]);
                }
            }
        } finally {
            fclose($file);
        }
    }
}
