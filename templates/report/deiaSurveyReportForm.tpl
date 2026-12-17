{*
  * Copyright (c) 2024-2026 Lepidus Tecnologia
  * Distributed under the GNU GPL v3. For full terms see LICENSE or https://www.gnu.org/licenses/gpl-3.0.txt
  *
  *}
{extends file="layouts/backend.tpl"}

{block name="page"}
    <h1 class="app__pageHeading">
        {translate key="plugins.generic.deiaSurvey.report.displayName"}
    </h1>
    <div class="app__contentPanel">
        {if $canExportContextReport || $userIsSiteAdmin}
            <form class="pkp_form" id="deiaSurveyReportForm" method="post">
                {csrf}
                {if $userIsSiteAdmin && $canExportContextReport}
                    <p>{translate key="plugins.generic.deiaSurvey.report.select"}</p>
                {/if}
                {include file="common/formErrors.tpl"}

                {if $canExportContextReport}
                    {fbvFormArea id="contextReportSection" title="plugins.generic.deiaSurvey.report.contextReport.{$application}"}
                        <p>{translate key="plugins.generic.deiaSurvey.report.contextReport.description"}</p>
                        {fbvFormSection list=true}
                            {fbvElement type="radio" id="deiaReportSummary" name="contextReportType" value="context" checked=true label="plugins.generic.deiaSurvey.report.contextReport.summary"}
                            {fbvElement type="radio" id="deiaReportDetailed" name="contextReportType" value="contextDetailed" label="plugins.generic.deiaSurvey.report.contextReport.detailed"}
                        {/fbvFormSection}
                        <p>{translate key="plugins.generic.deiaSurvey.report.contextReport.detailedDescription"}</p>
                        {fbvFormSection list=true}
                            {fbvElement type="checkbox" id="deiaReportIncludeFreeText" name="includeFreeText" value="1" label="plugins.generic.deiaSurvey.report.contextReport.includeFreeText"}
                        {/fbvFormSection}
                        {fbvFormSection class="formButtons"}
                            {fbvElement type="submit" id="deiaGenerateContextReport" name="reportType" value="context" label="plugins.generic.deiaSurvey.report.generateReport.context.{$application}"}
                        {/fbvFormSection}
                    {/fbvFormArea}
                {/if}

                {if $userIsSiteAdmin}
                    <div id="siteReportSection" class="semantic-defaults">
                        <h3>{translate key="plugins.generic.deiaSurvey.report.siteReport"}</h3>
                        <p>{translate key="plugins.generic.deiaSurvey.report.siteReport.description"}</p>
                        <div class="formButtons">
                            <button class="pkp_button" type="submit" id="deiaGenerateSiteReport" name="reportType" value="site">
                                {translate key="plugins.generic.deiaSurvey.report.generateReport.site"}
                            </button>
                        </div>
                    </div>
                {/if}
            </form>
        {else}
            <p>{translate key="user.authorization.accessDenied"}</p>
        {/if}
    </div>
{/block}
