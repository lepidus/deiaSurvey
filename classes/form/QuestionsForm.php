<?php

namespace APP\plugins\generic\deiaSurvey\classes\form;

use APP\plugins\generic\deiaSurvey\classes\DeiaDataDAO;
use APP\plugins\generic\deiaSurvey\classes\DeiaDataService;
use APP\plugins\generic\deiaSurvey\classes\deiaQuestion\DeiaQuestion;
use APP\plugins\generic\deiaSurvey\classes\facades\Repo;
use APP\template\TemplateManager;
use Illuminate\Database\Capsule\Manager as Capsule;
use PKP\form\validation\FormValidatorCSRF;
use PKP\form\validation\FormValidatorPost;
use PKP\plugins\PluginRegistry;

import('lib.pkp.classes.form.Form');

class QuestionsForm extends \Form
{
    private $request;

    public function __construct($request = null, $args = null)
    {
        $plugin = \PluginRegistry::getPlugin('generic', 'deiasurveyplugin');
        parent::__construct($plugin->getTemplateResource('questionsInProfile.tpl'));

        if ($request) {
            $this->request = $request;
        }

        if ($args) {
            $this->setData('deiaDataConsent', $args['deiaDataConsent'] ?? null);
            $this->loadQuestionResponsesByForm($args);
        }

        $this->addCheck(new \FormValidatorPost($this));
        $this->addCheck(new \FormValidatorCSRF($this));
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
        $templateMgr = \TemplateManager::getManager($request);

        return parent::fetch($request, $template, $display);
    }

    public function initData()
    {
        $this->setData('applicationName', \Application::get()->getName());

        $context = $this->request->getContext();
        $user = $this->request->getUser();
        $this->setData('canAssociateOrcid', !$user->getDisabled() && (bool) $user->getOrcid());
        $this->setData('canValidateEmail', !$user->getDisabled() && (new DeiaDataService())->emailNeedsAssociationConfirmation($user)
            && Capsule::table('deia_responses as responses')
                ->join('deia_questions as questions', 'questions.deia_question_id', '=', 'responses.deia_question_id')
                ->where('questions.context_id', $context->getId())
                ->whereNull('responses.user_id')
                ->where('responses.external_type', 'email')
                ->where('responses.external_id', $user->getEmail())
                ->exists());
        $this->initConsentData($context);

        $deiaDataService  = new DeiaDataService();
        $questionBlocks = $deiaDataService->retrieveQuestionBlocks($context->getId(), true);
        $this->setData('questionBlocks', $questionBlocks);
        $this->setData('unreadableResponses', $deiaDataService->hasUnreadableResponses($questionBlocks));
        $this->setData('questionTypeConsts', DeiaQuestion::getQuestionTypeConstants());

        parent::initData();
    }

    private function initConsentData($context)
    {
        $user = $this->request->getUser();
        $deiaDataDao = new DeiaDataDAO();

        $userConsent = $deiaDataDao->getDeiaConsentOption($context->getId(), $user->getId());
        $this->setData('deiaDataConsent', $userConsent);

        $userConsentSetting = $deiaDataDao->getConsentSetting($user->getId());
        if (!is_null($userConsentSetting)) {
            $contextDao = \DAORegistry::getDAO('JournalDAO');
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

            try {
                [$responses, $responseOptionsInputs] = $service->normalizeResponses(
                    $context->getId(),
                    $this->getData('responses') ?? [],
                    $this->getData('responseOptionsInputs') ?? [],
                    true,
                    $this->defaultLocale
                );
                $this->setData('responses', $responses);
                $this->setData('responseOptionsInputs', $responseOptionsInputs);
            } catch (\InvalidArgumentException $exception) {
                return false;
            }

            $locale = $this->defaultLocale;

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
        $deiaDataService  = new DeiaDataService();
        $context = $this->request->getContext();
        $user = $this->request->getUser();
        $newConsent = $this->getData('deiaDataConsent');

        Capsule::connection()->transaction(function () use (
            $context,
            $user,
            $newConsent,
            $deiaDataDao,
            $deiaDataService
        ) {
            Capsule::table('users')->where('user_id', $user->getId())->lockForUpdate()->first();
            $previousConsent = $deiaDataDao->getDeiaConsentOption($context->getId(), $user->getId());
            $deiaDataDao->updateDeiaConsent($context->getId(), $user->getId(), $newConsent);

            if ($newConsent == '1') {
                $deiaDataService->registerUserResponses(
                    $context->getId(),
                    $user->getId(),
                    $this->getData('responses'),
                    $this->getData('responseOptionsInputs'),
                    $this->defaultLocale
                );
            } elseif ($newConsent == '0' && $previousConsent) {
                $deiaDataService->deleteUserResponses($user->getId(), $context->getId());
            }
        });

        parent::execute(...$functionArgs);
    }
}
