{**
 * Плитка выпуска: крупный номер, том и год, название, число статей, дата и
 * ссылка на PDF всего выпуска.
 *
 * @uses $tileIssue Issue выпуск
 * @uses $tileData array{articles: int, galleyId: ?string|int} из VestnikThemePlugin::issueTiles()
 * @uses $tileDate string дата выпуска словами (если нет - короткий формат OJS)
 *}
{assign var="tileCover" value=$tileIssue->getLocalizedCoverImageUrl()}
{capture assign="tileUrl"}{url router=PKP\core\PKPApplication::ROUTE_PAGE page="issue" op="view" path=$tileIssue->getBestIssueId()}{/capture}
<li class="vestnik_tile">
	<a class="vestnik_tile__link" href="{$tileUrl|escape}">
		{if $tileCover}
			<img class="vestnik_tile__image" src="{$tileCover|escape}" alt="">
		{/if}
		<span class="vestnik_tile__number">№ {$tileIssue->getNumber()|escape}</span>
		<span class="vestnik_tile__volume">{translate key="plugins.themes.vestnik.tile.volume" volume=$tileIssue->getVolume()} · {$tileIssue->getYear()|escape}</span>
	</a>
	{if $tileIssue->getLocalizedTitle()}<span class="vestnik_tile__title">{$tileIssue->getLocalizedTitle()|escape}</span>{/if}
	<span class="vestnik_tile__meta">
		{if $tileData.articles}<span>{translate key="plugins.themes.vestnik.tile.articles" number=$tileData.articles}</span>{/if}
		{if $tileDate}
			<span>{$tileDate|escape}</span>
		{elseif $tileIssue->getData('datePublished')}
			<span>{$tileIssue->getData('datePublished')|date_format:$dateFormatShort}</span>
		{/if}
	</span>
	{if $tileData.galleyId}
		<a class="vestnik_tile__pdf" href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="issue" op="view" path=$tileIssue->getBestIssueId()|to_array:$tileData.galleyId}">{translate key="plugins.themes.vestnik.tile.pdf"}</a>
	{/if}
</li>
