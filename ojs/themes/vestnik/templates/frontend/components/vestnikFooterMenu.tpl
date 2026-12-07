{**
 * Навигация подвала серии - из того же меню, что шапка (load_menu
 * name="primary" path=этот шаблон), поэтому подвал и шапка всегда совпадают, в
 * том числе после правки меню в настройках OJS.
 *
 * @uses $navigationMenu меню primary с деревом пунктов (menuTree)
 *}
{if $navigationMenu}
	{foreach item=group from=$navigationMenu->menuTree}
		{if $group->navigationMenuItem->getIsDisplayed() && $group->navigationMenuItem->getIsChildVisible()}
			<nav class="vestnik_footer_col" aria-labelledby="vestnikFooterMenu{$group@iteration}">
				<h2 id="vestnikFooterMenu{$group@iteration}">{$group->navigationMenuItem->getLocalizedTitle()}</h2>
				<ul>
					{foreach item=child from=$group->children}
						{if $child->navigationMenuItem->getIsDisplayed()}
							<li><a href="{$child->navigationMenuItem->getUrl()}">{$child->navigationMenuItem->getLocalizedTitle()}</a></li>
						{/if}
					{/foreach}
				</ul>
			</nav>
		{/if}
	{/foreach}

	<nav class="vestnik_footer_col" aria-labelledby="vestnikFooterNavigation">
		<h2 id="vestnikFooterNavigation">{translate key="plugins.themes.vestnik.footer.navigation"}</h2>
		<ul>
			<li><a href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="index"}">{translate key="plugins.themes.vestnik.footer.home"}</a></li>
			{foreach item=item from=$navigationMenu->menuTree}
				{if $item->navigationMenuItem->getIsDisplayed() && !$item->navigationMenuItem->getIsChildVisible()}
					<li><a href="{$item->navigationMenuItem->getUrl()}">{$item->navigationMenuItem->getLocalizedTitle()}</a></li>
				{/if}
			{/foreach}
			<li><a href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="search"}">{translate key="plugins.themes.vestnik.action.search"}</a></li>
			<li><a href="{url journal="index"}">{translate key="plugins.themes.vestnik.action.allJournals"}</a></li>
		</ul>
	</nav>
{/if}
