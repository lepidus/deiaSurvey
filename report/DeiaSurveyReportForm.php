<?php

namespace APP\plugins\generic\deiaSurvey\report;

use APP\core\Application;
use APP\plugins\generic\deiaSurvey\report\classes\factories\{
    ContextReportFactory,
    SiteStatisticsReportFactory
};
use APP\template\TemplateManager;
use PKP\form\Form;
use PKP\security\Role;
use PKP\security\Validation;

class DeiaSurveyReportForm extends Form
{
    private const REPORT_TYPE_SITE = 'site';
    private const REPORT_TYPE_CONTEXT = 'context';
    private const REPORT_TYPE_DETAILED = 'contextDetailed';

    public function __construct(private DeiaSurveyReportPlugin $plugin)
    {
        parent::__construct($plugin->getTemplateResource('report/deiaSurveyReportForm.tpl'));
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
        $acronym = preg_replace('/[^A-Za-z0-9 ]/', '', (string) $context?->getLocalizedAcronym());
        $fileName = $reportType == self::REPORT_TYPE_SITE
            ? 'site-deia-report-' . date('YmdHis') . '.csv'
            : $acronym . '-deia-report-' . date('YmdHis') . '.csv';

        header('cache-control: no-store');
        header('content-type: text/comma-separated-values');
        header("content-disposition: attachment; filename=\"{$fileName}\"");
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

    public function fetch($request, $template = null, $display = false)
    {
        $this->setData([
            'application' => Application::getName(),
            'userIsSiteAdmin' => Validation::isSiteAdmin(),
            'canExportContextReport' => $this->canExportContextReport($request),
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
