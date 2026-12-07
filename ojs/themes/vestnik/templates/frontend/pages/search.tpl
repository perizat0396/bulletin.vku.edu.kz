{**
 * templates/frontend/pages/search.tpl
 *
 * Copyright (c) 2014-2021 Simon Fraser University
 * Copyright (c) 2003-2021 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @brief Display the page to search and view search results.
 *
 * @uses $query Value of the primary search query
 * @uses $authors Value of the authors search filter
 * @uses $dateFrom Value of the date from search filter (published after).
 *  Value is a single string: YYYY-MM-DD HH:MM:SS
 * @uses $dateTo Value of the date to search filter (published before).
 *  Value is a single string: YYYY-MM-DD HH:MM:SS
 * @uses $yearStart Earliest year that can be used in from/to filters
 * @uses $yearEnd Latest year that can be used in from/to filters
 * @uses $vestnikYearStart, $vestnikYearEnd те же годы числами, с запасным
 *  текущим годом (VestnikThemePlugin::addIssuePagesData)
 *
 * @hook Templates::Search::SearchResults::AdditionalFilters []
 * @hook Templates::Search::SearchResults::PreResults []
 *}
{include file="frontend/components/header.tpl" pageTitle="plugins.themes.vestnik.action.search"}

{if !$heading}
	{assign var="heading" value="h2"}
{/if}

<div class="page page_search vestnik_search_page">

	{include file="frontend/components/breadcrumbs.tpl" currentTitleKey="plugins.themes.vestnik.action.search"}
	<h1>
		{translate key="plugins.themes.vestnik.action.search"}
	</h1>

	{capture name="searchFormUrl"}{url escape=false}{/capture}
	{assign var=formUrlParameters value=[]}{* Prevent Smarty warning *}
	{$smarty.capture.searchFormUrl|parse_url:$smarty.const.PHP_URL_QUERY|default:""|parse_str:$formUrlParameters}
	<form class="cmp_form" method="get" action="{$smarty.capture.searchFormUrl|strtok:"?"|escape}" role="form">
		{foreach from=$formUrlParameters key=paramKey item=paramValue}
			<input type="hidden" name="{$paramKey|escape}" value="{$paramValue|escape}"/>
		{/foreach}

		{* Строка поиска: поле с понятной подсказкой и кнопка. *}
		<div class="vestnik_search_page__bar">
			<label for="query" class="pkp_screen_reader">{translate key="search.searchFor"}</label>
			<input type="search" id="query" name="query" value="{$query|escape}" class="query" placeholder="{translate|escape key="plugins.themes.vestnik.search.queryPlaceholder"}">
			<button class="submit" type="submit">{translate key="common.search"}</button>
		</div>

		{* Фильтры одной строкой: серия (на портале), автор, годы публикации. *}
		{if $dateFromYear}{assign var="fromYear" value=$dateFromYear}{elseif $dateFrom}{assign var="fromYear" value=$dateFrom|date_format:"%Y"}{else}{assign var="fromYear" value=""}{/if}
		{if $dateToYear}{assign var="toYear" value=$dateToYear}{elseif $dateTo}{assign var="toYear" value=$dateTo|date_format:"%Y"}{else}{assign var="toYear" value=""}{/if}
		<details class="vestnik_search_page__filters"{if $authors || $fromYear || $toYear || (!$currentContext && $searchJournal)} open{/if}>
			<summary>{translate key="search.advancedFilters"}</summary>
			<div class="vestnik_search_filters">
				{if $searchableContexts}
					<div class="vestnik_search_filters__field vestnik_search_filters__field--series">
						<label for="searchJournal">{translate key="plugins.themes.vestnik.search.series"}</label>
						<select name="searchJournal" id="searchJournal">
							<option value="">{translate key="plugins.themes.vestnik.search.allJournals"}</option>
							{foreach from=$searchableContexts item="searchableContext"}
								<option value="{$searchableContext->id}"{if $searchJournal == $searchableContext->id} selected{/if}>{$searchableContext->name|regex_replace:'/^.*\.\s+/u':''|escape}</option>
							{/foreach}
						</select>
					</div>
				{/if}
				<div class="vestnik_search_filters__field">
					<label for="authors">{translate key="plugins.themes.vestnik.search.author"}</label>
					<input type="text" id="authors" name="authors" value="{$authors|escape}">
				</div>
				<fieldset class="vestnik_search_filters__years">
					<legend>{translate key="plugins.themes.vestnik.search.years"}</legend>
					<label for="dateFromYear">{translate key="plugins.themes.vestnik.search.yearFrom"}</label>
					<select name="dateFromYear" id="dateFromYear">
						<option value="">{translate key="plugins.themes.vestnik.search.anyYear"}</option>
						{for $year=$vestnikYearEnd to $vestnikYearStart step -1}
							<option value="{$year}"{if $fromYear == $year} selected{/if}>{$year}</option>
						{/for}
					</select>
					<label for="dateToYear">{translate key="plugins.themes.vestnik.search.yearTo"}</label>
					<select name="dateToYear" id="dateToYear">
						<option value="">{translate key="plugins.themes.vestnik.search.anyYear"}</option>
						{for $year=$vestnikYearEnd to $vestnikYearStart step -1}
							<option value="{$year}"{if $toYear == $year} selected{/if}>{$year}</option>
						{/for}
					</select>
				</fieldset>
			</div>
			{call_hook name="Templates::Search::SearchResults::AdditionalFilters"}
		</details>
	</form>

	{call_hook name="Templates::Search::SearchResults::PreResults"}

	{if $query || $authors || $dateFromYear || $dateFromMonth || $dateFromDay || $dateToYear || $dateToMonth || $dateToDay || (!$currentContext && $searchJournal) || $error}
	<section class="vestnik_search_page__results" aria-labelledby="vestnikSearchResultsTitle">
	<h2 id="vestnikSearchResultsTitle">{translate key="search.searchResults"}</h2>

	{* Сколько найдено и порядок: ссылками в строку, без отдельной панели. *}
	{if !$results->wasEmpty()}
		{assign var="byWords" value=($query || $authors)}
		{if $orderBy == 'score' && !$byWords}{assign var="activeOrder" value="publicationDate"}{else}{assign var="activeOrder" value=$orderBy}{/if}
		<div class="vestnik_search_page__summary">
			<p class="vestnik_search_page__count" role="status">
				{if $results->count > 1}
					{translate key="plugins.themes.vestnik.search.found" number=$results->count}
				{else}
					{translate key="search.searchResults.foundSingle"}
				{/if}
			</p>
			{if $results->count > 1}
				<nav class="vestnik_search_sort" aria-label="{translate|escape key="plugins.themes.vestnik.search.sort"}">
					<span>{translate key="plugins.themes.vestnik.search.sort"}:</span>
					<ul>
						{if $byWords}
							<li><a href="{url op="search" query=$query searchJournal=$searchJournal authors=$authors dateFromYear=$dateFromYear dateToYear=$dateToYear orderBy="score" orderDir="desc"}"{if $activeOrder == 'score'} aria-current="true"{/if}>{translate key="plugins.themes.vestnik.search.sortRelevance"}</a></li>
						{/if}
						<li><a href="{url op="search" query=$query searchJournal=$searchJournal authors=$authors dateFromYear=$dateFromYear dateToYear=$dateToYear orderBy="publicationDate" orderDir="desc"}"{if $activeOrder == 'publicationDate'} aria-current="true"{/if}>{translate key="plugins.themes.vestnik.search.sortNewest"}</a></li>
						<li><a href="{url op="search" query=$query searchJournal=$searchJournal authors=$authors dateFromYear=$dateFromYear dateToYear=$dateToYear orderBy="popularityAll" orderDir="desc"}"{if $activeOrder == 'popularityAll'} aria-current="true"{/if}>{translate key="plugins.themes.vestnik.search.sortPopular"}</a></li>
						<li><a href="{url op="search" query=$query searchJournal=$searchJournal authors=$authors dateFromYear=$dateFromYear dateToYear=$dateToYear orderBy="title" orderDir="asc"}"{if $activeOrder == 'title'} aria-current="true"{/if}>{translate key="plugins.themes.vestnik.search.sortTitle"}</a></li>
					</ul>
				</nav>
			{/if}
		</div>
	{/if}

	{* Результаты нумерованным списком без карточек: где вышла статья, название,
	   авторы, строка сведений, PDF и «Цитировать». *}
	{if !$results->wasEmpty()}
	<ol class="vestnik_results" start="{($results->getPage() - 1) * $results->itemsPerPage + 1}">
		{iterate from=results item=result}
			{assign var="resultArticle" value=$result.publishedSubmission}
			{assign var="resultPublication" value=$resultArticle->getCurrentPublication()}
			{assign var="resultJournal" value=$result.journal}
			{assign var="resultPath" value=$resultPublication->getData('urlPath')|default:$resultArticle->getId()}
			<li class="vestnik_result">
				{if $result.issue}
					<p class="vestnik_result__where">
						{if !$currentContext && $resultJournal}
							{assign var="resultSeries" value=$resultJournal->getLocalizedName()|regex_replace:'/^.*\.\s+/u':''}
							<span>{$resultSeries|escape}</span>
						{/if}
						<a href="{url router=PKP\core\PKPApplication::ROUTE_PAGE journal=$resultJournal->getPath() page="issue" op="view" path=$result.issue->getBestIssueId()}">{$result.issue->getIssueIdentification()|escape}</a>
					</p>
				{/if}
				{* Раздел - всегда своей строкой под выпуском: в одну строку с
				   выпуском он то помещался, то переносился, и строки статей
				   выглядели по-разному. *}
				{if $result.section && $result.section->getLocalizedTitle()}
					<p class="vestnik_result__section">{$result.section->getLocalizedTitle()|escape}</p>
				{/if}
				<h3 class="vestnik_result__title">
					<a id="article-{$resultArticle->getId()}" href="{url router=PKP\core\PKPApplication::ROUTE_PAGE journal=$resultJournal->getPath() page="article" op="view" path=$resultPath}">{$resultPublication->getLocalizedFullTitle(null, 'html')|strip_unsafe_html}</a>
				</h3>
				{assign var="resultAuthors" value=$resultPublication->getAuthorString($authorUserGroups)}
				{if $resultAuthors}
					<p class="vestnik_result__authors">{$resultAuthors|escape}</p>
				{/if}
				<p class="vestnik_result__meta">
					{if $resultPublication->getData('datePublished')}
						<span>{$resultPublication->getData('datePublished')|date_format:$dateFormatShort}</span>
					{/if}
					{if $resultPublication->getData('pages')}
						<span>{translate key="plugins.themes.vestnik.search.pages"} {$resultPublication->getData('pages')|escape}</span>
					{/if}
					{call_hook name="Templates::Vestnik::SearchResult" part="facts" article=$resultArticle}
				</p>
				<div class="vestnik_result__actions">
					{foreach from=$resultPublication->getData('galleys') item=galley}
						{if $primaryGenreIds}
							{assign var="file" value=$galley->getFile()}
							{if !$galley->getData('urlRemote') && !($file && in_array($file->getGenreId(), $primaryGenreIds))}
								{continue}
							{/if}
						{/if}
						{assign var="hasArticleAccess" value=$hasAccess}
						{if $resultJournal->getSetting('publishingMode') == APP\journal\Journal::PUBLISHING_MODE_OPEN || $resultPublication->getData('accessStatus') == APP\submission\Submission::ARTICLE_ACCESS_OPEN}
							{assign var="hasArticleAccess" value=1}
						{/if}
						{assign var="id" value="article-{$resultArticle->getId()}-galley-{$galley->getId()}"}
						{include file="frontend/objects/galley_link.tpl" parent=$resultArticle article=$resultArticle publication=$resultPublication id=$id labelledBy="{$id} article-{$resultArticle->getId()}" hasAccess=$hasArticleAccess currentJournal=$resultJournal purchaseFee=$resultJournal->getData('purchaseArticleFee') purchaseCurrency=$resultJournal->getData('currency')}
					{/foreach}
					{call_hook name="Templates::Vestnik::SearchResult" part="cite" article=$resultArticle journal=$resultJournal issue=$result.issue}
				</div>
			</li>
		{/iterate}
	</ol>
	{/if}

	{* No results found *}
	{if $results->wasEmpty()}
		<div role="status">
			{if $error}
				{include file="frontend/components/notification.tpl" type="error" message=$error|escape}
			{else}
				{* Пустой результат - обычным текстом, как на других страницах: что не
				   нашлось, что попробовать и, в серии, тот же запрос по всем сериям. *}
				<p class="vestnik_search_page__empty">
					{if $query}{translate key="plugins.themes.vestnik.search.nothingFor" query=$query|escape}{else}{translate key="search.noResults"}{/if}
				</p>
				<p class="vestnik_search_page__hint">{translate key="plugins.themes.vestnik.search.tip"}</p>
				{if $currentContext && $query}
					<p><a href="{url router=PKP\core\PKPApplication::ROUTE_PAGE journal="index" page="search" op="search" query=$query}">{translate key="plugins.themes.vestnik.search.inAllSeries"} <span aria-hidden="true">→</span></a></p>
				{/if}
			{/if}
		</div>

	{* Results pagination *}
	{else}
		<div class="cmp_pagination">
			{page_info iterator=$results}
			{page_links anchor="results" iterator=$results name="search" query=$query searchJournal=$searchJournal authors=$authors dateFromMonth=$dateFromMonth dateFromDay=$dateFromDay dateFromYear=$dateFromYear dateToMonth=$dateToMonth dateToDay=$dateToDay dateToYear=$dateToYear orderBy=$orderBy orderDir=$orderDir}
		</div>
	{/if}
	</section>
	{/if}

	{* Search Syntax Instructions *}
	{block name=searchSyntaxInstructions}{/block}
</div><!-- .page -->

{include file="frontend/components/footer.tpl"}
