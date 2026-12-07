{**
 * Подтверждение почты: страница по ссылке из письма после регистрации.
 *}
{capture assign="vestnikActivateTitle"}{translate key="plugins.themes.vestnik.account.activateTitle"}{/capture}
{include file="frontend/components/header.tpl" pageTitleTranslated=$vestnikActivateTitle}

<div class="page user_confirm_activation vestnik_account_page vestnik_signin">
	{include file="frontend/components/breadcrumbs.tpl" currentTitle=$vestnikActivateTitle}
	<h1>{$vestnikActivateTitle|escape}</h1>
	<p class="vestnik_signin__lead">{translate key="user.login.activate.description"}</p>
	<p class="vestnik_signin__action">
		<a class="vestnik_signin__primary" href="{$activationUrl}">{translate key="user.login.activate"}</a>
	</p>
</div>

{include file="frontend/components/footer.tpl"}
