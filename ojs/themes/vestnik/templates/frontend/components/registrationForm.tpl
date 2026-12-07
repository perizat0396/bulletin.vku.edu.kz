{**
 * Поля регистрации: «1. Профиль» и «2. Данные для входа» (продолжение - в
 * pages/userRegister.tpl).
 *
 * @uses $givenName, $familyName, $affiliation, $country, $countries, $email, $username
 * @uses $minPasswordLength минимальная длина пароля (настройка сайта)
 * @uses $vestnikCommonPasswords частые пароли (JSON, модуль vestnikRules)
 *}
{capture assign="vestnikRequired"}<span class="vestnik_signup__req" aria-hidden="true">*</span><span class="pkp_screen_reader">{translate key="common.required"}</span>{/capture}

{if $vestnikOrcidEnabled}
	<div class="vestnik_signup__orcid">
		{if $vestnikOrcidMessage && $vestnikOrcidMessage != 'linked'}
			<p class="vestnik_signup__orcid-note" role="status">{translate key="plugins.generic.vestnikRules.orcid.message.`$vestnikOrcidMessage`"}</p>
		{/if}
		{if $vestnikOrcidPending}
			<p class="vestnik_signup__orcid-linked" role="status">
				<img src="{$baseUrl}/plugins/themes/vestnik/assets/orcid.svg" alt="" width="20" height="20">
				<span>
					{translate key="plugins.generic.vestnikRules.orcid.connected"}
					<a href="{$vestnikOrcidPending|escape}" target="_blank" rel="noopener">{$vestnikOrcidPending|replace:'https://sandbox.orcid.org/':''|replace:'https://orcid.org/':''|escape}</a>
					<a class="vestnik_signup__orcid-cancel" href="{url page="orcidlogin" op="cancel"}">{translate key="plugins.generic.vestnikRules.orcid.cancel"}</a>
				</span>
			</p>
		{else}
			<a class="vestnik_orcid_button" href="{url page="orcidlogin" op="start" mode="register"}">
				<img src="{$baseUrl}/plugins/themes/vestnik/assets/orcid.svg" alt="" width="20" height="20">
				{translate key="plugins.generic.vestnikRules.orcid.connect"}
			</a>
			<p class="vestnik_signup__hint">{translate key="plugins.themes.vestnik.register.orcidHint"}</p>
		{/if}
	</div>
{/if}

<p class="vestnik_signup__required">{translate key="plugins.themes.vestnik.register.required"}</p>

<fieldset class="vestnik_signup__section identity">
	<legend>{translate key="user.profile"}</legend>

	<div class="vestnik_signup__row">
		<div class="vestnik_signup__field">
			<label for="givenName">{translate key="user.givenName"}{$vestnikRequired}</label>
			<input type="text" name="givenName" id="givenName" autocomplete="given-name" value="{$givenName|default:""|escape}" maxlength="255" required aria-required="true">
		</div>
		<div class="vestnik_signup__field">
			<label for="familyName">{translate key="user.familyName"}</label>
			<input type="text" name="familyName" id="familyName" autocomplete="family-name" value="{$familyName|default:""|escape}" maxlength="255">
		</div>
	</div>

	<div class="vestnik_signup__field">
		<label for="affiliation">{translate key="user.affiliation"}{$vestnikRequired}</label>
		<input type="text" name="affiliation" id="affiliation" autocomplete="organization" value="{$affiliation|default:""|escape}" required aria-required="true" aria-describedby="affiliationHint">
		<p class="vestnik_signup__hint" id="affiliationHint">{translate key="plugins.themes.vestnik.register.affiliationHint"}</p>
	</div>

	<div class="vestnik_signup__row">
		<div class="vestnik_signup__field">
			<label for="vestnikCity">{translate key="plugins.generic.vestnikRules.profile.city"}{$vestnikRequired}</label>
			<input type="text" name="vestnikCity" id="vestnikCity" autocomplete="address-level2" value="{$vestnikCity|default:""|escape}" maxlength="120" required aria-required="true">
		</div>
		<div class="vestnik_signup__field">
			<label for="vestnikAcademicDegree">{translate key="plugins.generic.vestnikRules.profile.degree"}{$vestnikRequired}</label>
			<select name="vestnikAcademicDegree" id="vestnikAcademicDegree" required aria-required="true">
				<option value="">{translate key="plugins.generic.vestnikRules.profile.degreeChoose"}</option>
				{html_options options=$vestnikDegreeOptions selected=$vestnikAcademicDegree}
			</select>
		</div>
	</div>

	<div class="vestnik_signup__field">
		<label for="country">{translate key="common.country"}{$vestnikRequired}</label>
		<select name="country" id="country" autocomplete="country-name" required aria-required="true">
			<option value=""></option>
			{html_options options=$countries selected=$country}
		</select>
	</div>
</fieldset>

<fieldset class="vestnik_signup__section login">
	<legend>{translate key="plugins.themes.vestnik.register.loginData"}</legend>

	<div class="vestnik_signup__field">
		<label for="email">{translate key="user.email"}{$vestnikRequired}</label>
		<input type="email" name="email" id="email" autocomplete="email" value="{$email|default:""|escape}" maxlength="90" required aria-required="true" aria-describedby="emailHint">
		<p class="vestnik_signup__hint" id="emailHint">{translate key="plugins.themes.vestnik.register.emailHint"}</p>
	</div>

	{* Язык писем (модуль vestnikRules, EmailLanguage): заранее выставлен язык
	   страницы, меняется и потом в профиле. *}
	{if $vestnikEmailLocaleOptions|@count > 1}
		<div class="vestnik_signup__field">
			<label for="vestnikEmailLocale">{translate key="plugins.generic.vestnikRules.emailLocale.label"}</label>
			<select name="vestnikEmailLocale" id="vestnikEmailLocale" aria-describedby="emailLocaleHint">
				{html_options options=$vestnikEmailLocaleOptions selected=$vestnikEmailLocale}
			</select>
			<p class="vestnik_signup__hint" id="emailLocaleHint">{translate key="plugins.generic.vestnikRules.emailLocale.hint"}</p>
		</div>
	{/if}

	<div class="vestnik_signup__field">
		<label for="username">{translate key="user.username"}{$vestnikRequired}</label>
		<input type="text" name="username" id="username" autocomplete="username" value="{$username|default:""|escape}" maxlength="32" required aria-required="true" autocapitalize="none" spellcheck="false" aria-describedby="usernameHint">
		<p class="vestnik_signup__hint" id="usernameHint">{translate key="plugins.themes.vestnik.register.usernameHint"}</p>
	</div>

	<div class="vestnik_signup__row">
		<div class="vestnik_signup__field">
			<label for="password">{translate key="user.password"}{$vestnikRequired}</label>
			<input type="password" name="password" id="password" autocomplete="new-password" maxlength="32" required aria-required="true" aria-describedby="vestnikPasswordNotes">
		</div>
		<div class="vestnik_signup__field">
			<label for="password2">{translate key="user.repeatPassword"}{$vestnikRequired}</label>
			<input type="password" name="password2" id="password2" autocomplete="new-password" maxlength="32" required aria-required="true" aria-describedby="vestnikPasswordNotes">
		</div>
	</div>

	{* Только нарушенные правила, каждое отдельной строкой; пока поле пустое,
	   список пуст. Тексты - те же, что у проверки на сервере. *}
	<ul class="vestnik_signup__notes" id="vestnikPasswordNotes" aria-live="polite" data-min="{$minPasswordLength|escape}" data-common='{$vestnikCommonPasswords|escape}'>
		<li data-rule="length" hidden>{translate key="user.register.form.passwordLengthRestriction" length=$minPasswordLength}</li>
		<li data-rule="common" hidden>{translate key="plugins.generic.vestnikRules.password.common"}</li>
		<li data-rule="repeated" hidden>{translate key="plugins.generic.vestnikRules.password.repeated"}</li>
		<li data-rule="identity" hidden>{translate key="plugins.generic.vestnikRules.password.identity"}</li>
		<li data-rule="match" hidden>{translate key="user.register.form.passwordsDoNotMatch"}</li>
	</ul>
</fieldset>
