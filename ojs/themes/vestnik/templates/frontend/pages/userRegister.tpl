{**
 * Регистрация - колонка по центру страницы: заголовок и серая вводная строка со
 * ссылкой на вход по центру, под ними форма; разделы пронумерованы («1.
 * Профиль», «2. Данные для входа», «3. Согласия») и отделены тонкой линией, без
 * карточки и боковой панели.
 *}
{include file="frontend/components/header.tpl" pageTitle="user.register"}

{assign var="siteContextId" value=PKP\core\PKPApplication::SITE_CONTEXT_ID|intval}

<div class="page page_register vestnik_signup">
	{include file="frontend/components/breadcrumbs.tpl" currentTitleKey="user.register"}
	<h1>{translate key="user.register"}</h1>

	<p class="vestnik_signup__lead">
		{translate key="plugins.themes.vestnik.register.lead"}
		{translate key="plugins.themes.vestnik.register.haveAccount"}
		<a href="{url page="login" source=$source}">{translate key="plugins.themes.vestnik.register.signIn"}</a>
	</p>

	<form class="cmp_form register vestnik_signup__form" id="register" method="post" action="{url op="register"}">
		{csrf}
		{if $source}
			<input type="hidden" name="source" value="{$source|escape}">
		{/if}

		{include file="common/formErrors.tpl"}

		{include file="frontend/components/registrationForm.tpl"}

		{if $currentContext}
			<fieldset class="vestnik_signup__section consent">
				<legend>{translate key="plugins.themes.vestnik.register.consents"}</legend>

				{if $currentContext->getData('privacyStatement')}
					{capture assign="privacyUrl"}{url router=PKP\core\PKPApplication::ROUTE_PAGE page="about" op="privacy"}{/capture}
					<div class="vestnik_signup__check optin-privacy">
						<input type="checkbox" name="privacyConsent" id="privacyConsent" value="1" required aria-required="true"{if $privacyConsent} checked="checked"{/if}>
						<label for="privacyConsent">
							{translate key="user.register.form.privacyConsent" privacyUrl=$privacyUrl}
							<span class="vestnik_signup__req" aria-hidden="true">*</span>
							<span class="pkp_screen_reader">{translate key="common.required"}</span>
						</label>
					</div>
				{/if}

				<div class="vestnik_signup__check optin-email">
					<input type="checkbox" name="emailConsent" id="emailConsent" value="1"{if $emailConsent} checked="checked"{/if}>
					<label for="emailConsent">{translate key="user.register.form.emailConsent"}</label>
				</div>

				{* Заявка в рецензенты этой серии (модуль vestnikRules). *}
				{if $vestnikReviewerApplyEnabled}
					{include file="frontend/components/vestnikReviewerApply.tpl"}
				{/if}
			</fieldset>
		{else}
			{* Портал: выбор серий и ролей в них - разметка ядра. *}
			{include file="frontend/components/registrationFormContexts.tpl"}

			<fieldset class="vestnik_signup__section consent">
				<legend>{translate key="plugins.themes.vestnik.register.consents"}</legend>
				{if $siteWidePrivacyStatement}
					{capture assign="privacyUrl"}{url router=PKP\core\PKPApplication::ROUTE_PAGE page="about" op="privacy"}{/capture}
					<div class="vestnik_signup__check optin-privacy">
						<input type="checkbox" name="privacyConsent[{$siteContextId}]" id="privacyConsentSite" value="1" required aria-required="true"{if $privacyConsent[$siteContextId]} checked="checked"{/if}>
						<label for="privacyConsentSite">
							{translate key="user.register.form.privacyConsent" privacyUrl=$privacyUrl}
							<span class="vestnik_signup__req" aria-hidden="true">*</span>
							<span class="pkp_screen_reader">{translate key="common.required"}</span>
						</label>
					</div>
				{/if}
				<div class="vestnik_signup__check optin-email">
					<input type="checkbox" name="emailConsent" id="emailConsent" value="1"{if $emailConsent} checked="checked"{/if}>
					<label for="emailConsent">{translate key="user.register.form.emailConsent"}</label>
				</div>
				{* Заявка в рецензенты с выбором серии: её рассматривает редакция
				   выбранной серии (модуль vestnikRules). *}
				{if $vestnikReviewerApplyEnabled}
					{include file="frontend/components/vestnikReviewerApply.tpl"}
				{/if}
			</fieldset>
		{/if}

		{if $recaptchaPublicKey}
			<div class="g-recaptcha" data-sitekey="{$recaptchaPublicKey|escape}"></div>
		{/if}
		{if $altchaEnabled}
			<div class="vestnik_signup__altcha">
				<altcha-widget challengejson='{$altchaChallenge|@json_encode}' floating></altcha-widget>
			</div>
		{/if}

		<div class="vestnik_signup__submit buttons">
			<button class="submit" type="submit">{translate key="plugins.themes.vestnik.register.submit"}</button>
			<p>{translate key="plugins.themes.vestnik.register.after"}</p>
		</div>
	</form>
</div>

{include file="frontend/components/footer.tpl"}
