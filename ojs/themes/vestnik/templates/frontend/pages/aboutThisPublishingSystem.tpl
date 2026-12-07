{**
 * «О системе» (ссылка со значка OJS/PKP в подвале).
 *}
{include file="frontend/components/header.tpl" pageTitle="about.aboutSoftware"}

<div class="page page_about_publishing_system">
	{include file="frontend/components/breadcrumbs.tpl" currentTitleKey="about.aboutSoftware"}
	<h1>
		{translate key="about.aboutSoftware"}
	</h1>

	<p>
		{if $currentContext}
			{translate key="about.aboutOJSJournal" ojsVersion=$appVersion contactUrl=$contactUrl}
		{else}
			{translate key="plugins.themes.vestnik.aboutOJSSite" ojsVersion=$appVersion}
		{/if}
	</p>

</div><!-- .page -->

{include file="frontend/components/footer.tpl"}
