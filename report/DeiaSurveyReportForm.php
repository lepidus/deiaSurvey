<?php

namespace APP\plugins\generic\deiaSurvey\report;

use APP\core\Application;
use APP\plugins\generic\deiaSurvey\report\classes\factories\{
    ContextReportFactory,
    SiteStatisticsReportFactory
};
use APP\template\TemplateManager;
use PKP\core\PKPString;
use PKP\form\Form;
use PKP\security\Role;
use PKP\security\Validation;

class DeiaSurveyReportForm extends Form
{
    private const FORM_TEMPLATE = 'report/deiaSurveyReportForm.tpl';
    private const STYLE_SHEET = 'styles/deiaSurveyReportForm.css';
    private const REPORT_TYPE_SITE = 'site';
    private const REPORT_TYPE_CONTEXT = 'context';
    private const REPORT_TYPE_DETAILED = 'contextDetailed';

    private $plugin;

    public function __construct($plugin)
    {
        $this->plugin = $plugin;
        parent::__construct($plugin->getTemplateResource(self::FORM_TEMPLATE));
    }

    public function initData()
    {
        $userIsSiteAdmin = Validation::isSiteAdmin();
        $this->setData('userIsSiteAdmin', $userIsSiteAdmin);
    }

    public function validateReportGeneration(array $reportParams, $request): bool
    {
        if (!$request->isPost() || !$request->checkCSRF()) {
            return false;
        }

        $reportType = $reportParams['reportType'] ?? null;

        if ($reportType === self::REPORT_TYPE_SITE) {
            return Validation::isSiteAdmin();
        }

        return in_array($reportType, [self::REPORT_TYPE_CONTEXT, self::REPORT_TYPE_DETAILED], true)
            && $this->canExportContextReport($request);
    }

    private function canExportContextReport($request): bool
    {
        $context = $request->getContext();
        $user = $request->getUser();

        return $context && $user && $user->hasRole(Role::ROLE_ID_MANAGER, $context->getId());
    }

    private function emitHttpHeaders($request, $reportType)
    {
        $context = $request->getContext();
        $acronym = PKPString::regexp_replace('/[^A-Za-z0-9 ]/', '', $context->getLocalizedAcronym());
        $fileName = $reportType == self::REPORT_TYPE_SITE
            ? 'site-deia-report-' . date('YmdHis') . '.csv'
            : $acronym . '-deia-report-' . date('YmdHis') . '.csv';

        header('cache-control: no-store');
        header('content-type: text/comma-separated-values');
        header("content-disposition: attachment; filename={$fileName}");
    }

    public function generateReport($request, $reportParams)
    {
        $reportType = $reportParams['reportType'];
        $this->emitHttpHeaders($request, $reportType);

        if ($reportType == self::REPORT_TYPE_SITE) {
            $siteStatsReportFactory = new SiteStatisticsReportFactory();
            $report = $siteStatsReportFactory->createSiteReport();
            $report->writeReport('php://output');
        } else {
            $contextId = $request->getContext()->getId();
            $contextReportFactory = new ContextReportFactory();
            $report = $contextReportFactory->createContextReport(
                $contextId,
                $reportType === self::REPORT_TYPE_DETAILED,
                ($reportParams['includeFreeText'] ?? null) === '1'
            );
            $report->writeReport('php://output');
        }
    }

    public function display($request = null, $template = null)
    {
        $templateManager = TemplateManager::getManager($request);
        $application = Application::get()->getName();
        $url = $request->getBaseUrl() . '/' . $this->plugin->getPluginPath() . '/' . self::STYLE_SHEET;
        $templateManager->addStyleSheet('deiaSurveyReportStyleSheet', $url, [
            'priority' => TemplateManager::STYLE_SEQUENCE_CORE,
            'contexts' => 'backend',
        ]);
        $templateManager->assign([
            'application' => $application,
            'userIsSiteAdmin' => $this->getData('userIsSiteAdmin'),
            'canExportContextReport' => $this->canExportContextReport($request),
        ]);
        $templateManager->display($this->plugin->getTemplateResource(self::FORM_TEMPLATE));
    }
}
