<?php

namespace APP\plugins\generic\deiaSurvey\report;

use APP\core\Application;
use APP\template\TemplateManager;
use PKP\form\Form;
use PKP\security\Role;
use PKP\security\Validation;

class DeiaSurveyReportForm extends Form
{
    public function __construct(private DeiaSurveyReportPlugin $plugin)
    {
        parent::__construct($plugin->getTemplateResource('report/deiaSurveyReportForm.tpl'));
    }

    public function fetch($request, $template = null, $display = false)
    {
        $context = $request->getContext();
        $user = $request->getUser();
        $this->setData([
            'application' => Application::getName(),
            'userIsSiteAdmin' => Validation::isSiteAdmin(),
            'canExportContextReport' => $context && $user && $user->hasRole(Role::ROLE_ID_MANAGER, $context->getId()),
        ]);

        $templateManager = TemplateManager::getManager($request);
        $templateManager->assign('pageTitle', $this->plugin->getDisplayName());
        $templateManager->addStyleSheet(
            'deiaSurveyReportStyleSheet',
            $request->getBaseUrl() . '/' . $this->plugin->getPluginPath() . '/styles/deiaSurveyReportForm.css',
            [
                'priority' => TemplateManager::STYLE_SEQUENCE_CORE,
                'contexts' => 'backend',
            ]
        );

        return parent::fetch($request, $template, $display);
    }
}
