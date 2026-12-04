<link rel="stylesheet" type="text/css" href="{$baseUrl|escape}/plugins/generic/deiaSurvey/styles/questionsInProfile.css">

<form class="pkp_form deiaQuestionnaire" id="deiaQuestionnairePreview" method="post" action="#">
	{include file="../../../plugins/generic/deiaSurvey/templates/questionBlocks.tpl"}
</form>
{include file="../../../plugins/generic/deiaSurvey/templates/questionnaireConditions.tpl" conditionFormId="deiaQuestionnairePreview"}
