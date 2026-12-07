{**
 * «Заявка в рецензенты» (ReviewerApplyHandler) - в виде страницы регистрации
 * (классы vestnik_signup темы): вводная строка, данные профиля, темы и опыт,
 * кнопка «Подать заявку».
 *}
{include file="frontend/components/header.tpl" pageTitle="plugins.generic.vestnikRules.reviewerApply.title"}

<div class="page page_reviewer_apply vestnik_signup">
	{include file="frontend/components/breadcrumbs.tpl" currentTitleKey="plugins.generic.vestnikRules.reviewerApply.title"}
	<h1>{translate key="plugins.generic.vestnikRules.reviewerApply.title"}</h1>

	{if $vestnikSent}
		<p class="vestnik_signup__lead" role="status">{translate key="plugins.generic.vestnikRules.reviewerApply.sent"}</p>
	{elseif $vestnikBlocker}
		<p class="vestnik_signup__lead" role="status">{translate key="plugins.generic.vestnikRules.reviewerApply.blocked.`$vestnikBlocker`" days=$vestnikRetryDays}</p>
	{else}
		<p class="vestnik_signup__lead">{translate key="plugins.generic.vestnikRules.reviewerApply.lead"}</p>

		<form class="cmp_form vestnik_signup__form" method="post" action="{url page="reviewerapply" op="send"}">
			{csrf}
			{if $error}
				<div id="formErrors"><ul class="pkp_form_error_list"><li>{translate key=$error}</li></ul></div>
			{/if}

			<fieldset class="vestnik_signup__section">
				<legend>{translate key="plugins.generic.vestnikRules.reviewerApply.profile"}</legend>
				<dl class="vestnik_signup__facts">
					<dt>{translate key="plugins.generic.vestnikRules.profile.degree"}</dt><dd>{$vestnikProfile.degree|escape|default:"-"}</dd>
					<dt>{translate key="user.affiliation"}</dt><dd>{$vestnikProfile.affiliation|escape|default:"-"}</dd>
					<dt>{translate key="plugins.generic.vestnikRules.profile.city"}</dt><dd>{$vestnikProfile.city|escape|default:"-"}</dd>
					<dt>ORCID</dt><dd>{if $vestnikProfile.orcid}<a href="{$vestnikProfile.orcid|escape}" target="_blank" rel="noopener">{$vestnikProfile.orcid|escape}</a>{else}{translate key="plugins.generic.vestnikRules.reviewerApplications.noOrcid"}{/if}</dd>
				</dl>
				<p class="vestnik_signup__hint"><a href="{url page="user" op="profile"}">{translate key="plugins.generic.vestnikRules.reviewerApply.editProfile"}</a></p>
			</fieldset>

			<fieldset class="vestnik_signup__section">
				<legend>{translate key="plugins.generic.vestnikRules.reviewerApply.application"}</legend>
				<div class="vestnik_signup__field">
					<label for="topics">{translate key="plugins.generic.vestnikRules.reviewerApply.topics"}<span class="vestnik_signup__req" aria-hidden="true">*</span></label>
					<input type="text" name="topics" id="topics" value="{$topics|escape}" required aria-required="true" aria-describedby="topicsHint">
					<p class="vestnik_signup__hint" id="topicsHint">{translate key="plugins.generic.vestnikRules.reviewerApply.topicsHint"}</p>
				</div>
				<div class="vestnik_signup__field">
					<label for="experience">{translate key="plugins.generic.vestnikRules.reviewerApply.experience"}{if $vestnikNeedExperience}<span class="vestnik_signup__req" aria-hidden="true">*</span>{/if}</label>
					<textarea name="experience" id="experience" rows="5"{if $vestnikNeedExperience} required aria-required="true" minlength="20"{/if} aria-describedby="experienceHint">{$experience|escape}</textarea>
					<p class="vestnik_signup__hint" id="experienceHint">{if $vestnikNeedExperience}{translate key="plugins.generic.vestnikRules.reviewerApply.experienceHintRequired"}{else}{translate key="plugins.generic.vestnikRules.reviewerApply.experienceHint"}{/if}</p>
				</div>
			</fieldset>

			<div class="vestnik_signup__submit">
				<button class="submit" type="submit">{translate key="plugins.generic.vestnikRules.reviewerApply.submit"}</button>
				<p>{translate key="plugins.generic.vestnikRules.reviewerApply.after"}</p>
			</div>
		</form>
	{/if}
</div>

{include file="frontend/components/footer.tpl"}
