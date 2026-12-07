{**
 * Архив серии в двух видах: «Выпуски» - плитки по годам, как на главной серии
 * (крупный номер, том, статьи, дата, PDF выпуска); «Статьи» - строки как в
 * результатах поиска (выпуск и раздел, авторы, дата, страницы, DOI, язык,
 * просмотры, PDF и «Цитировать»).
 *}
{capture assign="pageTitle"}
	{if $prevPage}
		{translate key="archive.archivesPageNumber" pageNumber=$prevPage+1}
	{else}
		{translate key="archive.archives"}
	{/if}
{/capture}
{include file="frontend/components/header.tpl" pageTitleTranslated=$pageTitle}

<div class="page page_issue_archive vestnik_archive_page">
	{include file="frontend/components/breadcrumbs.tpl" currentTitle=$pageTitle}
	<h1>{$pageTitle|escape}</h1>

	{* Вкладки «Выпуски» и «Статьи». Обычные ссылки:
	   вкладка «Статьи» - тот же адрес с ?view=articles, работает без скрипта. *}
	<nav class="vestnik_archive_tabs" aria-label="{translate|escape key="archive.archives"}">
		<a href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="issue" op="archive"}"{if $vestnikArchiveView != 'articles'} aria-current="page"{/if}>{translate key="plugins.themes.vestnik.archive.tabIssues"}</a>
		<a href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="issue" op="archive" params=["view" => "articles"]}"{if $vestnikArchiveView == 'articles'} aria-current="page"{/if}>{translate key="plugins.themes.vestnik.archive.tabArticles"}</a>
	</nav>

	{if $vestnikArchiveView == 'articles'}
		{if empty($vestnikArchiveArticles)}
			<p class="vestnik_archive_page__empty">{translate key="plugins.themes.vestnik.archive.articlesEmpty"}</p>
		{else}
			{if $vestnikArchiveArticles|@count > 1}
				<nav class="vestnik_archive_page__years" aria-label="{translate|escape key="plugins.themes.vestnik.archive.tabArticles"}">
					{foreach from=$vestnikArchiveArticles key=articleYear item=yearArticles}
						{if $articleYear}<a href="#articles-year-{$articleYear|escape}">{$articleYear|escape} <span>{$yearArticles|@count}</span></a>{/if}
					{/foreach}
				</nav>
			{/if}
			{foreach from=$vestnikArchiveArticles key=articleYear item=yearArticles}
				<section class="vestnik_archive_year"{if $articleYear} id="articles-year-{$articleYear|escape}"{/if}>
					{if $articleYear}<h2>{$articleYear|escape} <span class="vestnik_archive_year__count">{translate key="plugins.themes.vestnik.tile.articles" number=$yearArticles|@count}</span></h2>{/if}
					<ol class="vestnik_results vestnik_results--plain">
						{foreach from=$yearArticles item=archiveArticle}
							{assign var="resultArticle" value=$archiveArticle.article}
							{assign var="resultPublication" value=$archiveArticle.publication}
							<li class="vestnik_result">
								{if $archiveArticle.issue}
									<p class="vestnik_result__where">
										<a href="{$archiveArticle.issueUrl|escape}">{$archiveArticle.issue|escape}</a>
									</p>
								{/if}
								{if $archiveArticle.section}
									<p class="vestnik_result__section">{$archiveArticle.section|escape}</p>
								{/if}
								<h3 class="vestnik_result__title"><a href="{$archiveArticle.url|escape}">{$archiveArticle.title|escape}</a></h3>
								{if $archiveArticle.authors}<p class="vestnik_result__authors">{$archiveArticle.authors|escape}</p>{/if}
								<p class="vestnik_result__meta">
									{if $archiveArticle.dateText}<span><time datetime="{$archiveArticle.date|date_format:"%Y-%m-%d"}">{$archiveArticle.dateText|escape}</time></span>{/if}
									{if $archiveArticle.pages}<span>{translate key="plugins.themes.vestnik.search.pages"} {$archiveArticle.pages|escape}</span>{/if}
									{call_hook name="Templates::Vestnik::SearchResult" part="facts" article=$resultArticle}
								</p>
								<div class="vestnik_result__actions">
									{foreach from=$resultPublication->getData('galleys') item=galley}
										{assign var="hasArticleAccess" value=$hasAccess}
										{if $currentJournal->getSetting('publishingMode') == APP\journal\Journal::PUBLISHING_MODE_OPEN || $resultPublication->getData('accessStatus') == APP\submission\Submission::ARTICLE_ACCESS_OPEN}
											{assign var="hasArticleAccess" value=1}
										{/if}
										{assign var="id" value="archive-article-{$resultArticle->getId()}-galley-{$galley->getId()}"}
										{include file="frontend/objects/galley_link.tpl" parent=$resultArticle article=$resultArticle publication=$resultPublication id=$id hasAccess=$hasArticleAccess purchaseFee=$currentJournal->getData('purchaseArticleFee') purchaseCurrency=$currentJournal->getData('currency')}
									{/foreach}
									{call_hook name="Templates::Vestnik::SearchResult" part="cite" article=$resultArticle journal=$currentJournal issue=$archiveArticle.issueObject}
								</div>
							</li>
						{/foreach}
					</ol>
				</section>
			{/foreach}
		{/if}
	{elseif empty($issues)}
		<p class="vestnik_archive_page__empty">{translate key="plugins.themes.vestnik.recentIssues.empty"}</p>
	{else}
		{* Годы и порядок внутри года готовит тема (addIssuePagesData): ядро
		   сортирует по дате публикации, и год мог встретиться дважды. *}
		{if $vestnikArchiveYears|@count > 1}
			<nav class="vestnik_archive_page__years" aria-label="{translate|escape key="archive.archives"}">
				{foreach from=$vestnikArchiveYears key=archiveYear item=yearIssues}
					{if $archiveYear}<a href="#archive-year-{$archiveYear|escape}">{$archiveYear|escape} <span>{$yearIssues|@count}</span></a>{/if}
				{/foreach}
			</nav>
		{/if}

		{foreach from=$vestnikArchiveYears key=archiveYear item=yearIssues}
			<section class="vestnik_archive_year"{if $archiveYear} id="archive-year-{$archiveYear|escape}"{/if}>
				{if $archiveYear}<h2>{$archiveYear|escape} <span class="vestnik_archive_year__count">{translate key="plugins.themes.vestnik.archive.issuesCount" number=$yearIssues|@count}</span></h2>{/if}
				<ul class="vestnik_tiles__list vestnik_archive_tiles">
					{foreach from=$yearIssues item=archiveIssue}
						{include file="frontend/components/vestnikIssueTile.tpl" tileIssue=$archiveIssue tileData=$vestnikIssueTiles[$archiveIssue->getId()] tileDate=$vestnikIssueDates[$archiveIssue->getId()]}
					{/foreach}
				</ul>
			</section>
		{/foreach}

		{if $prevPage > 1}
			{capture assign=prevUrl}{url router=PKP\core\PKPApplication::ROUTE_PAGE page="issue" op="archive" path=$prevPage}{/capture}
		{elseif $prevPage === 1}
			{capture assign=prevUrl}{url router=PKP\core\PKPApplication::ROUTE_PAGE page="issue" op="archive"}{/capture}
		{/if}
		{if $nextPage}
			{capture assign=nextUrl}{url router=PKP\core\PKPApplication::ROUTE_PAGE page="issue" op="archive" path=$nextPage}{/capture}
		{/if}
		{include
			file="frontend/components/pagination.tpl"
			prevUrl=$prevUrl
			nextUrl=$nextUrl
			showingStart=$showingStart
			showingEnd=$showingEnd
			total=$total
		}
	{/if}
</div>

{include file="frontend/components/footer.tpl"}
