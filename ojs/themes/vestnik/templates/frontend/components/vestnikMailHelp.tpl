{**
 * Под формой сброса пароля и повторного письма: что делать, если письмо не
 * пришло, кнопка «Вернуться ко входу» и ссылка на регистрацию.
 *}
<section class="vestnik_signin__more" aria-labelledby="vestnikMailHelp">
	<h2 id="vestnikMailHelp">{translate key="plugins.themes.vestnik.account.mailTitle"}</h2>
	<ul class="vestnik_signin__tips">
		<li>{translate key="plugins.themes.vestnik.account.mailSpam"}</li>
		<li>{translate key="plugins.themes.vestnik.account.mailAddress"}</li>
		{if $currentContext}
			<li>{capture assign="vestnikContactUrl"}{url page="about" op="contact"}{/capture}{translate key="plugins.themes.vestnik.account.mailContact" contactUrl=$vestnikContactUrl}</li>
		{/if}
	</ul>
	<a class="vestnik_signin__secondary" href="{url page="login" source=$source}">{translate key="plugins.themes.vestnik.account.backToLogin"}</a>
	{if !$disableUserReg}
		<p class="vestnik_signin__note">
			{translate key="plugins.themes.vestnik.account.noAccount"}
			<a href="{url page="user" op="register" source=$source}">{translate key="user.login.registerNewAccount"}</a>
		</p>
	{/if}
</section>
