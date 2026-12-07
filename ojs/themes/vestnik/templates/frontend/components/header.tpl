{**
 * Шапка журнала «Вестник ВКУ имени С. Аманжолова».
 *}
{**
 * lib/pkp/templates/frontend/components/header.tpl
 *
 * Copyright (c) 2014-2021 Simon Fraser University
 * Copyright (c) 2003-2021 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @brief Common frontend site header.
 *
 * @uses $isFullWidth bool Should this page be displayed without sidebars? This
 *       represents a page-level override, and doesn't indicate whether or not
 *       sidebars have been configured for thesite.
 *}
{strip}
	{* Determine whether a logo or title string is being displayed *}
	{assign var="showingLogo" value=true}
{/strip}
<!DOCTYPE html>
<html lang="{$currentLocale|replace:"_":"-"}" xml:lang="{$currentLocale|replace:"_":"-"}">
{if !$pageTitleTranslated}{capture assign="pageTitleTranslated"}{translate key=$pageTitle}{/capture}{/if}
{include file="frontend/components/headerHead.tpl"}
<body class="pkp_page_{$requestedPage|escape|default:"index"} pkp_op_{$requestedOp|escape|default:"index"}{if $showingLogo} has_site_logo{/if} vestnik_page--{$vestnikPageKind|escape|default:"plain"}" dir="{$currentLocaleLangDir|escape|default:"ltr"}" data-vestnik-top="{translate key="plugins.themes.vestnik.toTop"|escape}" data-vestnik-search="{url page="search" op="search"}" data-vestnik-copy="{translate key="plugins.themes.vestnik.copy"|escape}" data-vestnik-copied="{translate key="plugins.themes.vestnik.copied"|escape}" data-vestnik-copy-doi="{translate key="plugins.themes.vestnik.copyDoi"|escape}" data-vestnik-show-password="{translate key="plugins.themes.vestnik.account.showPassword"|escape}" data-vestnik-hide-password="{translate key="plugins.themes.vestnik.account.hidePassword"|escape}" data-vestnik-copy-link="{translate key="plugins.themes.vestnik.share.copyLink"|escape}">

	<div class="pkp_structure_page">

		{* Header *}
		<header class="pkp_structure_head" id="headerNavigationContainer" role="banner">
			{* Skip to content nav links *}
			{include file="frontend/components/skipLinks.tpl"}

			{* Служебная полоса *}
			<div class="vestnik_topbar">
				<div class="vestnik_topbar__inner">
					<a class="vestnik_topbar__site" href="https://www.vku.edu.kz" rel="noopener external" target="_blank">
						{translate key="plugins.themes.vestnik.universitySite"}
					</a>

					<div class="vestnik_topbar__tools">
						{assign var="localeLabels" value=["ru" => "РУС", "kk" => "ҚАЗ", "en" => "ENG"]}
						{if $currentContext}
							{assign var="contextLocales" value=$currentContext->getSupportedLocales()}
						{else}
							{assign var="contextLocales" value=$vestnikSiteLocales}
						{/if}
						{if $contextLocales && $contextLocales|@count > 1}
								<ul class="vestnik_langs" aria-label="{translate|escape key="common.language"}">
									{foreach from=$contextLocales item=locale}
										<li>
											<a href="{capture assign="localeSource"}{$baseUrl}{$smarty.server.REQUEST_URI}{/capture}{url page="user" op="setLocale" path=$locale source=$localeSource}"
												class="vestnik_langs__item{if $locale == $currentLocale} is-current{/if}"
												lang="{$locale|escape}"{if $locale == $currentLocale} aria-current="true"{/if}>
												{$localeLabels[$locale]|default:$locale|escape}
											</a>
										</li>
									{/foreach}
								</ul>
							{/if}

						{if $requestedPage !== 'search'}
							{* Поле поиска на ПК, как у Жетысу; на телефоне - ссылка ниже. На портале ищет по всем сериям. *}
							<form class="vestnik_topbar__form" role="search" method="get" action="{url page="search" op="search"}">
								<label class="pkp_screen_reader" for="vestnikTopSearch">{translate key="plugins.themes.vestnik.search.placeholder"}</label>
								<input id="vestnikTopSearch" type="search" name="query" placeholder="{translate|escape key="plugins.themes.vestnik.search.placeholder"}">
								<button type="submit"><span class="fa fa-search" aria-hidden="true"></span><span class="pkp_screen_reader">{translate key="common.search"}</span></button>
							</form>
							<a class="vestnik_topbar__search" href="{url page="search"}">
								<span class="fa fa-search" aria-hidden="true"></span>
								{translate key="common.search"}
							</a>
						{/if}

						<div class="pkp_navigation_user_wrapper" id="navigationUserWrapper">
							{load_menu name="user" id="navigationUser" ulClass="pkp_navigation_user" liClass="profile"}
						</div>
					</div>
				</div>
			</div>

			<div class="pkp_head_wrapper vestnik_head">

				<div class="pkp_site_name_wrapper">
					<button class="pkp_site_nav_toggle" type="button" aria-controls="vestnikSiteNav" aria-expanded="false">
						<span>{translate key="plugins.themes.vestnik.menu"}</span>
					</button>
					<div class="pkp_site_name vestnik_masthead">
					{capture assign="homeUrl"}
						{url page="index" router=PKP\core\PKPApplication::ROUTE_PAGE}
					{/capture}
					{if $currentContext}
						<a href="{$homeUrl}" class="vestnik_masthead__link">
							{if $displayPageHeaderLogo}
								<img class="vestnik_masthead__logo" src="{$publicFilesDir}/{$displayPageHeaderLogo.uploadName|escape:"url"}" alt="" />
							{else}
								<img class="vestnik_masthead__logo" src="{$baseUrl|escape}/plugins/themes/vestnik/assets/university-logo.svg" alt="" width="114" height="122" />
							{/if}
							<span class="vestnik_masthead__titles">
								<span class="vestnik_masthead__brand">{$vestnikTitle.brand|escape}</span>
								{if $vestnikTitle.series}
									<span class="vestnik_masthead__series">{$vestnikTitle.series|escape}</span>
								{/if}
							</span>
						</a>
					{else}
						<a href="{$homeUrl}" class="vestnik_masthead__link">
							{if $displayPageHeaderLogo}
								<img class="vestnik_masthead__logo" src="{$publicFilesDir}/{$displayPageHeaderLogo.uploadName|escape:"url"}" alt="" />
							{else}
								<img class="vestnik_masthead__logo" src="{$baseUrl|escape}/plugins/themes/vestnik/assets/university-logo.svg" alt="" width="114" height="122" />
							{/if}
							<span class="vestnik_masthead__titles">
								<span class="vestnik_masthead__brand">{$vestnikTitle.brand|escape}</span>
							</span>
						</a>
					{/if}
					</div>
				</div>

				{capture assign="primaryMenu"}
					{load_menu name="primary" id="navigationPrimary" ulClass="pkp_navigation_primary"}
				{/capture}

				<nav class="pkp_site_nav_menu" id="vestnikSiteNav" aria-label="{translate|escape key="common.navigation.site"}">
					<a id="siteNav"></a>
					<div class="pkp_navigation_primary_row">
						<div class="pkp_navigation_primary_wrapper">
							{* Primary navigation menu for current application *}
							{$primaryMenu}
						</div>
					</div>
				</nav>
			</div><!-- .pkp_head_wrapper -->
			{* Кнопка «Меню» вместо строки меню, когда меню не помещается рядом
			   с названием: без порога в пикселях, по ширине меню, названия
			   журнала (одной строкой) и шапки. *}
			{literal}
			<script>
			(function () {
				var root = document.documentElement;
				var head = document.querySelector('.vestnik_head');
				var nav = document.getElementById('vestnikSiteNav');
				if (!head || !nav) return;
				var phone = window.matchMedia('(max-width: 991px)');
				function measure() {
					var before = root.classList.contains('vestnik_nav_compact');
					var compact = phone.matches;
					var items = nav.querySelectorAll('#navigationPrimary > li > a');
					if (!compact && items.length) {
						root.classList.remove('vestnik_nav_compact');
						// Стрелки у пунктов с подменю рисует атрибут aria-haspopup
						// (его ставит скрипт темы позже): меряем вместе с ними.
						var marked = [];
						items.forEach(function (a) {
							if (a.nextElementSibling && !a.hasAttribute('aria-haspopup')) {
								a.setAttribute('aria-haspopup', 'true');
								marked.push(a);
							}
						});
						var brand = head.querySelector('.vestnik_masthead__brand');
						var logo = head.querySelector('.vestnik_masthead__logo');
						var link = head.querySelector('.vestnik_masthead__link');
						var brandWidth = 0;
						if (brand) {
							brand.style.whiteSpace = 'nowrap';
							var range = document.createRange();
							range.selectNodeContents(brand);
							brandWidth = range.getBoundingClientRect().width;
							brand.style.whiteSpace = '';
						}
						var need = nav.getBoundingClientRect().width + brandWidth
							+ (logo ? logo.getBoundingClientRect().width : 0)
							+ (link ? parseFloat(getComputedStyle(link).columnGap) || 0 : 0)
							+ (parseFloat(getComputedStyle(head).columnGap) || 0);
						marked.forEach(function (a) { a.removeAttribute('aria-haspopup'); });
						compact = need > head.clientWidth;
					}
					root.classList.toggle('vestnik_nav_compact', compact);
					if (compact !== before) {
						document.dispatchEvent(new CustomEvent('vestnik:navmode'));
					}
				}
				measure();
				var frame = 0;
				window.addEventListener('resize', function () {
					cancelAnimationFrame(frame);
					frame = requestAnimationFrame(measure);
				});
				window.addEventListener('load', measure);
				if (document.fonts && document.fonts.ready) document.fonts.ready.then(measure);
			})();
			</script>
			{/literal}
		</header><!-- .pkp_structure_head -->

		{* Wrapper for page content and sidebars *}
		{if $isFullWidth}
			{assign var=hasSidebar value=0}
		{/if}
		<div class="pkp_structure_content{if $hasSidebar} has_sidebar{/if}{if $vestnikPageKind == 'aside'} has_vestnik_aside{/if}">
			<div class="pkp_structure_main" role="main">
				<a id="pkp_content_main"></a>
