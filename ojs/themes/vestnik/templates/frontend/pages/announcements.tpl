{**
 * Объявления журнала в общем виде страниц портала: вводная строка серым, список
 * одной колонкой 52rem - дата словами подписью, заголовок, краткий текст и
 * «Читать полностью», объявления разделены линией; внизу «Смотрите также».
 *}
{include file="frontend/components/header.tpl" pageTitle="announcement.announcements"}

<div class="page page_announcements vestnik_announcements_page">
	{include file="frontend/components/breadcrumbs.tpl" currentTitleKey="announcement.announcements"}
	<h1>{translate key="announcement.announcements"}</h1>
	<p class="vestnik_policy_lead">{translate key="plugins.themes.vestnik.announcements.lead"}</p>
	{include file="frontend/components/editLink.tpl" page="management" op="settings" path="announcements" anchor="announcements" sectionTitleKey="announcement.announcements"}

	{if $announcementsIntroduction}
		<div class="vestnik_announcements__intro">{$announcementsIntroduction}</div>
	{/if}

	{* Ядро может передать ленивую коллекцию без count(): проверяем циклом. *}
	{assign var="hasAnnouncements" value=false}
	{foreach from=$announcements item=announcement}{assign var="hasAnnouncements" value=true}{break}{/foreach}
	{if !$hasAnnouncements}
		<p class="vestnik_announcements__empty">{translate key="plugins.themes.vestnik.announcements.empty"}</p>
	{else}
		<ul class="vestnik_announcements" role="list">
			{foreach from=$announcements item=announcement}
				{include file="frontend/components/vestnikAnnouncementItem.tpl" item=$announcement heading="h2" compact=false}
			{/foreach}
		</ul>
	{/if}

	<nav class="vestnik_related" aria-labelledby="vestnikAnnouncementsSeeAlso">
		<h2 id="vestnikAnnouncementsSeeAlso">{translate key="plugins.themes.vestnik.authors.seeAlso"}</h2>
		<ul>
			<li><a href="{url page="about" op="submissions"}">{translate key="plugins.themes.vestnik.authors.page"}</a></li>
			<li><a href="{url page="issue" op="current"}">{translate key="plugins.themes.vestnik.action.currentIssue"}</a></li>
			<li><a href="{url page="issue" op="archive"}">{translate key="plugins.themes.vestnik.action.archive"}</a></li>
		</ul>
	</nav>
</div>

{include file="frontend/components/footer.tpl"}
