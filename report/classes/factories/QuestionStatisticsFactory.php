<?php

namespace APP\plugins\generic\deiaSurvey\report\classes\factories;

use APP\plugins\generic\deiaSurvey\report\classes\QuestionStatistics;
use APP\plugins\generic\deiaSurvey\classes\facades\Repo;

class QuestionStatisticsFactory
{
    private $deiaQuestionId;
    private $questionType;

    public function __construct(int $deiaQuestionId, ?int $questionType = null)
    {
        $this->deiaQuestionId = $deiaQuestionId;
        $this->questionType = $questionType;
    }

    public function createQuestionStatistics(): QuestionStatistics
    {
        $questionStats = new QuestionStatistics();
        $responses = Repo::deiaResponse()
            ->getCollector()
            ->filterByQuestionIds([$this->deiaQuestionId])
            ->getMany();

        foreach ($responses as $response) {
            $questionStats->countResponse($this->questionType, $response->getValue());
        }

        return $questionStats;
    }
}
