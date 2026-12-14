<?php

namespace APP\plugins\generic\deiaSurvey\classes;

use APP\core\Application;
use APP\plugins\generic\deiaSurvey\classes\deiaQuestion\DeiaQuestion;
use APP\plugins\generic\deiaSurvey\classes\facades\Repo;
use Illuminate\Support\Facades\DB;
use PKP\context\Context;
use PKP\facades\Locale;
use PKP\user\User;

class DeiaDataService
{
    private const REGISTRATION_EMAIL_SETTING = 'deiaRegistrationEmail';

    public function emailNeedsAssociationConfirmation($user): bool
    {
        return !$user->getDateValidated() || !$this->hasRegistrationEmail($user->getId(), $user->getEmail());
    }

    public function recordRegistrationEmail($user): void
    {
        DB::transaction(function () use ($user) {
            $account = DB::table('users')->where('user_id', $user->getId())->lockForUpdate()->first();
            if ($account && !$account->date_validated && $account->email === $user->getEmail()) {
                DB::table('user_settings')->insertOrIgnore([
                    'user_id' => $user->getId(), 'locale' => '', 'setting_name' => self::REGISTRATION_EMAIL_SETTING,
                    'setting_value' => $account->email,
                ]);
            }
        });
    }

    private function hasRegistrationEmail(int $userId, string $email): bool
    {
        return DB::table('user_settings')->where('user_id', $userId)
            ->where('setting_name', self::REGISTRATION_EMAIL_SETTING)->where('setting_value', $email)->exists();
    }

    public function normalizeResponsesForContext(
        int $contextId,
        array $responses,
        array $responseOptionsInputs,
        ?string $textLocale = null
    ): array {
        $questions = $this->retrieveAllQuestions($contextId);
        return (new QuestionnaireResponseValidator())->normalize($questions, $responses, $responseOptionsInputs, $textLocale);
    }

    public function hasActiveQuestionBlocks(int $contextId): bool
    {
        return Repo::deiaQuestionBlock()
            ->getCollector()
            ->filterByContextIds([$contextId])
            ->filterByActive(true)
            ->getCount() > 0;
    }

    public function retrieveAllQuestions(int $contextId, bool $shouldRetrieveResponses = false)
    {
        $questionBlocks = $this->retrieveQuestionBlocks($contextId, $shouldRetrieveResponses);
        $questions = [];

        foreach ($questionBlocks as $questionBlock) {
            foreach ($questionBlock['questions'] as $question) {
                $questions[] = $question;
            }
        }

        return $questions;
    }

    public function retrieveQuestionBlocks(int $contextId, bool $shouldRetrieveResponses = false): array
    {
        $questionBlocks = [];
        $deiaQuestionBlocks = Repo::deiaQuestionBlock()
            ->getCollector()
            ->filterByContextIds([$contextId])
            ->filterByActive(true)
            ->getMany();

        foreach ($deiaQuestionBlocks as $deiaQuestionBlock) {
            $questionBlocks[] = $this->getQuestionBlockData($deiaQuestionBlock, $shouldRetrieveResponses);
        }

        return $questionBlocks;
    }

    public function retrieveQuestionBlock(int $contextId, int $questionBlockId): ?array
    {
        $deiaQuestionBlock = Repo::deiaQuestionBlock()->get($questionBlockId, $contextId);

        return $deiaQuestionBlock ? $this->getQuestionBlockData($deiaQuestionBlock, false) : null;
    }

    private function getQuestionBlockData($deiaQuestionBlock, bool $shouldRetrieveResponses): array
    {
        $questionBlockData = [
            'id' => $deiaQuestionBlock->getId(),
            'title' => $deiaQuestionBlock->getLocalizedTitle(),
            'description' => $deiaQuestionBlock->getLocalizedDescription(),
            'questions' => []
        ];

        $deiaQuestions = Repo::deiaQuestion()
            ->getCollector()
            ->filterByContextIds([$deiaQuestionBlock->getContextId()])
            ->filterByQuestionBlockIds([$deiaQuestionBlock->getId()])
            ->getMany();

        $conditionSources = [];
        foreach ($deiaQuestions as $deiaQuestion) {
            $condition = $deiaQuestion->getData('showWhen') ?? [];
            if ($condition) {
                $conditionSources[$condition[0]] = true;
            }
            $questionData = [
                'questionId' => $deiaQuestion->getId(),
                'type' => $deiaQuestion->getQuestionType(),
                'inputType' => $deiaQuestion->getQuestionInputType(),
                'showWhen' => $condition,
                'title' => $deiaQuestion->getLocalizedQuestionText(),
                'description' => $this->getCleanText($deiaQuestion->getLocalizedQuestionDescription()),
                'responseOptions' => $deiaQuestion->getResponseOptions()
            ];

            if ($deiaQuestion->getQuestionType() == DeiaQuestion::TYPE_DROP_DOWN_BOX) {
                $questionData['responseOptions'] = [];
                foreach ($deiaQuestion->getResponseOptions() as $responseOption) {
                    $questionData['responseOptions'][$responseOption->getId()] =
                        $responseOption->getLocalizedOptionText();
                }
            }

            if ($shouldRetrieveResponses) {
                $user = Application::get()->getRequest()->getUser();
                $questionData['response'] = $this->getUserResponse($deiaQuestion, $user->getId());
            }

            $questionBlockData['questions'][] = $questionData;
        }

        foreach ($questionBlockData['questions'] as &$questionData) {
            $questionData['isConditionSource'] = isset($conditionSources[$questionData['questionId']]);
        }
        unset($questionData);

        return $questionBlockData;
    }

    private function getCleanText(?string $text): string
    {
        if (!$text) {
            return '';
        }

        $text = preg_replace('/<br\s*\/?>|<\/p>|<\/div>|<\/li>/i', ' ', $text);
        $text = strip_tags($text);
        return trim(preg_replace('/\s+/', ' ', $text));
    }

    private function getUserResponse(DeiaQuestion $question, int $userId)
    {
        $deiaResponses = Repo::deiaResponse()
            ->getCollector()
            ->filterByQuestionIds([$question->getId()])
            ->filterByUserIds([$userId])
            ->getMany()
            ->toArray();

        $response = array_shift($deiaResponses);
        if (!$response) {
            if (!in_array($question->getQuestionType(), [
                DeiaQuestion::TYPE_CHECKBOXES,
                DeiaQuestion::TYPE_RADIO_BUTTONS,
            ])) {
                return ['value' => null];
            }
            return ['value' => [], 'optionsInputValue' => []];
        }

        return $this->profileResponse(
            $question->getQuestionType(),
            $response->getValue(),
            $response->getOptionsInputValue()
        );
    }

    public function profileResponse(int $type, $value, $inputs): array
    {
        // Never pass unreadable storage values to Smarty or use them as option IDs.
        $valid = $type === DeiaQuestion::TYPE_DROP_DOWN_BOX
            ? (is_int($value) || (is_string($value) && ctype_digit($value)))
            : is_array($value);
        if (!$valid || ($inputs !== null && $inputs !== '' && !is_array($inputs))) {
            return ['value' => [], 'optionsInputValue' => [], 'unreadable' => true];
        }

        return ['value' => $value, 'optionsInputValue' => $inputs ?: []];
    }

    public function hasUnreadableResponses(array $blocks): bool
    {
        foreach ($blocks as $block) {
            foreach ($block['questions'] as $question) {
                if (!empty($question['response']['unreadable'])) {
                    return true;
                }
            }
        }
        return false;
    }

    public function registerUserResponses(int $userId, array $responses, array $responseOptionsInputs)
    {
        foreach ($responses as $question => $responseInput) {
            $questionId = explode('-', $question)[1];
            $deiaResponses = Repo::deiaResponse()
                ->getCollector()
                ->filterByQuestionIds([$questionId])
                ->filterByUserIds([$userId])
                ->getMany()
                ->toArray();
            $deiaResponse = array_shift($deiaResponses);

            $optionsInputValue = $this->getResponseOptionsInputValue($questionId, $responseOptionsInputs, $responseInput);

            if ($deiaResponse) {
                Repo::deiaResponse()->edit($deiaResponse, [
                    'responseValue' => $responseInput,
                    'optionsInputValue' => $optionsInputValue
                ]);
            } else {
                $response = Repo::deiaResponse()->newDataObject();
                $response->setUserId($userId);
                $response->setDeiaQuestionId($questionId);
                $response->setData('responseValue', $responseInput);
                $response->setOptionsInputValue($optionsInputValue);
                Repo::deiaResponse()->add($response);
            }
        }
    }

    private function getResponseOptionsInputValue($questionId, $responseOptionsInputs, $responseInput)
    {
        $deiaQuestion = Repo::deiaQuestion()->get($questionId);

        if ($deiaQuestion->getQuestionType() == DeiaQuestion::TYPE_CHECKBOXES
            || $deiaQuestion->getQuestionType() == DeiaQuestion::TYPE_RADIO_BUTTONS
        ) {
            $responseOptionsInputValue = [];
            foreach ($responseInput as $responseOptionId) {
                $responseOptionInputName = "responseOptionInput-{$responseOptionId}";
                if (isset($responseOptionsInputs[$responseOptionInputName])) {
                    $responseOptionsInputValue[$responseOptionId] = $responseOptionsInputs[$responseOptionInputName];
                }
            }

            return $responseOptionsInputValue;
        }

        return null;
    }

    public function registerExternalAuthorResponses(string $externalId, string $externalType, array $responses, array $responseOptionsInputs)
    {
        $locale = Locale::getLocale();

        foreach ($responses as $question => $responseInput) {
            $questionParts = explode('-', $question);
            $questionId = $questionParts[1];
            $questionType = $questionParts[2];

            $optionsInputValue = $this->getResponseOptionsInputValue($questionId, $responseOptionsInputs, $responseInput);

            $response = Repo::deiaResponse()->newDataObject();
            $response->setDeiaQuestionId($questionId);
            $response->setExternalId($externalId);
            $response->setExternalType($externalType);
            $response->setOptionsInputValue($optionsInputValue);

            if ($questionType == 'text' or $questionType == 'textarea') {
                $response->setData('responseValue', $responseInput, $locale);
            } else {
                $response->setData('responseValue', $responseInput);
            }

            Repo::deiaResponse()->add($response);
        }
    }

    public function getExternalAuthorResponses(int $contextId, string $externalId, string $externalType): array
    {
        $externalAuthorResponses = [];
        $authorResponses = Repo::deiaResponse()->getCollector()
            ->filterByContextIds([$contextId])
            ->filterByExternalIds([$externalId])
            ->filterByExternalTypes([$externalType])
            ->getMany();

        foreach ($authorResponses as $response) {
            $question = Repo::deiaQuestion()->get($response->getDeiaQuestionId());
            $responseValueForDisplay = $this->getResponseValueForDisplay($question, $response);
            $externalAuthorResponses[$question->getId()] = $responseValueForDisplay;
        }

        return $externalAuthorResponses;
    }

    private function getResponseValueForDisplay($question, $response): string
    {
        if (in_array(
            $question->getQuestionType(),
            [DeiaQuestion::TYPE_SMALL_TEXT_FIELD, DeiaQuestion::TYPE_TEXT_FIELD, DeiaQuestion::TYPE_TEXTAREA]
        )) {
            return $response->getLocalizedData('responseValue');
        }

        if (
            $question->getQuestionType() == DeiaQuestion::TYPE_CHECKBOXES
            || $question->getQuestionType() == DeiaQuestion::TYPE_RADIO_BUTTONS
        ) {
            $responseOptions = $question->getResponseOptions();
            $selectedResponseOptionsTexts = [];

            foreach ($response->getValue() as $selectedResponseOptionId) {
                $selectedResponseOption = $responseOptions[$selectedResponseOptionId];
                $selectedResponseOptionsText = $selectedResponseOption->getLocalizedOptionText();

                if ($selectedResponseOption->hasInputField()) {
                    $optionsInputValue = $response->getOptionsInputValue();
                    $selectedResponseOptionsText .= ' "' . $optionsInputValue[$selectedResponseOptionId] . '"';
                }

                $selectedResponseOptionsTexts[] = $selectedResponseOptionsText;
            }

            return implode(', ', $selectedResponseOptionsTexts);
        }

        if ($question->getQuestionType() == DeiaQuestion::TYPE_DROP_DOWN_BOX) {
            $responseOptions = $question->getResponseOptions();
            $selectedResponseOption = $responseOptions[$response->getValue()];

            return $selectedResponseOption->getLocalizedOptionText();
        }

        return '';
    }

    public function deleteUserResponses(int $userId, int $contextId, ?array $questionIds = null)
    {
        if ($questionIds === []) {
            return;
        }

        $userResponses = Repo::deiaResponse()->getCollector()
            ->filterByContextIds([$contextId])
            ->filterByUserIds([$userId])
            ->filterByQuestionIds($questionIds)
            ->getMany();

        foreach ($userResponses as $response) {
            Repo::deiaResponse()->delete($response);
        }
    }

    public function deleteAuthorResponses(int $contextId, string $externalId, string $externalType)
    {
        $authorResponses = Repo::deiaResponse()->getCollector()
            ->filterByContextIds([$contextId])
            ->filterByExternalIds([$externalId])
            ->filterByExternalTypes([$externalType])
            ->getMany();

        foreach ($authorResponses as $response) {
            Repo::deiaResponse()->delete($response);
        }
    }

    public function authorAlreadyAnsweredQuestionnaire($author, int $contextId): bool
    {
        $externalId = $author->getData('email');
        $externalType = 'email';

        if ($author->getData('deiaOrcid') !== null) {
            $externalId = $author->getData('deiaOrcid');
            $externalType = 'orcid';
        }

        $countAuthorResponses = Repo::deiaResponse()
            ->getCollector()
            ->filterByContextIds([$contextId])
            ->filterByExternalIds([$externalId])
            ->filterByExternalTypes([$externalType])
            ->getCount();

        return ($countAuthorResponses > 0);
    }

    public function migrateResponsesByUserIdentifier($context, $user, $idName, bool $orcidAuthenticated = false)
    {
        if ($idName === 'email') {
            return $this->migrateResponsesByEmail($context, $user);
        }

        // Only the native ORCID Profile OAuth callback may attest the current identity.
        if ($idName !== 'orcid' || !$context || !$orcidAuthenticated
            || !$user->getOrcid() || !$user->getData('orcidAccessToken')) {
            return false;
        }

        $contextQuestions = Repo::deiaQuestion()->getCollector()
            ->filterByContextIds([$context->getId()])
            ->getMany()
            ->toArray();

        if (empty($contextQuestions)) {
            return;
        }

        $questionsIds = array_map(function ($question) {
            return $question->getId();
        }, $contextQuestions);

        $userResponses = Repo::deiaResponse()->getCollector()
            ->filterByExternalIds([$user->getData($idName)])
            ->filterByExternalTypes([$idName])
            ->filterByQuestionIds($questionsIds)
            ->getMany()
            ->toArray();

        if (!empty($userResponses)) {
            foreach ($userResponses as $response) {
                Repo::deiaResponse()->edit($response, [
                    'userId' => $user->getId(),
                    'externalId' => null,
                    'externalType' => null
                ]);
            }

            $deiaDataDao = new DeiaDataDAO();
            $deiaDataDao->updateDeiaConsent($context->getId(), $user->getId(), true);
        }
    }

    /** Call only after EmailAssociationService has verified the email token. */
    public function migrateResponsesByConfirmedEmail(Context $context, User $user, string $email): bool
    {
        return $this->migrateResponsesByEmail($context, $user, $email);
    }

    private function migrateResponsesByEmail(Context $context, User $user, ?string $confirmedEmail = null): bool
    {
        return DB::transaction(function () use ($context, $user, $confirmedEmail): bool {
            // Re-read the account under the same lock used when saving the profile questionnaire.
            $account = DB::table('users')->where('user_id', $user->getId())->lockForUpdate()->first();
            if (!$account || $account->disabled
                || ($confirmedEmail === null && (!$account->date_validated || !$this->hasRegistrationEmail($user->getId(), $account->email)))
                || ($confirmedEmail !== null && $confirmedEmail !== $account->email)) {
                return false;
            }

            $questionIds = DB::table('deia_questions')->select('deia_question_id')
                ->where('context_id', $context->getId());
            $responses = DB::table('deia_responses')->whereIn('deia_question_id', $questionIds);
            $dataDao = new DeiaDataDAO();
            if ((clone $responses)->where('user_id', $user->getId())->exists()
                || $dataDao->getDeiaConsentOption($context->getId(), $user->getId()) !== null) {
                return false;
            }

            $responseIds = $responses->whereNull('user_id')
                ->where('external_id', $account->email)
                ->where('external_type', 'email')
                ->lockForUpdate()
                ->pluck('deia_response_id');
            if ($responseIds->isEmpty()) {
                return false;
            }

            // Preserve the encrypted answers; only their ownership changes.
            DB::table('deia_responses')->whereIn('deia_response_id', $responseIds)->update([
                'user_id' => $user->getId(),
                'external_id' => null,
                'external_type' => null,
            ]);
            $dataDao->updateDeiaConsent($context->getId(), $user->getId(), true);

            return true;
        });
    }
}
