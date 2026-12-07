{**
 * Заявление о конфиденциальности - в том же виде, что «Выходные данные» и
 * «Открытый доступ»: вводная строка серым (штатное поле OJS privacyStatement,
 * его же показывает форма регистрации), под ней карточка фактов группами с
 * подписью капсом, ниже «Другие страницы раздела».
 *}
{include file="frontend/components/header.tpl" pageTitle="manager.setup.privacyStatement"}

<div class="page page_privacy vestnik_privacy_page">
	{include file="frontend/components/breadcrumbs.tpl" currentTitleKey="manager.setup.privacyStatement"}
	<h1>
		{translate key="manager.setup.privacyStatement"}
	</h1>

	<div class="vestnik_policy_lead">{$privacyStatement}</div>

	{if $currentContext}
		<section class="vestnik_imprint">
			<h2 class="vestnik_passport__group">{translate key="plugins.themes.vestnik.privacy.group.collected"}</h2>
			<dl class="vestnik_passport__list">
				<dt>{translate key="plugins.themes.vestnik.privacy.registration"}</dt>
				<dd>{translate key="plugins.themes.vestnik.privacy.registration.value"}</dd>
				<dt>{translate key="plugins.themes.vestnik.privacy.submission"}</dt>
				<dd>{translate key="plugins.themes.vestnik.privacy.submission.value"}</dd>
				<dt>{translate key="plugins.themes.vestnik.privacy.reviewers"}</dt>
				<dd>{translate key="plugins.themes.vestnik.privacy.reviewers.value"}</dd>
			</dl>

			<h2 class="vestnik_passport__group">{translate key="plugins.themes.vestnik.privacy.group.access"}</h2>
			<dl class="vestnik_passport__list">
				<dt>{translate key="plugins.themes.vestnik.privacy.editors"}</dt>
				<dd>{translate key="plugins.themes.vestnik.privacy.editors.value"}</dd>
				<dt>{translate key="plugins.themes.vestnik.privacy.reviewersSee"}</dt>
				<dd>{translate key="plugins.themes.vestnik.privacy.reviewersSee.value"}</dd>
				<dt>{translate key="plugins.themes.vestnik.privacy.readers"}</dt>
				<dd>{translate key="plugins.themes.vestnik.privacy.readers.value"}</dd>
				<dt>{translate key="plugins.themes.vestnik.privacy.services"}</dt>
				<dd>
					{if $currentContext->getData('enableDois')}
						{translate key="plugins.themes.vestnik.privacy.services.crossref"}
					{/if}
					{translate key="plugins.themes.vestnik.privacy.services.metadata"}
				</dd>
			</dl>

			<h2 class="vestnik_passport__group">{translate key="plugins.themes.vestnik.privacy.group.site"}</h2>
			<dl class="vestnik_passport__list">
				<dt>{translate key="plugins.themes.vestnik.privacy.cookies"}</dt>
				<dd>{translate key="plugins.themes.vestnik.privacy.cookies.value"}</dd>
				<dt>{translate key="plugins.themes.vestnik.privacy.thirdParty"}</dt>
				<dd>{translate key="plugins.themes.vestnik.privacy.thirdParty.value"}</dd>
				<dt>{translate key="plugins.themes.vestnik.privacy.stats"}</dt>
				<dd>{translate key="plugins.themes.vestnik.privacy.stats.value"}</dd>
				<dt>{translate key="plugins.themes.vestnik.privacy.password"}</dt>
				<dd>{translate key="plugins.themes.vestnik.privacy.password.value"}</dd>
			</dl>

			<h2 class="vestnik_passport__group">{translate key="plugins.themes.vestnik.privacy.group.yours"}</h2>
			<dl class="vestnik_passport__list">
				<dt>{translate key="plugins.themes.vestnik.privacy.edit"}</dt>
				<dd><a href="{url page="user" op="profile"}">{translate key="plugins.themes.vestnik.privacy.edit.value"}</a></dd>
				<dt>{translate key="plugins.themes.vestnik.privacy.mailing"}</dt>
				<dd>{translate key="plugins.themes.vestnik.privacy.mailing.value"}</dd>
				<dt>{translate key="plugins.themes.vestnik.privacy.questions"}</dt>
				<dd><a href="{url page="about" op="contact"}">{translate key="plugins.themes.vestnik.privacy.questions.value"}</a></dd>
			</dl>
		</section>

		{* Тем же списком, что «Другие страницы раздела» на страницах политик:
		   соседние пункты меню «О журнале». *}
		<nav class="vestnik_related" aria-labelledby="vestnikPrivacyRelated">
			<h2 id="vestnikPrivacyRelated">{translate key="plugins.themes.vestnik.privacy.related"}</h2>
			<ul>
				<li><a href="{url page="publication-details"}">{translate key="plugins.themes.vestnik.privacy.related.details"}</a></li>
				<li><a href="{url page="open-access"}">{translate key="plugins.themes.vestnik.about.links.openAccess"}</a></li>
				<li><a href="{url page="about" op="contact"}">{translate key="about.contact"}</a></li>
			</ul>
		</nav>
	{/if}
</div><!-- .page -->

{include file="frontend/components/footer.tpl"}
