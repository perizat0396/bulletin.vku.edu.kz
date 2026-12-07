{**
 * Заявка в рецензенты на форме регистрации (модуль vestnikRules,
 * ReviewerApplications): галочка и поля под ней.
 *}
{capture assign="vestnikRequired"}<span class="vestnik_signup__req" aria-hidden="true">*</span><span class="pkp_screen_reader">{translate key="common.required"}</span>{/capture}
<div id="reviewerOptinGroup" class="vestnik_signup__check optin">
	<input type="checkbox" name="vestnikReviewerApply" id="vestnikReviewerApply" value="1"{if $vestnikReviewerApply} checked="checked"{/if}>
	<label for="vestnikReviewerApply">
		{if $vestnikReviewerContexts}
			{translate key="plugins.generic.vestnikRules.reviewerApply.optinPortal"}
		{else}
			{translate key="plugins.generic.vestnikRules.reviewerApply.optin"}
		{/if}
		<span class="vestnik_signup__check-hint">{translate key="plugins.generic.vestnikRules.reviewerApply.optinHint"}</span>
	</label>
</div>
<div id="reviewerInterests" class="reviewer_interests" data-degrees='{$vestnikDegreesNeedExperience|escape}'>
	{if $vestnikReviewerContexts}
		<div class="vestnik_signup__field">
			<label for="vestnikReviewerContext">{translate key="plugins.generic.vestnikRules.reviewerApply.series"}{$vestnikRequired}</label>
			<select name="vestnikReviewerContext" id="vestnikReviewerContext">
				<option value="">{translate key="plugins.generic.vestnikRules.reviewerApply.seriesChoose"}</option>
				{html_options options=$vestnikReviewerContexts selected=$vestnikReviewerContext}
			</select>
		</div>
	{/if}
	<div class="vestnik_signup__field">
		<label for="interests">{translate key="plugins.generic.vestnikRules.reviewerApply.topics"}{$vestnikRequired}</label>
		<input type="text" name="interests" id="interests" value="{$interests|default:""|escape}" aria-describedby="interestsHint">
		<p class="vestnik_signup__hint" id="interestsHint">{translate key="plugins.generic.vestnikRules.reviewerApply.topicsHint"}</p>
	</div>
	<div class="vestnik_signup__field">
		<label for="vestnikReviewerExperience">{translate key="plugins.generic.vestnikRules.reviewerApply.experience"}<span class="vestnik_signup__req" aria-hidden="true" hidden>*</span></label>
		<textarea name="vestnikReviewerExperience" id="vestnikReviewerExperience" rows="4" aria-describedby="experienceHint">{$vestnikReviewerExperience|escape}</textarea>
		<p class="vestnik_signup__hint" id="experienceHint">{translate key="plugins.generic.vestnikRules.reviewerApply.experienceHint"}</p>
	</div>
</div>
