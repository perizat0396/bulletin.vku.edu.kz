{**
 * Страница текущего или архивного выпуска.
 *}
{include file="frontend/components/header.tpl" pageTitleTranslated=$issueIdentification}

<div class="page page_issue vestnik_issue_page">
	{if !$issue}
		{include file="frontend/components/breadcrumbs_issue.tpl" currentTitleKey="current.noCurrentIssue"}
		<h1>{translate key="current.noCurrentIssue"}</h1>
		{include file="frontend/components/notification.tpl" type="warning" messageKey="current.noCurrentIssueDesc"}
	{else}
		{include file="frontend/components/breadcrumbs_issue.tpl" currentTitle=$issueIdentification}
		{assign var="vestnikIssueArticleCount" value=0}
		{foreach from=$publishedSubmissions item=section}
			{foreach from=$section.articles item=article}
				{assign var="vestnikIssueArticleCount" value=$vestnikIssueArticleCount+1}
			{/foreach}
		{/foreach}
		{* Баннер выпуска как на главной: обложка, номер, цифры, кнопки. *}
		{assign var="issueCover" value=$issue->getLocalizedCoverImageUrl()}
		<section class="current_issue vestnik_current vestnik_issue_banner">
			<div class="vestnik_current__banner">
				<span class="vestnik_current__cover">
					{if $issueCover}
						<img src="{$issueCover|escape}" alt="{$issue->getLocalizedCoverImageAltText()|escape|default:''}">
					{else}
						{assign var="issueNumber" value=$issue->getIssueIdentification(['showTitle' => false])}
						{include file="frontend/components/vestnikCover.tpl" mini=true label=$issueNumber series=$vestnikTitle.series}
					{/if}
				</span>
				<div class="vestnik_current__info">
					<p class="vestnik_current__kicker">{$vestnikTitle.series|escape}</p>
					<h1 class="vestnik_current__title">{$issueIdentification|escape}</h1>
					<ul class="vestnik_current__stats">
						{if $vestnikIssueDate}
							<li><b>{$vestnikIssueDate|escape}</b><span>{translate key="submissions.published"}</span></li>
						{/if}
						<li><b>{$vestnikIssueArticleCount}</b><span>{translate key="plugins.themes.vestnik.issue.articles"}</span></li>
						{if $vestnikIssueStats}
							<li><b>{$vestnikIssueStats.views}</b><span>{translate key="plugins.themes.vestnik.metrics.views"}</span></li>
							<li><b>{$vestnikIssueStats.downloads}</b><span>{translate key="plugins.themes.vestnik.metrics.downloads"}</span></li>
						{/if}
					</ul>
					{if $issue->hasDescription()}
						<div class="vestnik_current__description">{$issue->getLocalizedDescription()|strip_unsafe_html}</div>
					{/if}
					<div class="vestnik_current__buttons">
						{foreach from=$issueGalleys item=galley}
							<a class="vestnik_current__primary" href="{url page="issue" op="view" path=$issue->getBestIssueId()|to_array:$galley->getBestGalleyId()}">{translate key="plugins.themes.vestnik.issue.download"} {$galley->getGalleyLabel()|escape}</a>
						{/foreach}
						<a href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="issue" op="archive"}">{translate key="plugins.themes.vestnik.action.archive"}</a>
					</div>
				</div>
			</div>
			<h2 class="vestnik_current__toc">{translate key="plugins.themes.vestnik.issue.contents"}</h2>
			{include file="frontend/objects/issue_toc.tpl"}

			{* Соседние выпуски: листать номера, не возвращаясь в архив. *}
			{if $vestnikIssueNav.prev || $vestnikIssueNav.next}
				<nav class="vestnik_issue_nav" aria-label="{translate|escape key="plugins.themes.vestnik.issue.neighbours"}">
					{if $vestnikIssueNav.prev}
						<a class="vestnik_issue_nav__prev" href="{$vestnikIssueNav.prev.url|escape}" rel="prev"><span>{translate key="plugins.themes.vestnik.issue.prev"}</span> {$vestnikIssueNav.prev.label|escape}</a>
					{/if}
					{if $vestnikIssueNav.next}
						<a class="vestnik_issue_nav__next" href="{$vestnikIssueNav.next.url|escape}" rel="next"><span>{translate key="plugins.themes.vestnik.issue.next"}</span> {$vestnikIssueNav.next.label|escape}</a>
					{/if}
				</nav>
			{/if}
		</section>
	{/if}
</div>

{include file="frontend/components/footer.tpl"}
