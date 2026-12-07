{**
 * plugins/themes/vestnik/templates/frontend/components/vestnikAside.tpl
 *
 * Боковая колонка: «Разделы журнала» - всё
 * меню шапки с раскрывающимися группами (vestnikAsideMenu.tpl) - и самые
 * читаемые статьи.
 *
 * @uses $vestnikMostRead самые читаемые статьи (из VestnikThemePlugin)
 *}
<section class="vestnik_aside_links">
	<h2>{translate key="plugins.themes.vestnik.aside.title"}</h2>
	{load_menu name="primary" path="frontend/components/vestnikAsideMenu.tpl" id="vestnikAsideMenu"}
</section>

{if $vestnikMostRead}
	<section class="vestnik_most_read">
		<h2>{translate key="plugins.themes.vestnik.mostRead"}</h2>
		<ol>
			{foreach from=$vestnikMostRead item=article}
				<li>
					<a href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="article" op="view" path=$article.id}">{$article.title|escape}</a>
					<span class="vestnik_most_read__views">{translate key="plugins.themes.vestnik.mostRead.views"}: {$article.views}</span>
				</li>
			{/foreach}
		</ol>
	</section>
{/if}
