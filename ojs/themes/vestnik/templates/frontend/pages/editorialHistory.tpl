{**
 * Редакционная история - тем же видом, что редакционная коллегия: вводная
 * строка серым, роли группами с подписью капсом, люди строками (у каждого -
 * сроки работы в роли), ниже текст истории из настроек журнала, если он есть, и
 * ссылка на нынешний состав.
 *}
{include file="frontend/components/header.tpl" pageTitle="common.editorialHistory"}

<div class="page page_masthead vestnik_masthead_page">
	{include file="frontend/components/breadcrumbs.tpl" currentTitleKey="common.editorialHistory"}
	<h1>{translate key="common.editorialHistory"}</h1>
	{include file="frontend/components/editLink.tpl" page="management" op="settings" path="context" anchor="masthead" sectionTitleKey="common.editorialHistory"}

	{capture assign="historyText"}{$currentContext->getLocalizedData('editorialHistory')}{/capture}
	{if empty($mastheadUsers) && !($historyText|strip_tags|strip:'')}
		<p class="vestnik_policy_lead">{translate key="plugins.themes.vestnik.history.empty"}</p>
	{else}
		<p class="vestnik_policy_lead">{translate key="common.editorialHistory.page.description"}</p>

		<section class="vestnik_imprint vestnik_people">
			{foreach from=$mastheadRoles item="mastheadRole"}
				{if array_key_exists($mastheadRole->id, $mastheadUsers)}
					<h2 class="vestnik_passport__group">{$mastheadRole->getLocalizedData('name')|escape}</h2>
					<ul class="vestnik_people__list" role="list">
						{foreach from=$mastheadUsers[$mastheadRole->id] item="mastheadUser"}
							{capture assign="period"}{foreach name="services" from=$mastheadUser['services'] item="service"}{translate key="common.fromUntil" from=$service['dateStart'] until=$service['dateEnd']}{if !$smarty.foreach.services.last}{translate key="common.commaListSeparator"}{/if}{/foreach}{/capture}
							{include file="frontend/components/vestnikPerson.tpl" person=$mastheadUser['user'] verifiedOrcid=$mastheadUser['user']->hasVerifiedOrcid() period=$period}
						{/foreach}
					</ul>
				{/if}
			{/foreach}
		</section>

		{if $historyText|strip_tags|strip:''}
			<div class="vestnik_masthead_page__history">{$historyText}</div>
		{/if}
	{/if}

	<nav class="vestnik_related" aria-labelledby="vestnikHistoryRelated">
		<h2 id="vestnikHistoryRelated">{translate key="plugins.themes.vestnik.privacy.related"}</h2>
		<ul>
			<li><a href="{url page="about" op="editorialMasthead"}">{translate key="plugins.themes.vestnik.masthead.title"}</a></li>
			<li><a href="{url page="editorial-policy"}">{translate key="plugins.themes.vestnik.about.links.editorialPolicy"}</a></li>
		</ul>
	</nav>
</div>

{include file="frontend/components/footer.tpl"}
