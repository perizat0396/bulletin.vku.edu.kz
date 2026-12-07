{**
 * «О журнале»: главная справка о серии.
 *
 * @uses $vestnikProfileDescription, $vestnikSections, $vestnikSchedule,
 *       $vestnikDeadline - из VestnikThemePlugin::addJournalIndexData()
 *}
{include file="frontend/components/header.tpl" pageTitle="about.aboutContext"}

{assign var="printIssn" value=$currentContext->getData('printIssn')}
{assign var="onlineIssn" value=$currentContext->getData('onlineIssn')}
{* Настройка publisherInstitution в OJS одна на все языки, поэтому название
   издателя берём из переводов темы. *}
{capture assign="publisher"}{translate key="plugins.themes.vestnik.publisher"}{/capture}
{assign var="doiPrefix" value=$currentContext->getData('doiPrefix')}

<div class="page page_about vestnik_about_page">
	{include file="frontend/components/breadcrumbs.tpl" currentTitleKey="about.aboutContext"}
	<h1>{translate key="about.aboutContext"}</h1>
	{include file="frontend/components/editLink.tpl" page="management" op="settings" path="context" anchor="masthead" sectionTitleKey="about.aboutContext"}
	<p class="vestnik_about_page__name">{$currentContext->getLocalizedName()|escape}</p>

	{* Описание серии из настроек журнала; пока редакция его не написала -
	   общее описание журнала из ТЗ. Ниже - история и ближайший срок подачи. *}
	<div class="vestnik_about_page__lead">
		{if $vestnikProfileDescription}
			{$vestnikProfileDescription|strip_unsafe_html}
		{else}
			<p>{translate key="plugins.themes.vestnik.journal.lead"}</p>
		{/if}
		<p>{translate key="plugins.themes.vestnik.passport.history.value"}.</p>
		{if $vestnikDeadline}
			<p class="vestnik_about_page__deadline">
				{translate key="plugins.themes.vestnik.publish.deadline" number=$vestnikDeadline.number year=$vestnikDeadline.year deadline=$vestnikDeadline.deadline out=$vestnikDeadline.out}
				<a href="{url page="about" op="submissions" anchor="howToSubmit"}">{translate key="plugins.themes.vestnik.about.howToSubmit"} <span aria-hidden="true">→</span></a>
			</p>
		{/if}
	</div>

	{include file="frontend/components/journalProfile.tpl" vestnikOnAboutPage=true}
</div>

{include file="frontend/components/footer.tpl"}
