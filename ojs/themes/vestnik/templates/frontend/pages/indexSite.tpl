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
	<section class="vestnik_portal2__hero" aria-labelledby="vestnikPortalTitle">
		<div class="vestnik_portal2__intro">
			<h1 id="vestnikPortalTitle" class="vestnik_portal2__title">{$siteTitle|escape}</h1>
			{if $about}
				<div class="vestnik_portal2__about">{$about}</div>
			{/if}
		</div>

		{if $vestnikPortalFacts}
			<dl class="vestnik_portal2__facts">
				<div><dt>{translate key="plugins.themes.vestnik.site.facts.series"}</dt><dd>{$vestnikPortalFacts.series}</dd></div>
				{if $vestnikPortalFacts.sections}<div><dt>{translate key="plugins.themes.vestnik.site.facts.sections"}</dt><dd>{$vestnikPortalFacts.sections}</dd></div>{/if}
				{if $vestnikPortalFacts.articles}<div><dt>{translate key="plugins.themes.vestnik.site.facts.articles"}</dt><dd>{$vestnikPortalFacts.articles}</dd></div>{/if}
			</dl>
		{/if}
	</section>

	{* Полоса орнамента: мотив «қошқар мүйіз» (бараний рог), нарисован в
	   стилях темы (styles/portal.less, @vestnik-ornament). *}
	<div class="vestnik_ornament" aria-hidden="true"></div>

	{if $highlights->count()}
		{include file="frontend/components/highlights.tpl" highlights=$highlights}
	{/if}

	{include file="frontend/objects/announcements_list.tpl" numAnnouncements=$numAnnouncementsHomepage}

	{* О портале: веер обложек серий и краткий текст. *}
	{if $journals|@count}
	<section class="vestnik_about vestnik_about--portal" data-watermark="{translate|escape key="plugins.themes.vestnik.home.about"}" aria-labelledby="vestnikPortalAbout">
		<div class="vestnik_fan" aria-hidden="true">
			{foreach from=$journals item=fj name=fan}{if $smarty.foreach.fan.index < 3}
				{include file="frontend/components/vestnikCover2.tpl" mini=true path=$fj->getPath()}
			{/if}{/foreach}
		</div>
		<div class="vestnik_about__text">
			<p class="vestnik_eyebrow">{translate key="plugins.themes.vestnik.home.about"}</p>
			<h2 id="vestnikPortalAbout">{$siteTitle|escape}</h2>
			<div class="vestnik_about__lead"><p>{translate key="plugins.themes.vestnik.home.portal.text"}</p></div>
		</div>
	</section>
	{/if}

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
