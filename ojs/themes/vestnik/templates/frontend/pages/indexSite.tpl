{**
 * plugins/themes/vestnik/templates/frontend/pages/indexSite.tpl
 *
 * Витрина платформы: корневая страница со всеми сериями «Вестника».
 *
 * @uses $journals массив журналов, доступных посетителю
 * @uses $about текст «О платформе» из настроек сайта
 * @uses $siteTitle название сайта
 *}
{include file="frontend/components/header.tpl"}

<div class="page_index_site vestnik_site vestnik_portal2">
	{if $highlights->count()}
		{include file="frontend/components/highlights.tpl" highlights=$highlights}
	{/if}

	{include file="frontend/objects/announcements_list.tpl" numAnnouncements=$numAnnouncementsHomepage}

	{* Первый экран портала - как у серий: синий блок на всю ширину, слева название,
	   текст и числа, справа общая обложка и карточки. *}
	<div class="vestnik_journal vestnik_portal_hero">
		<header class="vestnik_hero" aria-labelledby="vestnikPortalTitle">
			<div class="vestnik_hero__text">
				<h1 id="vestnikPortalTitle"><span class="vestnik_hero__series">{$siteTitle|escape}</span></h1>
				<div class="vestnik_hero__lead">
					<p>{translate key="plugins.themes.vestnik.home.portal.text"}</p>
				</div>
				<ul class="vestnik_hero__stats">
					<li><b>1999</b><span>{translate key="plugins.themes.vestnik.home.stat.since"}</span></li>
					{if $vestnikPortalFacts}
						<li><b>{$vestnikPortalFacts.series}</b><span>{translate key="plugins.themes.vestnik.site.facts.series"}</span></li>
						{if $vestnikPortalFacts.sections}<li><b>{$vestnikPortalFacts.sections}</b><span>{translate key="plugins.themes.vestnik.site.facts.sections"}</span></li>{/if}
					{/if}
				</ul>
				<p class="vestnik_actions vestnik_hero__actions">
					<a class="vestnik_actions__primary" href="#vestnikSeriesTitle">{translate key="plugins.themes.vestnik.action.chooseSeries"} <span aria-hidden="true">&darr;</span></a>
				</p>
			</div>
			<div class="vestnik_hero__side">
				<div class="vestnik_hero__cover" aria-hidden="true">{include file="frontend/components/vestnikCover2.tpl" path="all"}</div>
				<aside class="vestnik_hero__cards">
					<div class="vestnik_glass vestnik_glass--accent">
						<span class="vestnik_glass__label">{translate key="plugins.themes.vestnik.passport.languages"}</span>
						<b>{translate key="plugins.themes.vestnik.passport.languages.value"}</b>
					</div>
					<div class="vestnik_glass">
						<span class="vestnik_glass__label">{translate key="plugins.themes.vestnik.passport.frequency"}</span>
						<b>{translate key="plugins.themes.vestnik.journal.frequency"}</b>
						<span>{translate key="plugins.themes.vestnik.journal.since"}</span>
					</div>
					<div class="vestnik_glass">
						<span class="vestnik_glass__label">{translate key="plugins.themes.vestnik.openAccess"}</span>
						<b>{translate key="plugins.themes.vestnik.passport.review.value"}</b>
						<span>{translate key="plugins.themes.vestnik.passport.review"}</span>
					</div>
				</aside>
			</div>
		</header>
	</div>

	<section class="vestnik_portal2__series journals" aria-labelledby="vestnikSeriesTitle">
		<h2 id="vestnikSeriesTitle" class="vestnik_series_title">{translate key="plugins.themes.vestnik.footer.series"}</h2>
		{if !$journals|@count}
			<p>{translate key="site.noJournals"}</p>
		{else}
			<ul class="vestnik_shelf2">
				{foreach from=$journals item=journal name=shelf}
					{capture assign="url"}{url journal=$journal->getPath()}{/capture}
					{* Строка серии без слова «Серия»: оно уже есть на обложке. *}
					{assign var="seriesName" value=$journal->getLocalizedName()|regex_replace:'/^.*\.\s+/u':''}
					{assign var="seriesShort" value=$seriesName|regex_replace:'/^(Серия|Series)\s+/u':''|regex_replace:'/\s+(сериясы|Series)$/u':''}
					{assign var="printIssn" value=$journal->getData('printIssn')}
					{assign var="onlineIssn" value=$journal->getData('onlineIssn')}
					{assign var="seriesData" value=$vestnikPortalSeries[$journal->getId()]}
					<li class="vcard">
						<span class="vcard__cover" aria-hidden="true">
							{include file="frontend/components/vestnikCover2.tpl" mini=true path=$journal->getPath()}
						</span>
						<div class="vcard__body">
							<span class="vcard__num" aria-hidden="true">0{$smarty.foreach.shelf.iteration}</span>
							{* h3: тема по умолчанию прячет h2 в блоке .journals портала. *}
							<h3 class="vcard__title"><a href="{$url}" title="{$journal->getLocalizedName()|escape}">{$seriesShort|escape}</a></h3>
							<p class="vcard__meta">
								{if $printIssn || $onlineIssn}<span>ISSN {if $printIssn}{$printIssn|escape}{else}{$onlineIssn|escape}{/if}</span>{/if}
								{if $seriesData.articles}<span>{translate key="plugins.themes.vestnik.site.facts.articles"}: {$seriesData.articles}</span>{/if}
							</p>
							<span class="vcard__go" aria-hidden="true">{translate key="plugins.themes.vestnik.site.open"}</span>
						</div>
					</li>
				{/foreach}
			</ul>
		{/if}
	</section>
</div><!-- .page -->

{include file="frontend/components/footer.tpl"}
