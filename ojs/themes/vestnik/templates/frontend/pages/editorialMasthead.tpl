{**
 * Редакционная коллегия - в том же виде, что «Выходные данные» и «Контакты»:
 * вводная строка серым, роли группами с подписью капсом, люди строками «имя и
 * степень - место работы, город, страна, ORCID», ниже «Другие страницы раздела»
 * (пункты меню «Редакция»).
 *}
{include file="frontend/components/header.tpl" pageTitle="plugins.themes.vestnik.masthead.title"}

<div class="page page_masthead vestnik_masthead_page">
	{include file="frontend/components/breadcrumbs.tpl" currentTitleKey="plugins.themes.vestnik.masthead.title"}
	<h1>{translate key="plugins.themes.vestnik.masthead.title"}</h1>

	{if empty($mastheadUsers)}
		<p class="vestnik_policy_lead">{translate key="plugins.themes.vestnik.masthead.empty" name=$currentContext->getLocalizedName()|escape}</p>
	{else}
		<p class="vestnik_policy_lead">{$currentContext->getLocalizedName()|escape}</p>

		<section class="vestnik_imprint vestnik_people">
			{foreach from=$mastheadRoles item="mastheadRole"}
				{if array_key_exists($mastheadRole->id, $mastheadUsers)}
					<h2 class="vestnik_passport__group">{$mastheadRole->getLocalizedData('name')|escape}</h2>
					<ul class="vestnik_people__list" role="list">
						{foreach from=$mastheadUsers[$mastheadRole->id] item="mastheadUser"}
							{include file="frontend/components/vestnikPerson.tpl" person=$mastheadUser['user'] verifiedOrcid=$mastheadUser['user']->hasVerifiedOrcid()}
						{/foreach}
					</ul>
				{/if}
			{/foreach}

			{if $reviewers && $reviewers->count()}
				<h2 class="vestnik_passport__group">{translate key="common.editorialMasthead.peerReviewers"}</h2>
				<p class="vestnik_people__note">{translate key="common.editorialMasthead.peerReviewers.description" year=$previousYear}</p>
				<ul class="vestnik_people__list" role="list">
					{foreach from=$reviewers item="reviewer"}
						{include file="frontend/components/vestnikPerson.tpl" person=$reviewer verifiedOrcid=$reviewer->getData('orcidAccessToken')}
					{/foreach}
				</ul>
			{/if}
		</section>
	{/if}

	{* Соседние пункты меню «Редакция» - тем же списком, что на страницах
	   политик. История редакции - когда есть кого в ней показать. *}
	<nav class="vestnik_related" aria-labelledby="vestnikMastheadRelated">
		<h2 id="vestnikMastheadRelated">{translate key="plugins.themes.vestnik.privacy.related"}</h2>
		<ul>
			<li><a href="{url page="editorial-policy"}">{translate key="plugins.themes.vestnik.about.links.editorialPolicy"}</a></li>
			<li><a href="{url page="publication-ethics"}">{translate key="plugins.themes.vestnik.about.links.ethics"}</a></li>
			{if !empty($mastheadUsers)}
				<li><a href="{url page="about" op="editorialHistory" router=\PKP\core\PKPApplication::ROUTE_PAGE}">{translate key="common.editorialHistory"}</a></li>
			{/if}
		</ul>
	</nav>
</div>

{include file="frontend/components/footer.tpl"}
