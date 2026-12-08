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

	{* О портале: слева название, текст и числа, справа общая обложка с гербом. *}
	<section class="vestnik_about vestnik_about--portal" data-watermark="{translate|escape key="plugins.themes.vestnik.home.portal"}" aria-labelledby="vestnikPortalTitle">
		<div class="vestnik_about__text">
			<p class="vestnik_eyebrow">{translate key="plugins.themes.vestnik.home.portal"}</p>
			<h1 id="vestnikPortalTitle">{$siteTitle|escape}</h1>
			<div class="vestnik_about__lead">
				{if $about}{$about}{/if}
				<p>{translate key="plugins.themes.vestnik.home.portal.text"}</p>
			</div>
			{if $vestnikPortalFacts}
				<ul class="vestnik_about__stats">
					<li><b>{$vestnikPortalFacts.series}</b><span>{translate key="plugins.themes.vestnik.site.facts.series"}</span></li>
					{if $vestnikPortalFacts.sections}<li><b>{$vestnikPortalFacts.sections}</b><span>{translate key="plugins.themes.vestnik.site.facts.sections"}</span></li>{/if}
					{if $vestnikPortalFacts.articles}<li><b>{$vestnikPortalFacts.articles}</b><span>{translate key="plugins.themes.vestnik.site.facts.articles"}</span></li>{/if}
				</ul>
			{/if}
		</div>
		<div class="vestnik_about__cover" aria-hidden="true">
			{include file="frontend/components/vestnikCover2.tpl" path="all"}
		</div>
	</section>

	<section class="vestnik_portal2__series journals" aria-label="{translate|escape key="plugins.themes.vestnik.footer.series"}">
		{if !$journals|@count}
			<p>{translate key="site.noJournals"}</p>
		{else}
			<ul class="vestnik_shelf2">
				{foreach from=$journals item=journal}
					{capture assign="url"}{url journal=$journal->getPath()}{/capture}
					{* Строка серии без слова «Серия»: оно уже есть на обложке. *}
					{assign var="seriesName" value=$journal->getLocalizedName()|regex_replace:'/^.*\.\s+/u':''}
					{assign var="seriesShort" value=$seriesName|regex_replace:'/^(Серия|Series)\s+/u':''|regex_replace:'/\s+(сериясы|Series)$/u':''}
					{assign var="printIssn" value=$journal->getData('printIssn')}
					{assign var="onlineIssn" value=$journal->getData('onlineIssn')}
					{assign var="seriesData" value=$vestnikPortalSeries[$journal->getId()]}
					<li class="vestnik_shelf2__item">
						<a class="vestnik_shelf2__cover" href="{$url}" tabindex="-1" aria-hidden="true">
							{include file="frontend/components/vestnikCover2.tpl" mini=true path=$journal->getPath() issn=$printIssn|default:$onlineIssn}
						</a>
						{* h3: тема по умолчанию прячет h2 в блоке .journals портала. *}
						<h3 class="vestnik_shelf2__title">
							<a href="{$url}" title="{$journal->getLocalizedName()|escape}">{$seriesShort|escape}</a>
						</h3>
						<dl class="vestnik_shelf2__meta">
							{if $printIssn || $onlineIssn}
								<div><dt>ISSN</dt><dd>{if $printIssn}{$printIssn|escape}{else}{$onlineIssn|escape}{/if}</dd></div>
							{/if}
							{if $seriesData.latest}
								<div><dt>{translate key="plugins.themes.vestnik.site.lastIssue"}</dt><dd><a href="{$seriesData.latestUrl|escape}">{$seriesData.latest|escape}</a></dd></div>
							{/if}
							{if $seriesData.articles}
								<div><dt>{translate key="plugins.themes.vestnik.site.facts.articles"}</dt><dd>{$seriesData.articles}</dd></div>
							{/if}
						</dl>
						<p class="vestnik_shelf2__links">
							<a href="{$url}">{translate key="plugins.themes.vestnik.site.open"}</a>
							<a href="{url journal=$journal->getPath() page="about" op="submissions"}">{translate key="plugins.themes.vestnik.action.submit"}</a>
						</p>
					</li>
				{/foreach}
			</ul>
		{/if}
	</section>
</div><!-- .page -->

{include file="frontend/components/footer.tpl"}
