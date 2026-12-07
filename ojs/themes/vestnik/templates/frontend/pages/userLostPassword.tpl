{**
 * Сброс пароля - как вход: колонка по центру, заголовок и вводная строка по
 * центру, форма без карточки, кнопка на всю ширину.
 *}
{include file="frontend/components/header.tpl" pageTitle="user.login.resetPassword"}

<div class="page page_lost_password vestnik_account_page vestnik_signin">
	{include file="frontend/components/breadcrumbs.tpl" currentTitleKey="user.login.resetPassword"}
	<h1>
		{translate key="user.login.resetPassword"}
	</h1>

	<p class="vestnik_signin__lead">{translate key="user.login.resetPasswordInstructions"}</p>

	<form class="cmp_form lost_password vestnik_signin__form" id="lostPasswordForm" action="{url page="login" op="requestResetPassword"}" method="post" role="form">
		{csrf}
		{if $error}
			<div class="pkp_form_error" role="alert">
				{translate key=$error reason=$reason}
			</div>
		{/if}

		<div class="fields">
			<div class="email">
				<label>
					<span class="label">
						{translate key="user.login.registeredEmail"}
						<span class="required" aria-hidden="true">*</span>
						<span class="pkp_screen_reader">
							{translate key="common.required"}
						</span>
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
				<button class="submit" type="submit">
					{translate key="user.login.resetPassword"}
				</button>
			</div>
		</div>
	</form>

	{include file="frontend/components/vestnikMailHelp.tpl"}
</div><!-- .page -->

{include file="frontend/components/footer.tpl"}
