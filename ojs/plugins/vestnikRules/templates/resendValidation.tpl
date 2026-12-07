{**
 * «Не пришло письмо для подтверждения почты?» (ValidationHandler): форма с
 * адресом почты и ALTCHA, после отправки - одинаковый ответ для любого адреса.
 *}
{include file="frontend/components/header.tpl" pageTitle="plugins.generic.vestnikRules.validation.title"}

<div class="page page_lost_password vestnik_account_page vestnik_signin">
	{include file="frontend/components/breadcrumbs.tpl" currentTitleKey="plugins.generic.vestnikRules.validation.title"}
	<h1>{translate key="plugins.generic.vestnikRules.validation.title"}</h1>

	{if $sent}
		<p class="vestnik_signin__lead" role="status">{translate key="plugins.generic.vestnikRules.validation.sent"}</p>
	{else}
		<p class="vestnik_signin__lead">{translate key="plugins.generic.vestnikRules.validation.lead"}</p>

		<form class="cmp_form lost_password vestnik_signin__form" id="vestnikResendValidation" action="{url page="validation" op="send"}" method="post">
			{csrf}
			{if $error}
				<div class="pkp_form_error" role="alert">{translate key=$error}</div>
			{/if}

			<div class="fields">
				<div class="email">
					<label>
						<span class="label">
							{translate key="user.login.registeredEmail"}
							<span class="required" aria-hidden="true">*</span>
							<span class="pkp_screen_reader">{translate key="common.required"}</span>
						</span>
						<input type="email" name="email" id="email" value="{$email|escape}" required aria-required="true" autocomplete="email">
					</label>
				</div>

				{if $altchaEnabled}
					<fieldset class="altcha_wrapper">
						<div class="fields">
							<altcha-widget challengejson='{$altchaChallenge|@json_encode}' floating></altcha-widget>
						</div>
					</fieldset>
				{/if}

				<div class="buttons">
					<button class="submit" type="submit">{translate key="plugins.generic.vestnikRules.validation.submit"}</button>
				</div>
			</div>
		</form>
	{/if}

	{include file="frontend/components/vestnikMailHelp.tpl"}
</div>

{include file="frontend/components/footer.tpl"}
