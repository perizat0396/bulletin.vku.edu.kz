{**
 * plugins/themes/vestnik/templates/frontend/components/vestnikCover2.tpl
 *
 * Обложка серии (макет «Колба и крупный шрифт»). Без года и номера.
 * Название серии крупно, название журнала мелко; текст на английском.
 *
 * @param $path string путь журнала (tfm, nat, pp, sh, el)
 * @param $issn string ISSN серии
 * @param $mini bool уменьшенная обложка для карточек
 *}
{assign var="vcPath" value=$path|default:'nat'}
{if $vcPath == 'tfm'}{assign var="vcStack" value=['TECH','NICAL','PHYS','MATH']}{assign var="vcName" value='Technical and Physical-Mathematical Sciences'}{assign var="vcArt" value='atom'}
{elseif $vcPath == 'pp'}{assign var="vcStack" value=['PSY','CHO','PEDA','GOGY']}{assign var="vcName" value='Psychological and Pedagogical Sciences'}{assign var="vcArt" value='dna'}
{elseif $vcPath == 'sh'}{assign var="vcStack" value=['SOC','IAL','HUMA','NITIES']}{assign var="vcName" value='Social Sciences and Humanities'}{assign var="vcArt" value='globe'}
{elseif $vcPath == 'el'}{assign var="vcStack" value=['ECO','NOMIC','LEGAL','SCI']}{assign var="vcName" value='Economic and Legal Sciences'}{assign var="vcArt" value='mount'}
{else}{assign var="vcStack" value=['NAT','URAL','SCI','ENCES']}{assign var="vcName" value='Natural Sciences'}{assign var="vcArt" value='flask'}{/if}
<span class="vcov{if $mini} vcov--mini{/if}" aria-hidden="true">
	<span class="vcov__head">
		<img class="vcov__logo" src="{$baseUrl|escape}/plugins/themes/vestnik/assets/cover/logo.png" alt="">
		<span class="vcov__univ"><b>Amanzholov University</b><span>Bulletin · Вестник · Хабаршысы</span></span>
	</span>
	<span class="vcov__icons"><span><svg class="" viewBox="0 0 28 28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><ellipse cx="14" cy="14" rx="11" ry="4.5"/><ellipse cx="14" cy="14" rx="11" ry="4.5" transform="rotate(60 14 14)"/><ellipse cx="14" cy="14" rx="11" ry="4.5" transform="rotate(120 14 14)"/></svg></span><span><svg class="" viewBox="0 0 28 28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 4h6M12 4v8L6 23a1.5 1.5 0 0 0 1.3 2h13.4A1.5 1.5 0 0 0 22 23l-6-11V4"/><path d="M9 18h10"/></svg></span><span><svg class="" viewBox="0 0 28 28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 22C6 12 12 6 23 5c0 11-6 17-16 17Z"/><path d="M6 22 16 12"/></svg></span><span><svg class="" viewBox="0 0 28 28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 3c0 6 10 8 10 14s-10 6-10 8"/><path d="M19 3c0 6-10 8-10 14s10 6 10 8"/><path d="M10 8h8M10 20h8"/></svg></span><span><svg class="" viewBox="0 0 28 28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="14" cy="14" r="10"/><path d="M4 14h20M14 4c3 3 4 6.5 4 10s-1 7-4 10c-3-3-4-6.5-4-10s1-7 4-10Z"/></svg></span><span><svg class="" viewBox="0 0 28 28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 23l7-10 4 5 3-4 8 9Z"/><circle cx="20" cy="7" r="2.5"/></svg></span><span><svg class="" viewBox="0 0 28 28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4c4 6 7 9.5 7 13a7 7 0 0 1-14 0c0-3.5 3-7 7-13Z"/></svg></span><span><svg class="" viewBox="0 0 28 28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 3h6l-1 4h-4Z"/><path d="M12 7l1 9M16 7l-2 9"/><path d="M8 24h14M18 24a7 7 0 0 0-2-10"/><circle cx="13" cy="18" r="1.5"/></svg></span></span>
	<span class="vcov__small"><i>Bulletin</i></span>
	<span class="vcov__big">{foreach from=$vcStack item=w}<span>{$w}</span>{/foreach}</span>
	{if $vcPath == 'nat'}
		<img class="vcov__flask" src="{$baseUrl|escape}/plugins/themes/vestnik/assets/cover/flask.jpg" alt="">
	{else}
		{if false}{elseif $vcArt == 'atom'}<svg class="vcov__art" viewBox="0 0 28 28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><ellipse cx="14" cy="14" rx="11" ry="4.5"/><ellipse cx="14" cy="14" rx="11" ry="4.5" transform="rotate(60 14 14)"/><ellipse cx="14" cy="14" rx="11" ry="4.5" transform="rotate(120 14 14)"/></svg>{elseif $vcArt == 'dna'}<svg class="vcov__art" viewBox="0 0 28 28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 3c0 6 10 8 10 14s-10 6-10 8"/><path d="M19 3c0 6-10 8-10 14s10 6 10 8"/><path d="M10 8h8M10 20h8"/></svg>{elseif $vcArt == 'globe'}<svg class="vcov__art" viewBox="0 0 28 28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="14" cy="14" r="10"/><path d="M4 14h20M14 4c3 3 4 6.5 4 10s-1 7-4 10c-3-3-4-6.5-4-10s1-7 4-10Z"/></svg>{elseif $vcArt == 'mount'}<svg class="vcov__art" viewBox="0 0 28 28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 23l7-10 4 5 3-4 8 9Z"/><circle cx="20" cy="7" r="2.5"/></svg>{/if}
	{/if}
	<span class="vcov__note"><svg width="40" height="30" viewBox="0 0 64 48" aria-hidden="true"><path d="M0 48V26C0 10 8 2 24 0v10c-8 2-11 7-11 14h11v24Z M36 48V26C36 10 44 2 60 0v10c-8 2-11 7-11 14h11v24Z" fill="currentColor"/></svg><span>{$vcName|escape} Series<br>Published four times a year</span></span>
	{if $issn}<span class="vcov__issn">ISSN {$issn|escape}</span>{/if}
</span>
