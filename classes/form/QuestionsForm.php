<?php

namespace APP\plugins\generic\deiaSurvey\classes\form;

use APP\core\Application;
use APP\plugins\generic\deiaSurvey\classes\DeiaDataDAO;
use APP\plugins\generic\deiaSurvey\classes\DeiaDataService;
use APP\plugins\generic\deiaSurvey\classes\deiaQuestion\DeiaQuestion;
use APP\template\TemplateManager;
use Illuminate\Support\Facades\DB;
use PKP\db\DAORegistry;
use PKP\form\Form;
use PKP\plugins\PluginRegistry;

class QuestionsForm extends Form
{
    private $request;

    public function __construct($request = null, $args = null)
    {
        $plugin = PluginRegistry::getPlugin('generic', 'deiasurveyplugin');
        parent::__construct($plugin->getTemplateResource('questionsInProfile.tpl'));

        if ($request) {
            $this->request = $request;
        }

        if ($args) {
            $this->setData('deiaDataConsent', $args['deiaDataConsent'] ?? null);
            $this->loadQuestionResponsesByForm($args);
        }

        $this->addCheck(new \PKP\form\validation\FormValidatorPost($this));
        $this->addCheck(new \PKP\form\validation\FormValidatorCSRF($this));
    }

    private function loadQuestionResponsesByForm($args)
    {
        $responses = [];
        $responseOptionsInputs = [];

        foreach ($args as $key => $value) {
            if (strpos($key, 'question-') === 0) {
                $responses[$key] = $value;
            } elseif (strpos($key, 'responseOptionInput-') === 0) {
                $responseOptionsInputs[$key] = $value;
            }
        }

        $this->setData('responses', $responses);
        $this->setData('responseOptionsInputs', $responseOptionsInputs);
    }

    public function fetch($request, $template = null, $display = false)
    {
        $templateMgr = TemplateManager::getManager($request);

        return parent::fetch($request, $template, $display);
    }

    public function initData()
    {
        $applicationName = Application::get()->getName();
        $this->setData('applicationName', $applicationName);

        $context = $this->request->getContext();
        $user = $this->request->getUser();
        $this->setData('canValidateEmail', !$user->getDisabled() && (new DeiaDataService())->emailNeedsAssociationConfirmation($user)
            && DB::table('deia_responses as responses')
                ->join('deia_questions as questions', 'questions.deia_question_id', '=', 'responses.deia_question_id')
                ->where('questions.context_id', $context->getId())
                ->whereNull('responses.user_id')
                ->where('responses.external_type', 'email')
                ->where('responses.external_id', $user->getEmail())
                ->exists());
        $this->initConsentData($context, $applicationName);

        $deiaDataService = new DeiaDataService();
        $questionBlocks = $deiaDataService->retrieveQuestionBlocks($context->getId(), true);
        $this->setData('questionBlocks', $questionBlocks);
        $this->setData('unreadableResponses', $deiaDataService->hasUnreadableResponses($questionBlocks));
        $this->setData('questionTypeConsts', DeiaQuestion::getQuestionTypeConstants());

        parent::initData();
    }

    private function initConsentData($context, $applicationName)
    {
        $user = $this->request->getUser();
        $deiaDataDao = new DeiaDataDAO();

        $userConsent = $deiaDataDao->getDeiaConsentOption($context->getId(), $user->getId());
        $this->setData('deiaDataConsent', $userConsent);

        $userConsentSetting = $deiaDataDao->getConsentSetting($user->getId());
        if (!is_null($userConsentSetting)) {
            $contextDao = DAORegistry::getDAO(($applicationName == 'ojs2') ? 'JournalDAO' : 'ServerDAO');
            $userConsentSetting = array_map(function ($contextConsent) use ($contextDao) {
                $consentSettingContext = $contextDao->getById($contextConsent['contextId']);
                $contextConsent['contextName'] = $consentSettingContext ? $consentSettingContext->getLocalizedName() : '';
                return $contextConsent;
            }, $userConsentSetting['value']);
        }
        $this->setData('userConsentSetting', $userConsentSetting);
    }

    public function validate($callHooks = true)
    {
        if (!parent::validate($callHooks)) {
            return false;
        }

        $dataConsentOption = $this->getData('deiaDataConsent');
        if (!in_array($dataConsentOption, ['0', '1', 0, 1, true, false], true)) {
            return false;
        }

        $deiaDataDao = new DeiaDataDAO();
        $context = $this->request->getContext();
        $user = $this->request->getUser();
        $userConsentSetting = $deiaDataDao->getConsentSetting($user->getId());
        $previousConsentOption = $deiaDataDao->getDeiaConsentOption($context->getId(), $user->getId());

        if (!is_null($userConsentSetting) && is_null($previousConsentOption)) {
            return false;
        }

        if ($dataConsentOption) {
            $service = new DeiaDataService();
            if ($service->hasUnreadableResponses($service->retrieveQuestionBlocks($context->getId(), true))) {
                return false;
            }

            $locale = $this->defaultLocale;

            try {
                [$responses, $responseOptionsInputs, $hiddenQuestions] = $service->validateResponsesForContext(
                    $context->getId(),
                    $this->getData('responses'),
                    $this->getData('responseOptionsInputs'),
                    true
                );
                $this->setData('responses', $responses);
                $this->setData('responseOptionsInputs', $responseOptionsInputs);
                $this->setData('hiddenQuestions', $hiddenQuestions);
            } catch (\InvalidArgumentException $exception) {
                return false;
            }

            foreach ($this->getData('responses') as $questionId => $response) {
                $inputType = explode('-', $questionId)[2];

                if (($inputType == 'text' || $inputType == 'textarea') && empty($response[$locale])) {
                    return false;
                }
            }
        }

        return true;
    }

    public function execute(...$functionArgs)
    {
        $deiaDataDao = new DeiaDataDAO();
        $deiaDataService = new DeiaDataService();
        $context = $this->request->getContext();
        $user = $this->request->getUser();
        $newConsent = $this->getData('deiaDataConsent');

        DB::transaction(function () use (
            $context,
            $user,
            $newConsent,
            $deiaDataDao,
            $deiaDataService
        ) {
            // Use the same account lock as the native email association to avoid concurrent sets of answers.
            DB::table('users')->where('user_id', $user->getId())->lockForUpdate()->first();
            $previousConsent = $deiaDataDao->getDeiaConsentOption($context->getId(), $user->getId());
            $deiaDataDao->updateDeiaConsent($context->getId(), $user->getId(), $newConsent);

            if ($newConsent == '1') {
                $deiaDataService->deleteUserResponses(
                    $user->getId(),
                    $context->getId(),
                    $this->getData('hiddenQuestions') ?? []
                );
                $deiaDataService->registerUserResponses(
                    $user->getId(),
                    $this->getData('responses'),
                    $this->getData('responseOptionsInputs')
                );
            } elseif ($newConsent == '0' && $previousConsent) {
                $deiaDataService->deleteUserResponses($user->getId(), $context->getId());
            }
        });

        parent::execute(...$functionArgs);
    }
}

if (!PKP_STRICT_MODE) {
    class_alias('\APP\plugins\generic\deiaSurvey\classes\form\QuestionsForm', '\QuestionsForm');
}
