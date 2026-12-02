<?php

namespace APP\plugins\generic\deiaSurvey\report;

use APP\plugins\generic\deiaSurvey\report\DeiaSurveyReportForm;

class DeiaSurveyReportPlugin extends \ReportPlugin
{
    public function register($category, $path, $mainContextId = null)
    {
        $success = parent::register($category, $path, $mainContextId);
        if ($success && \Config::getVar('general', 'installed')) {
            $this->addLocaleData();
        }
        return $success;
    }

    public function getName()
    {
        return 'deiaSurveyReportPlugin';
    }

    public function getDisplayName()
    {
        return __('plugins.generic.deiaSurvey.report.displayName');
    }

    public function getDescription()
    {
        return __('plugins.generic.deiaSurvey.report.description');
    }

    public function display($args, $request)
    {
        $form = new DeiaSurveyReportForm($this);
        $form->initData();
        if ($request->isPost()) {
            $reportParams = $request->getUserVars();
            if (($reportParams['reportType'] ?? null) === 'context'
                && ($reportParams['contextReportType'] ?? null) === 'contextDetailed') {
                $reportParams['reportType'] = 'contextDetailed';
            }
            if (!$form->validateReportGeneration($reportParams, $request)) {
                http_response_code(403);
                return;
            }
            $form->generateReport($request, $reportParams);
        } else {
            $form->display($request);
        }
    }
}
