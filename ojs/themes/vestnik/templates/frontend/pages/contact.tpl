{**
 * Контакты журнала - в том же виде, что «Выходные данные» и
 * «Конфиденциальность»: вводная строка серым, карточка группами с подписью
 * капсом, ниже «Прежде чем писать» тем же списком, что «Другие страницы
 * раздела».
 *
 * @uses $vestnikContact - из VestnikThemePlugin::contactData()
 * При обновлении OJS сверять с lib/pkp/templates/frontend/pages/contact.tpl.
 *}
{include file="frontend/components/header.tpl" pageTitle="about.contact"}

<div class="page page_contact vestnik_contact_page">
	{include file="frontend/components/breadcrumbs.tpl" currentTitleKey="about.contact"}
	<h1>{translate key="about.contact"}</h1>
	{include file="frontend/components/editLink.tpl" page="management" op="settings" path="context" anchor="contact" sectionTitleKey="about.contact"}

	<p class="vestnik_policy_lead">{translate key="plugins.themes.vestnik.contact.lead"}</p>

	<section class="vestnik_imprint">
		{foreach from=$vestnikContact.blocks item=block name=blocks}
			<h2 class="vestnik_passport__group">{$block.title|escape}</h2>
			<dl class="vestnik_passport__list">
				{foreach from=$block.rows item=row}
					<dt>{$row.label|escape}</dt>
					<dd>{$row.value|strip_unsafe_html}</dd>
				{/foreach}
				{* Первый блок подвала - редакция: её почта, телефон и часы. *}
				{if $smarty.foreach.blocks.first}
					{if $contactEmail}
						<dt>E-mail</dt>
						<dd>{mailto address=$contactEmail encode='javascript'}</dd>
					{/if}
					{if $contactPhone}
						<dt>{translate key="about.contact.phone"}</dt>
						<dd><a href="tel:{$contactPhone|regex_replace:'/[^0-9+]/':''}">{$contactPhone|escape}</a></dd>
					{/if}
					{if $vestnikContact.person}
						<dt>{translate key="plugins.themes.vestnik.contact.person"}</dt>
						<dd>
							{$vestnikContact.person|escape}{if $contactTitle}, {$contactTitle|escape}{/if}
							{if $contactAffiliation}<br>{$contactAffiliation|strip_unsafe_html}{/if}
						</dd>
					{/if}
					<dt>{translate key="plugins.themes.vestnik.contact.hours"}</dt>
					<dd>{translate key="plugins.themes.vestnik.contact.hours.value"}</dd>
					{if $vestnikContact.supportSame}
						<dt>{translate key="plugins.themes.vestnik.contact.portal"}</dt>
						<dd>{translate key="plugins.themes.vestnik.contact.portal.same"}</dd>
					{/if}
				{/if}
			</dl>
		{/foreach}

		{* Своя техподдержка - отдельной группой, когда у неё другой адрес. *}
		{if !$vestnikContact.supportSame && ($supportEmail || $supportPhone)}
			<h2 class="vestnik_passport__group">{translate key="about.contact.supportContact"}</h2>
			<dl class="vestnik_passport__list">
				{if $supportName}
					<dt>{translate key="plugins.themes.vestnik.contact.person"}</dt>
					<dd>{$supportName|escape}</dd>
				{/if}
				{if $supportEmail}
					<dt>E-mail</dt>
					<dd>{mailto address=$supportEmail encode='javascript'}</dd>
				{/if}
				{if $supportPhone}
					<dt>{translate key="about.contact.phone"}</dt>
					<dd><a href="tel:{$supportPhone|regex_replace:'/[^0-9+]/':''}">{$supportPhone|escape}</a></dd>
				{/if}
			</dl>
		{/if}
	</section>

	<nav class="vestnik_related" aria-labelledby="vestnikContactBefore">
		<h2 id="vestnikContactBefore">{translate key="plugins.themes.vestnik.contact.before"}</h2>
		<ul>
			<li><a href="{url page="about" op="submissions"}">{translate key="plugins.themes.vestnik.authors.page"}</a></li>
			<li><a href="{url page="about" op="submissions" anchor="howToSubmit"}">{translate key="plugins.themes.vestnik.about.howToSubmit"}</a></li>
			<li><a href="{url page="about" op="editorialMasthead"}">{translate key="plugins.themes.vestnik.masthead.title"}</a></li>
			<li><a href="{url page="issue" op="archive"}">{translate key="plugins.themes.vestnik.action.archive"}</a></li>
		</ul>
	</nav>
</div>

{include file="frontend/components/footer.tpl"}
