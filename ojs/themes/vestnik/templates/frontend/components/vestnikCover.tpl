{**
 * plugins/themes/vestnik/templates/frontend/components/vestnikCover.tpl
 *
 * Обложка в стиле обложки из ТЗ, пока у выпусков нет своих.
 *
 * @param $series string строка серии внизу обложки
 * @param $label string необязательная строка над серией (например, «Том 2 № 1»)
 * @param $mini bool уменьшенная обложка для полки выпусков и карточек
 *}
<span class="vestnik_cover{if $mini} vestnik_cover--mini{/if}" aria-hidden="true">
	<img class="vestnik_cover__logo" src="{$baseUrl|escape}/plugins/themes/vestnik/assets/university-logo.svg" alt="" width="114" height="122">
	{if !$mini}<span class="vestnik_cover__small">С. Аманжолов атындағы ШҚУ</span>{/if}
	<span class="vestnik_cover__big">Хабаршысы</span>
	<span class="vestnik_cover__big">Вестник</span>
	{if !$mini}<span class="vestnik_cover__small">ВКУ имени С. Аманжолова</span>{/if}
	<span class="vestnik_cover__big">Bulletin</span>
	{if !$mini}<span class="vestnik_cover__small">of S. Amanzholov EKU</span>{/if}
	{if $label}<span class="vestnik_cover__label">{$label|escape}</span>{/if}
	{if $series}<span class="vestnik_cover__series">{$series|escape}</span>{/if}
</span>
