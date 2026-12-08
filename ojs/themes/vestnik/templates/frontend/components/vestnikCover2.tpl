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
{if $vcPath == 'psh' || $vcPath == 'pp' || $vcPath == 'sh'}{assign var="vcName" value='Psychology, Pedagogy and Social Sciences'}{assign var="vcArt" value='psh'}
{elseif $vcPath == 'el'}{assign var="vcName" value='Economic and Legal Sciences'}{assign var="vcArt" value='el'}
{else}{assign var="vcName" value='Natural and Technical Sciences'}{assign var="vcArt" value='nt'}{/if}
<span class="vcov{if $mini} vcov--mini{/if}" aria-hidden="true">
	<span class="vcov__head">
		<img class="vcov__logo" src="{$baseUrl|escape}/plugins/themes/vestnik/assets/cover/logo.png" alt="">
		<span class="vcov__univ"><b>Sarsen Amanzholov</b><b>East Kazakhstan University</b></span>
	</span>
	<span class="vcov__small"><i>{$vcName|escape}</i> <i>Series</i></span>
	<span class="vcov__big"><span>BUL</span><span>LE</span><span>TIN</span></span>
	<img class="vcov__flask" src="{$baseUrl|escape}/plugins/themes/vestnik/assets/cover/art-{$vcArt}.jpg" alt="">
	<span class="vcov__note"><svg width="40" height="30" viewBox="0 0 64 48" aria-hidden="true"><path d="M0 48V26C0 10 8 2 24 0v10c-8 2-11 7-11 14h11v24Z M36 48V26C36 10 44 2 60 0v10c-8 2-11 7-11 14h11v24Z" fill="currentColor"/></svg><span>{$vcName|escape} Series<br>Published four times a year</span></span>
	{if $issn}<span class="vcov__issn">ISSN {$issn|escape}</span>{/if}
</span>
