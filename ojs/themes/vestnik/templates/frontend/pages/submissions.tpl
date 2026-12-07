{**
 * «Авторам» - всё для автора одной страницей (пункт меню без вкладок): вводная
 * строка, вход или подача, «Как подать статью» (поле OJS «Информация для
 * авторов»), контрольный список, правила для авторов (поле «Руководство для
 * авторов», 13 разделов) и «Смотрите также».
 *}
{capture assign="submissionChecklistAfterContent"}
	{foreach from=$sections item="section"}
		{if $section->getLocalizedPolicy()}
			<div class="section_policy">
				<h2>{$section->getLocalizedTitle()|escape}</h2>
				{$section->getLocalizedPolicy()}
				{if $isUserLoggedIn}
					{capture assign="sectionSubmissionUrl"}{url page="submission" sectionId=$section->getId()}{/capture}
					<p>{translate key="about.onlineSubmissions.submitToSection" name=$section->getLocalizedTitle()|escape url=$sectionSubmissionUrl}</p>
				{/if}
			</div>
		{/if}
	{/foreach}
{/capture}
{capture assign="pageTitleTranslated"}{translate key="plugins.themes.vestnik.authors.page"}{/capture}
{include file="frontend/components/header.tpl" pageTitle="about.submissions"}

<div class="page page_submissions vestnik_policy_page">
	{include file="frontend/components/breadcrumbs.tpl" currentTitle=$pageTitleTranslated}
	<h1>{$pageTitleTranslated|escape}</h1>
	<p class="vestnik_policy_lead">{translate key="plugins.themes.vestnik.submissions.lead"}</p>

	{if $sections|@count == 0 || $currentContext->getData('disableSubmissions')}
		<p>{translate key="author.submit.notAccepting"}</p>
	{elseif $isUserLoggedIn}
		<p class="vestnik_submit_buttons">
			<a class="vestnik_submit_buttons__primary" href="{url page="submission"}">{translate key="about.onlineSubmissions.newSubmission"}</a>
			<a href="{url page="submissions"}">{translate key="about.onlineSubmissions.viewSubmissions"}</a>
		</p>
	{else}
		<p class="vestnik_submit_buttons">
			<a class="vestnik_submit_buttons__primary" href="{url page="login"}">{translate key="about.onlineSubmissions.login"}</a>
			<a href="{url page="user" op="register"}">{translate key="about.onlineSubmissions.register"}</a>
		</p>
	{/if}

	{if $currentContext->getLocalizedData('authorInformation')}
		<h2 id="howToSubmit">{translate key="plugins.themes.vestnik.about.howToSubmit"}</h2>
		{include file="frontend/components/editLink.tpl" page="management" op="settings" path="website" anchor="setup/information" sectionTitleKey="manager.website.information"}
		{$currentContext->getLocalizedData('authorInformation')}
	{/if}

	{if $submissionChecklist}
		<h2 id="submissionChecklist">{translate key="about.submissionPreparationChecklist"}</h2>
		{include file="frontend/components/editLink.tpl" page="management" op="settings" path="workflow" anchor="submission/instructions" sectionTitleKey="about.submissionPreparationChecklist"}
		{$submissionChecklist}
	{/if}

	{if $currentContext->getLocalizedData('authorGuidelines')}
		<span id="authorGuidelines"></span>
		{include file="frontend/components/editLink.tpl" page="management" op="settings" path="workflow" anchor="submission/instructions" sectionTitleKey="about.authorGuidelines"}
		{$currentContext->getLocalizedData('authorGuidelines')}
	{/if}

	{$submissionChecklistAfterContent}

	{if $currentContext->getLocalizedData('copyrightNotice')}
		<h2 id="copyrightNotice">{translate key="about.copyrightNotice"}</h2>
		{$currentContext->getLocalizedData('copyrightNotice')}
	{/if}

	<nav class="vestnik_related" aria-labelledby="vestnikAuthorsSeeAlso">
		<h2 id="vestnikAuthorsSeeAlso">{translate key="plugins.themes.vestnik.authors.seeAlso"}</h2>
		<ul>
			<li><a href="{url page="editorial-policy"}">{translate key="plugins.themes.vestnik.about.links.editorialPolicy"}</a></li>
			<li><a href="{url page="peer-review"}">{translate key="plugins.themes.vestnik.about.links.peerReview"}</a></li>
			<li><a href="{url page="about" op="privacy"}">{translate key="about.privacyStatement"}</a></li>
		</ul>
	</nav>
</div>

{include file="frontend/components/footer.tpl"}
