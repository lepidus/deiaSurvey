<?php

namespace APP\plugins\generic\deiaSurvey\report\classes;

use APP\plugins\generic\deiaSurvey\classes\deiaQuestion\DeiaQuestion;

class QuestionStatistics
{
    private array $responseOptionsCounts;
    private int $filledResponseCount;

    public function __construct()
    {
        $this->responseOptionsCounts = [];
        $this->filledResponseCount = 0;
    }

    public function incrementOptionCount(int $responseOptionId): void
    {
        if (!isset($this->responseOptionsCounts[$responseOptionId])) {
            $this->responseOptionsCounts[$responseOptionId] = 0;
        }

        $this->responseOptionsCounts[$responseOptionId]++;
    }

    public function getOptionCount(int $responseOptionId): int
    {
        return $this->responseOptionsCounts[$responseOptionId] ?? 0;
    }

    public function getAllCounts(): array
    {
        return $this->responseOptionsCounts;
    }

    public function incrementFilledResponseCount(): void
    {
        $this->filledResponseCount++;
    }

    public function getFilledResponseCount(): int
    {
        return $this->filledResponseCount;
    }

    public function countResponse(?int $questionType, $responseValue): void
    {
        if (self::hasResponseOptions($questionType)) {
            if (!is_array($responseValue)) {
                $responseValue = $responseValue === null ? [] : [$responseValue];
            }

            $selected = [];
            foreach ($responseValue as $id) {
                if ((is_int($id) || (is_string($id) && ctype_digit($id))) && (int) $id > 0) {
                    $selected[(int) $id] = true;
                }
            }
            foreach (array_keys($selected) as $id) {
                $this->incrementOptionCount($id);
            }
            return;
        }

        if ($this->isFilledResponseValue($responseValue)) {
            $this->incrementFilledResponseCount();
        }
    }

    public static function hasResponseOptions(?int $questionType): bool
    {
        return in_array($questionType, [
            DeiaQuestion::TYPE_CHECKBOXES,
            DeiaQuestion::TYPE_RADIO_BUTTONS,
            DeiaQuestion::TYPE_DROP_DOWN_BOX,
        ]);
    }

    private function isFilledResponseValue($responseValue): bool
    {
        if (is_array($responseValue)) {
            return count(array_filter($responseValue, function ($value) {
                return trim((string) $value) !== '';
            })) > 0;
        }

        return trim((string) $responseValue) !== '';
    }
}
