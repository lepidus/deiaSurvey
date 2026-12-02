<?php

namespace APP\plugins\generic\deiaSurvey\report\classes;

use APP\plugins\generic\deiaSurvey\classes\CsvRowWriter;
use APP\plugins\generic\deiaSurvey\classes\deiaQuestion\DeiaQuestion;
use APP\plugins\generic\deiaSurvey\classes\deiaQuestionBlock\DeiaQuestionBlock;
use APP\plugins\generic\deiaSurvey\classes\deiaResponse\DeiaResponse;
use APP\plugins\generic\deiaSurvey\classes\deiaResponseOption\DeiaResponseOption;

class DetailedContextReport
{
    private array $questionBlocks;
    private array $questions;
    private array $responses;
    private array $responseOptions;
    private $UTF8_BOM;

    private bool $includeFreeText;

    public function __construct(bool $includeFreeText = false)
    {
        $this->includeFreeText = $includeFreeText;
        $this->questionBlocks = $this->questions = [];
        $this->responses = $this->responseOptions = [];
        $this->UTF8_BOM = chr(0xEF) . chr(0xBB) . chr(0xBF);
    }

    public function addQuestionBlock(DeiaQuestionBlock $block)
    {
        $this->questionBlocks[$block->getId()] = ['block' => $block, 'questionIds' => []];
    }

    public function addQuestion(DeiaQuestion $question)
    {
        $questionBlockId = $question->getQuestionBlockId();
        $questionId = $question->getId();

        $this->questions[$questionId] = $question;

        $blockQuestionIds = $this->questionBlocks[$questionBlockId]['questionIds'];
        $blockQuestionIds[] = $questionId;
        $this->questionBlocks[$questionBlockId]['questionIds'] = $blockQuestionIds;
    }

    public function addResponse(DeiaResponse $response)
    {
        $responseId = $response->getUserId() !== null
            ? 'user:' . $response->getUserId()
            : 'external:' . $response->getExternalId();
        $questionId = $response->getDeiaQuestionId();

        $userResponses = $this->responses[$responseId] ?? [];
        $userResponses[$questionId] = $response;
        $this->responses[$responseId] = $userResponses;
    }

    public function addResponseOption(DeiaResponseOption $responseOption)
    {
        $this->responseOptions[$responseOption->getDeiaQuestionId()][$responseOption->getId()] = $responseOption;
    }

    public function sequenceOrderFunction($left, $right)
    {
        return $left->getSequence() <=> $right->getSequence();
    }

    public function getHeaders(): array
    {
        $questionBlockHeaders = [];
        $questionHeaders = [];

        foreach ($this->questionBlocks as $questionBlockData) {
            $questionBlock = $questionBlockData['block'];
            $questionBlockHeaders[] = $questionBlock->getLocalizedTitle();

            $blockQuestionIds = $questionBlockData['questionIds'];
            foreach ($blockQuestionIds as $questionId) {
                $question = $this->questions[$questionId];
                $questionHeaders[] = $question->getLocalizedQuestionText();
            }
        }

        return [
            $questionBlockHeaders,
            $questionHeaders
        ];
    }

    public function getQuestionsPrintingGuide(): array
    {
        $printingGuide = [];

        foreach ($this->questionBlocks as $questionBlockData) {
            $blockQuestionIds = $questionBlockData['questionIds'];
            $printingGuide = array_merge($printingGuide, $blockQuestionIds);
        }

        return $printingGuide;
    }

    public function writeReport(string $filePath)
    {
        $csvFile = fopen($filePath, 'wt');
        fprintf($csvFile, $this->UTF8_BOM);

        $headers = $this->getHeaders();
        CsvRowWriter::write($csvFile, $headers[0]);
        CsvRowWriter::write($csvFile, $headers[1]);

        $printingGuide = $this->getQuestionsPrintingGuide();
        $textualQuestionTypes = [DeiaQuestion::TYPE_SMALL_TEXT_FIELD, DeiaQuestion::TYPE_TEXT_FIELD, DeiaQuestion::TYPE_TEXTAREA];

        $responseSets = array_values($this->responses);
        shuffle($responseSets);
        foreach ($responseSets as $responseSet) {
            $responsesLine = [];
            foreach ($printingGuide as $questionId) {
                $question = $this->questions[$questionId];
                $response = $responseSet[$questionId] ?? null;
                $responseValue = '';

                if (is_null($response)) {
                    $responsesLine[] = $responseValue;
                    continue;
                }

                if (in_array($question->getQuestionType(), $textualQuestionTypes)) {
                    $responseValue = $this->includeFreeText ? $response->getLocalizedData('responseValue') : '';
                } elseif ($question->getQuestionType() == DeiaQuestion::TYPE_DROP_DOWN_BOX) {
                    $optionId = $response->getValue();
                    $responseOption = $this->responseOptions[$questionId][$optionId] ?? null;
                    $responseValue = $responseOption ? $responseOption->getLocalizedOptionText(true) : '';
                } else {
                    $responseOptionsTexts = [];
                    foreach ($response->getValue() as $selectedResponseOptionId) {
                        $responseOption = $this->responseOptions[$questionId][$selectedResponseOptionId] ?? null;
                        if ($responseOption) {
                            $responseOptionsTexts[] = $responseOption->getLocalizedOptionText(true);
                        }
                    }
                    $responseValue = implode(', ', $responseOptionsTexts);
                }

                $responsesLine[] = $responseValue;
            }

            CsvRowWriter::write($csvFile, $responsesLine);
        }

        fclose($csvFile);
    }
}
