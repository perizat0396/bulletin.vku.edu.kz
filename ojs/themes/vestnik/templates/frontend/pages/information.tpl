{**
 * Страницы OJS «Информация для читателей» и «для библиотекарей» - в общем виде
 * страниц портала: заголовок как пункт меню («Читателям», «Библиотекарям»),
 * серая вводная строка, текст из настроек журнала (Сайт > Информация: разделы
 * h2, их нумеруют стили) и «Смотрите также».
 *}
{if $pageTitle == 'navigation.infoForReaders.long'}
	{assign var="vestnikInfoAudience" value="readers"}
{elseif $pageTitle == 'navigation.infoForLibrarians.long'}
	{assign var="vestnikInfoAudience" value="librarians"}
{else}
	{assign var="vestnikInfoAudience" value=""}
{/if}
{if $vestnikInfoAudience}
	{capture assign="vestnikInfoTitle"}{translate key="plugins.themes.vestnik.info."|cat:$vestnikInfoAudience|cat:".title"}{/capture}
{else}
	{capture assign="vestnikInfoTitle"}{translate key=$pageTitle}{/capture}
{/if}
{if !$contentOnly}
	{include file="frontend/components/header.tpl" pageTitleTranslated=$vestnikInfoTitle}
{/if}

<div class="page page_information vestnik_policy_page">
	{include file="frontend/components/breadcrumbs.tpl" currentTitle=$vestnikInfoTitle}
	<h1>{$vestnikInfoTitle|escape}</h1>
	{include file="frontend/components/editLink.tpl" page="management" op="settings" path="website" anchor="setup/information" sectionTitleKey="manager.website.information"}
	{if $vestnikInfoAudience}
		<p class="vestnik_policy_lead">{translate key="plugins.themes.vestnik.info."|cat:$vestnikInfoAudience|cat:".lead" name=$currentContext->getLocalizedName()|escape}</p>
	{/if}
	{$content}

	{if $vestnikInfoAudience}
		<nav class="vestnik_related" aria-labelledby="vestnikInfoSeeAlso">
			<h2 id="vestnikInfoSeeAlso">{translate key="plugins.themes.vestnik.authors.seeAlso"}</h2>
			<ul>
				{if $vestnikInfoAudience == 'librarians'}
					<li><a href="{url page="publication-details"}">{translate key="plugins.themes.vestnik.info.publicationDetails"}</a></li>
				{/if}
				<li><a href="{url page="open-access"}">{translate key="plugins.themes.vestnik.about.links.openAccess"}</a></li>
				{if $vestnikInfoAudience == 'readers'}
					<li><a href="{url page="announcement"}">{translate key="announcement.announcements"}</a></li>
				{/if}
				<li><a href="{url page="about" op="contact"}">{translate key="about.contact"}</a></li>
			</ul>
		</nav>
	{/if}
</div>

{if !$contentOnly}
	{include file="frontend/components/footer.tpl"}
{/if}
