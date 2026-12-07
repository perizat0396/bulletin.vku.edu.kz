{**
 * Строка объявления: дата словами, заголовок-ссылка; в полном виде - ещё
 * краткий текст и «Читать полностью».
 *
 * @uses $item объявление (PKP\announcement\Announcement)
 * @uses $heading уровень заголовка (h2 в списке, h3 в блоке)
 * @uses $compact только дата и заголовок
 *}
{capture assign="vestnikAnnouncementUrl"}{url router=PKP\core\PKPApplication::ROUTE_PAGE page="announcement" op="view" path=$item->id}{/capture}
<li>
	<article class="vestnik_announcements__item">
		<p class="vestnik_announcements__date"><time datetime="{$item->datePosted->format('Y-m-d')}">{$item->datePosted|vestnik_date}</time></p>
		<{$heading}><a href="{$vestnikAnnouncementUrl}">{$item->getLocalizedData('title')|escape}</a></{$heading}>
		{if !$compact}
			{if $item->getLocalizedData('descriptionShort')}
				<div class="vestnik_announcements__summary">{$item->getLocalizedData('descriptionShort')|strip_unsafe_html}</div>
			{/if}
			<a class="vestnik_announcements__more" href="{$vestnikAnnouncementUrl}">{translate key="plugins.themes.vestnik.announcements.readMore"}<span class="pkp_screen_reader">: {$item->getLocalizedData('title')|escape}</span> <span aria-hidden="true">→</span></a>
		{/if}
	</article>
</li>
