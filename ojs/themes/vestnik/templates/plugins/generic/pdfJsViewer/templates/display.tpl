{**
 * Просмотр PDF статьи или всего выпуска - шаблон модуля pdfJsViewer с правками
 * темы «Вестник» (при обновлении OJS сверять с
 * plugins/generic/pdfJsViewer/templates/display.tpl):
 *   - под названием - серия и выпуск: по прямой ссылке на PDF читатель видит,
 *     откуда файл;
 *   - на кнопке «Скачать» - размер файла, как на кнопках PDF по всему сайту
 *     (хук Templates::Vestnik::GalleySize);
 *   - на телефоне вместо тесного встроенного просмотрщика сначала большая
 *     кнопка «Скачать PDF» (телефон откроет файл своей программой) и ссылка
 *     «Открыть здесь» для встроенного просмотра.
 *
 * @uses $issue Issue выпуск
 * @uses $submission Submission статья (нет, если это PDF всего выпуска)
 * @uses $galley ArticleGalley|IssueGalley файл
 *}
<!DOCTYPE html>
<html lang="{$currentLocale|replace:"_":"-"}" xml:lang="{$currentLocale|replace:"_":"-"}">
<head>
	<meta http-equiv="Content-Type" content="text/html; charset={$defaultCharset|escape}" />
	<meta name="viewport" content="width=device-width, initial-scale=1.0" />
	<title>
	{if $isTitleHtml}
		{translate key="article.pageTitle" title=$title|strip_tags|escape}
	{else}
		{translate key="article.pageTitle" title=$title|escape}
	{/if}
	</title>

	{load_header context="frontend" headers=$headers}
	{load_stylesheet context="frontend" stylesheets=$stylesheets}
	{load_script context="frontend" scripts=$scripts}
</head>
<body class="pkp_page_{$requestedPage|escape} pkp_op_{$requestedOp|escape} vestnik_pdf_page">

	{* Серия без названия журнала и выпуск - вторая строка шапки. *}
	{capture assign="vestnikPdfSource"}{strip}
		{if $currentContext}{$currentContext->getLocalizedName()|regex_replace:'/^.*\.\s+/u':''|escape}{/if}
		{if $submission && $issue} · {$issue->getIssueIdentification()|escape}{/if}
	{/strip}{/capture}
	{capture assign="vestnikPdfSize"}{call_hook name="Templates::Vestnik::GalleySize" galley=$galley}{/capture}

	{* Header wrapper *}
	<header class="header_view">

		<a href="{$parentUrl}" class="return">
			<span class="pkp_screen_reader">
				{if $issue && !$submission}
					{translate key="issue.return"}
				{else}
					{translate key="article.return"}
				{/if}
			</span>
		</a>

		<a href="{$parentUrl}" class="title vestnik_pdf_title">
			<span class="vestnik_pdf_title__main">
				{if $isTitleHtml}
					{$title|strip_unsafe_html}
				{else}
					{$title|escape}
				{/if}
			</span>
			{if $vestnikPdfSource|trim}
				<span class="vestnik_pdf_title__source">{$vestnikPdfSource}</span>
			{/if}
		</a>

		<a href="{$pdfUrl}" class="download" download="download">
			<span class="label">
				{translate key="common.download"}
			</span>
			{$vestnikPdfSize}
			<span class="pkp_screen_reader">
				{translate key="common.downloadPdf"}
			</span>
		</a>

	</header>

	<script type="text/javascript">
		// Creating iframe's src in JS instead of Smarty so that EZProxy-using sites can find our domain in $pdfUrl and do their rewrites on it.
		$(document).ready(function() {ldelim}
			var urlBase = "{$pluginUrl}/pdf.js/web/viewer.html?file=";
			var pdfUrl = {$pdfUrl|json_encode:JSON_UNESCAPED_SLASHES};
			$("#pdfCanvasContainer > iframe").attr("src", urlBase + encodeURIComponent(pdfUrl));
			{* На телефоне - «Открыть здесь» показывает встроенный просмотр. *}
			$(".vestnik_pdf_mobile__inline").on("click", function() {ldelim}
				$("body").addClass("vestnik_pdf_inline");
			{rdelim});
		{rdelim});
	</script>

	<div id="pdfCanvasContainer" class="galley_view{if !$isLatestPublication} galley_view_with_notice{/if}">
		{if !$isLatestPublication}
			<div class="galley_view_notice">
				<div class="galley_view_notice_message" role="alert">
					{$datePublished}
				</div>
			</div>
		{/if}

		{* Только на телефоне (стили): скачать файл или открыть здесь. *}
		<div class="vestnik_pdf_mobile">
			<p class="vestnik_pdf_mobile__title">
				{if $isTitleHtml}{$title|strip_unsafe_html}{else}{$title|escape}{/if}
			</p>
			{if $vestnikPdfSource|trim}<p class="vestnik_pdf_mobile__source">{$vestnikPdfSource}</p>{/if}
			<a class="vestnik_pdf_mobile__download" href="{$pdfUrl}" download="download">{translate key="common.downloadPdf"}{$vestnikPdfSize}</a>
			<button type="button" class="vestnik_pdf_mobile__inline">{translate key="plugins.themes.vestnik.pdf.openHere"}</button>
		</div>

		<iframe src="" width="100%" height="100%" style="min-height: 500px;" title="{$galleyTitle|escape}" allow="fullscreen" webkitallowfullscreen="webkitallowfullscreen"></iframe>
	</div>
	{call_hook name="Templates::Common::Footer::PageFooter"}
</body>
</html>
