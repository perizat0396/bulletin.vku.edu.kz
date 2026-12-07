{**
 * «Разделы журнала» в боковой колонке - из того же меню, что шапка и подвал
 * (load_menu name="primary" path=этот шаблон), поэтому всегда совпадают с ним.
 *
 * @uses $navigationMenu меню primary с деревом пунктов (menuTree)
 *}
{if $navigationMenu}
	<ul class="vestnik_aside_menu">
		{foreach item=item from=$navigationMenu->menuTree}
			{if !$item->navigationMenuItem->getIsDisplayed()}
				{continue}
			{/if}
			{if $item->navigationMenuItem->getIsChildVisible()}
				<li>
					<details class="vestnik_aside_group">
						<summary>{$item->navigationMenuItem->getLocalizedTitle()}</summary>
						<ul>
							{foreach item=child from=$item->children}
								{if $child->navigationMenuItem->getIsDisplayed()}
									<li><a href="{$child->navigationMenuItem->getUrl()}">{$child->navigationMenuItem->getLocalizedTitle()}</a></li>
								{/if}
							{/foreach}
						</ul>
					</details>
				</li>
			{else}
				<li><a href="{$item->navigationMenuItem->getUrl()}">{$item->navigationMenuItem->getLocalizedTitle()}</a></li>
			{/if}
		{/foreach}
	</ul>
{/if}
