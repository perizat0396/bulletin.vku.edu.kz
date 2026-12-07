{**
 * Объявление целиком - в общем виде страниц: дата словами подписью над
 * заголовком, краткий текст серой вводной строкой (если есть полный текст),
 * текст в одну колонку 52rem, «Другие объявления» журнала (три последних, той
 * же строкой, что в списке) и «Смотрите также».
 *
 * @uses $vestnikOtherAnnouncements другие объявления (из VestnikThemePlugin)
 *}
<article class="obj_announcement_full vestnik_announcement_full">
	<p class="vestnik_announcements__date"><time datetime="{$announcement->datePosted->format('Y-m-d')}">{$announcement->datePosted|vestnik_date}</time></p>
	<h1>{$announcement->getLocalizedData('title')|escape}</h1>
	{if $announcement->getLocalizedData('description') && $announcement->getLocalizedData('descriptionShort')}
		<div class="vestnik_policy_lead">{$announcement->getLocalizedData('descriptionShort')|strip_unsafe_html}</div>
	{/if}
	{if $announcement->image}
		<img
			class="obj_announcement_full_image"
			src="{$announcement->imageUrl}"
			alt="{$announcement->imageAltText}"
		/>
	{/if}
	<div class="vestnik_announcement_full__text">
		{if $announcement->getLocalizedData('description')}
			{$announcement->getLocalizedData('description')|strip_unsafe_html}
		{else}
			{$announcement->getLocalizedData('descriptionShort')|strip_unsafe_html}
		{/if}
	</div>

	{if $vestnikOtherAnnouncements}
		<section class="vestnik_announcement_full__others" aria-labelledby="vestnikOtherAnnouncements">
			<h2 id="vestnikOtherAnnouncements">{translate key="plugins.themes.vestnik.announcements.others"}</h2>
			<ul class="vestnik_announcements" role="list">
				{foreach from=$vestnikOtherAnnouncements item=other}
					{include file="frontend/components/vestnikAnnouncementItem.tpl" item=$other heading="h3" compact=true}
				{/foreach}
			</ul>
		</section>
	{/if}

	{if $currentContext}
		<nav class="vestnik_related" aria-labelledby="vestnikAnnouncementSeeAlso">
			<h2 id="vestnikAnnouncementSeeAlso">{translate key="plugins.themes.vestnik.authors.seeAlso"}</h2>
			<ul>
				<li><a href="{url page="announcement"}">{translate key="plugins.themes.vestnik.announcements.all"}</a></li>
				<li><a href="{url page="about" op="submissions"}">{translate key="plugins.themes.vestnik.authors.page"}</a></li>
			</ul>
		</nav>
	{/if}
</article>
