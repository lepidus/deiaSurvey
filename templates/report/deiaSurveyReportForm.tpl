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
    {if !$canExportContextReport && !$userIsSiteAdmin}
        <p>{translate key="user.authorization.accessDenied"}</p>
    {/if}
    <form id="scieloSubmissionsReportForm" method="post" action="">
        {csrf}
        {if $userIsSiteAdmin && $canExportContextReport}
            <p>
                {translate key="plugins.generic.deiaSurvey.report.select"}
            </p>
        {/if}

        {include file="common/formErrors.tpl"}

        {if $canExportContextReport}
            <div id="contextReportSection">
                <h3>{translate key="plugins.generic.deiaSurvey.report.contextReport.{$application}"}</h3>
                <p>{translate key="plugins.generic.deiaSurvey.report.contextReport.description"}</p>
                <label>
                    <input type="radio" name="contextReportType" value="context" checked>
                    {translate key="plugins.generic.deiaSurvey.report.contextReport.summary"}
                </label>
                <label>
                    <input type="radio" name="contextReportType" value="contextDetailed">
                    {translate key="plugins.generic.deiaSurvey.report.contextReport.detailed"}
                </label>
                <p>{translate key="plugins.generic.deiaSurvey.report.contextReport.detailedDescription"}</p>
                <label>
                    <input type="checkbox" name="includeFreeText" value="1">
                    {translate key="plugins.generic.deiaSurvey.report.contextReport.includeFreeText"}
                </label>
                <div id="actionsButton">
                    <button class="pkp_button submitFormButton" type="submit" name="reportType" value="context">
                        {translate key="plugins.generic.deiaSurvey.report.generateReport.context.{$application}"}
                    </button>
                </div>
            </div>
        {/if}

        {if $userIsSiteAdmin}
            <div id="siteReportSection">
                <h3>{translate key="plugins.generic.deiaSurvey.report.siteReport"}</h3>
                <p>{translate key="plugins.generic.deiaSurvey.report.siteReport.description"}</p>
                <div id="actionsButton">
                    <button
                        class="pkp_button submitFormButton"
                        type="submit"
                        name="reportType"
                        value="site"
                    >
                        {translate key="plugins.generic.deiaSurvey.report.generateReport.site"}
                    </button>
                </div>
            </div>
        {/if}
    </form>
    </div>
{/block}
