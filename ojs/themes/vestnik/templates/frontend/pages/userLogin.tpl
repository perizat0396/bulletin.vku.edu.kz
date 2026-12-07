{**
 * Вход - колонка по центру страницы, как регистрация: заголовок и серая вводная
 * строка по центру, под ними форма без карточки, кнопка «Войти» на всю ширину
 * колонки, под ней вход через ORCID.
 *}
{include file="frontend/components/header.tpl" pageTitle="user.login"}

<div class="page page_login vestnik_account_page vestnik_signin">
	{include file="frontend/components/breadcrumbs.tpl" currentTitleKey="user.login"}
	<h1>
		{translate key="user.login"}
	</h1>

	<p class="vestnik_signin__lead">{translate key="plugins.themes.vestnik.login.lead"}</p>

	{* Сообщение, если на вход перенаправили с другой страницы, например перед
	   скачиванием файла. *}
	{if $loginMessage}
		<p class="vestnik_account_page__notice">
			<span>{translate key=$loginMessage}</span>
		</p>
	{/if}

	<form class="cmp_form cmp_form login vestnik_signin__form" id="login" method="post" action="{$loginUrl}" role="form">
		{csrf}

		{* Возврат с orcid.org: результат входа через ORCID (модуль vestnikRules). *}
		{if $vestnikOrcidMessage}
			<div class="pkp_form_error" role="alert">
				{translate key="plugins.generic.vestnikRules.orcid.message.`$vestnikOrcidMessage`"}
				{if $vestnikOrcidMessage == 'notValidated'}
					<p><a href="{url page="validation"}">{translate key="plugins.generic.vestnikRules.validation.link"}</a></p>
				{/if}
			</div>
		{/if}
		{if $error}
			<div class="pkp_form_error" role="alert">
				{translate key=$error reason=$reason}
				{* Учётная запись выключена с причиной - так OJS сообщает и о
				   неподтверждённой почте: ссылка на повторное письмо
				   (страница validation модуля vestnikRules). *}
				{if $error == 'user.login.accountDisabledWithReason'}
					<p><a href="{url page="validation"}">{translate key="plugins.generic.vestnikRules.validation.link"}</a></p>
				{/if}
			</div>
		{/if}

		<input type="hidden" name="source" value="{$source|default:""|escape}" />

		<fieldset class="fields">
			<legend class="pkp_screen_reader">{translate key="user.login"}</legend>
			<div class="username">
				<label>
					<span class="label">
						{translate key="user.usernameOrEmail"}
						<span class="required" aria-hidden="true">*</span>
						<span class="pkp_screen_reader">
							{translate key="common.required"}
						</span>
					</span>
					<input type="text" name="username" id="username" value="{$username|default:""|escape}" required aria-required="true" autocomplete="username" autocapitalize="none" spellcheck="false">
				</label>
			</div>
			<div class="password">
				<label>
					<span class="label">
						{translate key="user.password"}
						<span class="required" aria-hidden="true">*</span>
						<span class="pkp_screen_reader">
							{translate key="common.required"}
						</span>
					</span>
					<input type="password" name="password" id="password" value="{$password|default:""|escape}" password="true" maxlength="32" required aria-required="true" autocomplete="current-password">
				</label>
				<p class="vestnik_signin__forgot">
					<a href="{url page="login" op="lostPassword"}">{translate key="user.login.forgotPassword"}</a>
				</p>
			</div>
			<div class="remember checkbox">
				<label>
					<input type="checkbox" name="remember" id="remember" value="1"{if $remember} checked{/if}>
					<span class="label">
						{translate key="user.login.rememberUsernameAndPassword"}
					</span>
				</label>
			</div>

			{if $recaptchaPublicKey}
				<fieldset class="recaptcha_wrapper">
					<div class="fields">
						<div class="recaptcha">
							<div class="g-recaptcha" data-sitekey="{$recaptchaPublicKey|escape}">
							</div><label for="g-recaptcha-response" style="display:none;" hidden>Recaptcha response</label>
						</div>
					</div>
				</fieldset>
			{/if}

			{if $altchaEnabled}
				<fieldset class="altcha_wrapper">
					<div class="fields">
						<altcha-widget challengejson='{$altchaChallenge|@json_encode}' floating></altcha-widget>
					</div>
				</fieldset>
			{/if}

			<div class="buttons">
				<button class="submit" type="submit">
					{translate key="user.login"}
				</button>
			</div>
		</fieldset>

		{* Вход через ORCID: только если ORCID у учётной записи подтверждён
		   (OrcidLoginHandler модуля vestnikRules). *}
		{if $vestnikOrcidEnabled}
			<div class="vestnik_orcid_login">
				<p class="vestnik_orcid_login__or">{translate key="plugins.generic.vestnikRules.orcid.or"}</p>
				<a class="vestnik_orcid_button" href="{url page="orcidlogin" op="start" mode="login" source=$source}">
					<img src="{$baseUrl}/plugins/themes/vestnik/assets/orcid.svg" alt="" width="20" height="20">
					{translate key="plugins.generic.vestnikRules.orcid.login"}
				</a>
			</div>
		{/if}
	</form>

	{if !$disableUserReg}
		<section class="vestnik_signin__new" aria-labelledby="vestnikAccountNew">
			<h2 id="vestnikAccountNew">{translate key="plugins.themes.vestnik.account.newTitle"}</h2>
			<p>{translate key="plugins.themes.vestnik.account.newText"}</p>
			<a class="vestnik_signin__register" href="{url page="user" op="register" source=$source}">{translate key="user.login.registerNewAccount"}</a>
		</section>
	{/if}
</div><!-- .page -->

{include file="frontend/components/footer.tpl"}
