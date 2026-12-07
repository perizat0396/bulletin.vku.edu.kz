{**
 * OJS 3.5.0-6 Static Pages content.tpl override.
 *}
{include file="frontend/components/header.tpl" pageTitleTranslated=$title}

<div class="page vestnik_policy_page">
	{include file="frontend/components/breadcrumbs.tpl" currentTitle=$title}
	<h1>{$title|escape}</h1>
	{if $vestnikImprint}
		{include file="frontend/components/vestnikImprint.tpl"}
	{elseif $vestnikStaticCard}
		{include file="frontend/components/`$vestnikStaticCard`"}
	{/if}
	{$content}
</div>

{include file="frontend/components/footer.tpl"}
