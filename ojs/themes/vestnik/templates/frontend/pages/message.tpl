{**
 * Страница-сообщение OJS.
 *}
{if !$pageTitle && $message == 'user.login.activated'}
	{assign var="pageTitle" value="plugins.themes.vestnik.account.activatedTitle"}
	{assign var="vestnikActivated" value=true}
{/if}
{include file="frontend/components/header.tpl"}

<div class="page page_message">
	{include file="frontend/components/breadcrumbs.tpl" currentTitleKey=$pageTitle}
	{if $pageTitle}
		<h1>
			{translate key=$pageTitle}
		</h1>
	{/if}
	<div class="description">
		{if $messageTranslated}
			{$messageTranslated}
		{else}
			{translate key=$message}
		{/if}
	</div>
	{if $requireValidation}
		<p><a href="{url page="validation"}">{translate key="plugins.generic.vestnikRules.validation.link"}</a></p>
	{/if}
	{if $vestnikActivated}
		<p class="vestnik_submit_buttons">
			<a class="vestnik_submit_buttons__primary" href="{url page="login"}">{translate key="user.login"}</a>
		</p>
	{/if}
	{if $backLink}
		<div class="cmp_back_link">
			<a href="{$backLink}">{translate key=$backLinkLabel}</a>
		</div>
	{/if}
</div>

{include file="frontend/components/footer.tpl"}
