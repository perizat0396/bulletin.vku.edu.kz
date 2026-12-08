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

		{* Шапка: закреплённая полоса - герб и название, меню, инструменты
		   (язык, доступность, поиск, вход) и кнопка «Отправить статью». На
		   телефоне меню - шторка по кнопке-«бургеру». *}
		<header class="pkp_structure_head vh" id="headerNavigationContainer" role="banner">
			{include file="frontend/components/skipLinks.tpl"}
			{* Верхняя строка: сайт университета слева; справа доступность, поиск,
			   язык и вход. Нижняя строка: герб, название и основное меню. *}
			<div class="vh__top">
				<div class="vh__wrap">
					<ul class="vh__contacts">
						<li><a class="vh__univ vh__univ--top" href="https://www.vku.edu.kz" rel="noopener external" target="_blank"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 10 12 4l9 6M5 10v9h14v-9M9 19v-5h6v5" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>{translate key="plugins.themes.vestnik.universitySite"}</a></li>
						{if $currentContext && $currentContext->getData('contactEmail')}
							{assign var="vhEmail" value=$currentContext->getData('contactEmail')}
							<li><a href="mailto:{$vhEmail|escape}"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2" fill="none" stroke="currentColor" stroke-width="2"/><path d="m4 7 8 6 8-6" fill="none" stroke="currentColor" stroke-width="2"/></svg>{$vhEmail|escape}</a></li>
						{/if}
					</ul>
					<div class="vh__tools">
						<a class="vh__icon vh__search" href="{url page="search"}" title="{translate|escape key="common.search"}">
							<span class="fa fa-search" aria-hidden="true"></span>
							<span class="pkp_screen_reader">{translate key="common.search"}</span>
						</a>
					{assign var="localeLabels" value=["ru" => "РУС", "kk" => "ҚАЗ", "en" => "ENG"]}
					{if $currentContext}
						{assign var="contextLocales" value=$currentContext->getSupportedLocales()}
					{else}
						{assign var="contextLocales" value=$vestnikSiteLocales}
					{/if}
					{if $contextLocales && $contextLocales|@count > 1}
						<div class="vestnik_lang" data-vestnik-lang>
							<button type="button" class="vestnik_lang__toggle" aria-haspopup="true" aria-expanded="false" aria-controls="vestnikLangList" title="{translate|escape key="common.language"}: {$localeLabels[$currentLocale]|default:$currentLocale|escape}">
								<svg class="vestnik_lang__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.8 3 2.8 15 0 18M12 3c-2.8 3-2.8 15 0 18"/></svg>
								<span class="vestnik_lang__current">{$localeLabels[$currentLocale]|default:$currentLocale|escape}</span>
								<span class="pkp_screen_reader">{translate key="common.language"}</span>
							</button>
							<ul class="vestnik_lang__list" id="vestnikLangList" hidden>
								{foreach from=$contextLocales item=locale}
									<li>
										<a href="{capture assign="localeSource"}{$baseUrl}{$smarty.server.REQUEST_URI}{/capture}{url page="user" op="setLocale" path=$locale source=$localeSource}"
										lang="{$locale|escape}"{if $locale == $currentLocale} aria-current="true"{/if}>
										{$localeLabels[$locale]|default:$locale|escape}
										</a>
									</li>
								{/foreach}
							</ul>
						</div>
					{/if}

					<div class="vestnik_a11y" data-vestnik-a11y>
						<button type="button" class="vestnik_a11y__toggle" aria-expanded="false" aria-controls="vestnikA11yPanel" title="{translate|escape key="plugins.themes.vestnik.a11y.button"}">
							<svg class="vestnik_a11y__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M1.5 12S5.5 5 12 5s10.5 7 10.5 7-4 7-10.5 7S1.5 12 1.5 12z"/><circle cx="12" cy="12" r="3"/></svg>
							<span class="vestnik_a11y__label">{translate key="plugins.themes.vestnik.a11y.button"}</span>
						</button>
						<div class="vestnik_a11y__panel" id="vestnikA11yPanel" role="dialog" aria-label="{translate|escape key="plugins.themes.vestnik.a11y.title"}" hidden>
							<h2>{translate key="plugins.themes.vestnik.a11y.title"}</h2>
							<fieldset class="vestnik_a11y__group"><legend class="vestnik_a11y__legend">{translate key="plugins.themes.vestnik.a11y.fontSize"}</legend>
								<div class="vestnik_a11y__row">
									<button type="button" class="vestnik_a11y__btn" data-a11y="font" data-value="0" aria-pressed="true">A</button>
									<button type="button" class="vestnik_a11y__btn" data-a11y="font" data-value="1" aria-pressed="false" style="font-size:1.1em">A+</button>
									<button type="button" class="vestnik_a11y__btn" data-a11y="font" data-value="2" aria-pressed="false" style="font-size:1.25em">A++</button>
									<button type="button" class="vestnik_a11y__btn" data-a11y="font" data-value="3" aria-pressed="false" style="font-size:1.4em">A+++</button>
								</div>
							</fieldset>
							<fieldset class="vestnik_a11y__group"><legend class="vestnik_a11y__legend">{translate key="plugins.themes.vestnik.a11y.colors"}</legend>
								<div class="vestnik_a11y__row">
									<button type="button" class="vestnik_a11y__btn" data-a11y="contrast" data-value="" aria-pressed="true">{translate key="plugins.themes.vestnik.a11y.normal"}</button>
									<button type="button" class="vestnik_a11y__btn" data-a11y="contrast" data-value="dark" aria-pressed="false">{translate key="plugins.themes.vestnik.a11y.dark"}</button>
									<button type="button" class="vestnik_a11y__btn" data-a11y="contrast" data-value="yellow" aria-pressed="false">{translate key="plugins.themes.vestnik.a11y.yellow"}</button>
									<button type="button" class="vestnik_a11y__btn" data-a11y="contrast" data-value="light" aria-pressed="false">{translate key="plugins.themes.vestnik.a11y.light"}</button>
								</div>
							</fieldset>
							<fieldset class="vestnik_a11y__group"><legend class="vestnik_a11y__legend">{translate key="plugins.themes.vestnik.a11y.more"}</legend>
								<div class="vestnik_a11y__row">
									<button type="button" class="vestnik_a11y__btn" data-a11y="toggle" data-value="spacing" aria-pressed="false">{translate key="plugins.themes.vestnik.a11y.spacing"}</button>
									<button type="button" class="vestnik_a11y__btn" data-a11y="toggle" data-value="font-sans" aria-pressed="false">{translate key="plugins.themes.vestnik.a11y.sans"}</button>
									<button type="button" class="vestnik_a11y__btn" data-a11y="toggle" data-value="links" aria-pressed="false">{translate key="plugins.themes.vestnik.a11y.links"}</button>
									<button type="button" class="vestnik_a11y__btn" data-a11y="toggle" data-value="images" aria-pressed="false">{translate key="plugins.themes.vestnik.a11y.grayImages"}</button>
									<button type="button" class="vestnik_a11y__btn" data-a11y="toggle" data-value="noimages" aria-pressed="false">{translate key="plugins.themes.vestnik.a11y.noImages"}</button>
									<button type="button" class="vestnik_a11y__btn" data-a11y="toggle" data-value="motion" aria-pressed="false">{translate key="plugins.themes.vestnik.a11y.noMotion"}</button>
									<button type="button" class="vestnik_a11y__btn" data-a11y="speak" aria-pressed="false">{translate key="plugins.themes.vestnik.a11y.speak"}</button>
								</div>
							</fieldset>
							<button type="button" class="vestnik_a11y__btn vestnik_a11y__reset" data-a11y="reset">{translate key="plugins.themes.vestnik.a11y.reset"}</button>
						</div>
					</div>

						<div class="vh__user vh__user--bar">
							{load_menu name="user" id="navigationUser" ulClass="pkp_navigation_user" liClass="profile"}
						</div>
					{* На главной «Вестника» кнопка стоит в нижней строке, в сериях - в верхней. *}
					{if $currentContext}<a class="vh__cta vh__cta--bar" href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="about" op="submissions"}">{translate key="plugins.themes.vestnik.action.submit"}</a>{/if}
					</div>
				</div>
			</div>

			<div class="vh__main">
				<div class="vh__wrap">
					{* Название издания ведёт на главную всего «Вестника» - портал со всеми сериями. *}{capture assign="homeUrl"}{url journal="index" page="index" router=PKP\core\PKPApplication::ROUTE_PAGE}{/capture}
					<a href="{$homeUrl}" class="vh__brand">
						{if $displayPageHeaderLogo}
							<img class="vh__logo" src="{$publicFilesDir}/{$displayPageHeaderLogo.uploadName|escape:"url"}" alt="" />
						{else}
							<img class="vh__logo" src="{$baseUrl|escape}/plugins/themes/vestnik/assets/cover/logo.png" alt="" />
						{/if}
						<span class="vh__title">
							<span class="vh__brandname">{translate key="plugins.themes.vestnik.header.brand"}</span>
							{if $vestnikTitle.series}<span class="vh__series">{$vestnikTitle.series|escape}</span>{/if}
						</span>
					</a>

					{capture assign="primaryMenu"}
						{load_menu name="primary" id="navigationPrimary" ulClass="pkp_navigation_primary"}
					{/capture}

					<nav class="vh__nav" id="vestnikSiteNav" aria-label="{translate|escape key="common.navigation.site"}">
						<a id="siteNav"></a>
						{$primaryMenu}
						<div class="vh__drawer_extra">
							<a class="vh__cta" href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="about" op="submissions"}">{translate key="plugins.themes.vestnik.action.submit"} <span aria-hidden="true">&rarr;</span></a>
							<div class="vh__user vh__user--drawer">
								{load_menu name="user" id="navigationUserDrawer" ulClass="pkp_navigation_user" liClass="profile"}
							</div>
							<a class="vh__univ" href="https://www.vku.edu.kz" rel="noopener external" target="_blank">{translate key="plugins.themes.vestnik.universitySite"} &nearr;</a>
						</div>
					</nav>

					{if !$currentContext}<a class="vh__cta vh__cta--main" href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="about" op="submissions"}">{translate key="plugins.themes.vestnik.action.submit"}</a>{/if}

					<button class="vh__burger" type="button" aria-expanded="false" aria-controls="vestnikSiteNav">
						<span class="vh__burger_lines" aria-hidden="true"></span>
						<span class="pkp_screen_reader">{translate key="plugins.themes.vestnik.menu"}</span>
					</button>
				</div>
			</div>
		</header><!-- .pkp_structure_head -->

		{* Wrapper for page content and sidebars *}
		{if $isFullWidth}
			{assign var=hasSidebar value=0}
		{/if}
		<div class="pkp_structure_content{if $hasSidebar} has_sidebar{/if}{if $vestnikPageKind == 'aside'} has_vestnik_aside{/if}">
			<div class="pkp_structure_main" role="main">
				<a id="pkp_content_main"></a>
