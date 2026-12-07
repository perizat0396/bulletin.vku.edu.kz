{**
 * «Выходные данные»: полная карточка издания.
 *
 * @uses $vestnikImprint - из VestnikThemePlugin::imprintData()
 *}
{assign var="printIssn" value=$currentContext->getData('printIssn')}
{assign var="onlineIssn" value=$currentContext->getData('onlineIssn')}
{assign var="doiPrefix" value=$currentContext->getData('doiPrefix')}
{capture assign="publisher"}{translate key="plugins.themes.vestnik.publisher"}{/capture}

<section class="vestnik_imprint">
	<h2 class="vestnik_passport__group">{translate key="plugins.themes.vestnik.imprint.group.title"}</h2>
	<dl class="vestnik_passport__list">
		{foreach from=$vestnikImprint.names key=nameLocale item=name}
			<dt>{translate key="plugins.themes.vestnik.imprint.name.`$nameLocale`"}</dt>
			<dd lang="{$nameLocale|escape}">{$name|escape}</dd>
		{/foreach}
	</dl>

	<h2 class="vestnik_passport__group">{translate key="plugins.themes.vestnik.passport.group.edition"}</h2>
	<dl class="vestnik_passport__list">
		{if $publisher}
			<dt>{translate key="plugins.themes.vestnik.passport.founder"}</dt>
			<dd>{$publisher|escape}</dd>
		{/if}
		<dt>{translate key="plugins.themes.vestnik.passport.print"}</dt>
		<dd>{translate key="plugins.themes.vestnik.passport.print.value"}</dd>
		<dt>{translate key="plugins.themes.vestnik.imprint.place"}</dt>
		<dd>{translate key="plugins.themes.vestnik.imprint.place.value"}</dd>
		<dt>{translate key="plugins.themes.vestnik.passport.territory"}</dt>
		<dd>{translate key="plugins.themes.vestnik.passport.territory.value"}</dd>
	</dl>

	<h2 class="vestnik_passport__group">{translate key="plugins.themes.vestnik.imprint.group.schedule"}</h2>
	<dl class="vestnik_passport__list">
		<dt>{translate key="plugins.themes.vestnik.passport.frequency"}</dt>
		<dd>{translate key="plugins.themes.vestnik.passport.frequency.value"}</dd>
		{if $vestnikImprint.schedule}
			<dt>{translate key="plugins.themes.vestnik.passport.schedule"}</dt>
			<dd>
				<ul class="vestnik_passport__schedule">
					{foreach from=$vestnikImprint.schedule item=row}
						<li>{translate key="plugins.themes.vestnik.passport.schedule.row" number=$row.number out=$row.out deadline=$row.deadline}</li>
					{/foreach}
				</ul>
			</dd>
		{/if}
		<dt>{translate key="plugins.themes.vestnik.passport.languages"}</dt>
		<dd>{translate key="plugins.themes.vestnik.passport.languages.value"}</dd>
	</dl>

	{* Группа только если есть хотя бы один идентификатор. *}
	{if $printIssn || $onlineIssn || ($currentContext->getData('enableDois') && $doiPrefix)}
		<h2 class="vestnik_passport__group">{translate key="plugins.themes.vestnik.imprint.group.ids"}</h2>
		<dl class="vestnik_passport__list">
			{if $printIssn}
				<dt>{translate key="plugins.themes.vestnik.issnPrint"}</dt>
				<dd><a href="https://portal.issn.org/resource/ISSN/{$printIssn|escape:'url'}" rel="noopener external" target="_blank" title="{translate|escape key="plugins.themes.vestnik.issnPortal"}">{$printIssn|escape}</a></dd>
			{/if}
			{if $onlineIssn}
				<dt>{translate key="plugins.themes.vestnik.issnOnline"}</dt>
				<dd><a href="https://portal.issn.org/resource/ISSN/{$onlineIssn|escape:'url'}" rel="noopener external" target="_blank" title="{translate|escape key="plugins.themes.vestnik.issnPortal"}">{$onlineIssn|escape}</a></dd>
			{/if}
			{if $currentContext->getData('enableDois') && $doiPrefix}
				<dt>{translate key="plugins.themes.vestnik.passport.doi"}</dt>
				<dd>{translate key="plugins.themes.vestnik.passport.doi.value" prefix=$doiPrefix}</dd>
			{/if}
		</dl>
	{/if}

	<h2 class="vestnik_passport__group">{translate key="plugins.themes.vestnik.imprint.group.addresses"}</h2>
	<dl class="vestnik_passport__list">
		{foreach from=$vestnikImprint.addresses item=block}
			<dt>{$block.title|escape}</dt>
			<dd>
				{foreach from=$block.lines item=line name=lines}
					{$line|strip_unsafe_html}{if !$smarty.foreach.lines.last}<br>{/if}
				{/foreach}
			</dd>
		{/foreach}
		<dt>{translate key="plugins.themes.vestnik.imprint.contact"}</dt>
		<dd><a href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="about" op="contact"}">{translate key="plugins.themes.vestnik.imprint.contact.value"}</a></dd>
	</dl>
</section>
