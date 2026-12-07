{**
 * «Редакционная политика»: вводная строка и карточка - тем же видом, что
 * «Открытый доступ» и «Выходные данные».
 *}
<p class="vestnik_policy_lead">{translate key="plugins.themes.vestnik.ep.lead" name=$currentContext->getLocalizedName()|escape}</p>

<section class="vestnik_imprint">
	<h2 class="vestnik_passport__group">{translate key="plugins.themes.vestnik.ep.group.manuscripts"}</h2>
	<dl class="vestnik_passport__list">
		<dt>{translate key="plugins.themes.vestnik.passport.languages"}</dt>
		<dd>{translate key="plugins.themes.vestnik.passport.languages.value"}</dd>
		<dt>{translate key="plugins.themes.vestnik.passport.articleTypes"}</dt>
		<dd>{translate key="plugins.themes.vestnik.passport.articleTypes.value"}</dd>
		<dt>{translate key="plugins.themes.vestnik.ep.length"}</dt>
		<dd>{translate key="plugins.themes.vestnik.ep.length.value"}</dd>
		<dt>{translate key="plugins.themes.vestnik.ep.structure"}</dt>
		<dd>{translate key="plugins.themes.vestnik.ep.structure.value"}</dd>
		<dt>{translate key="plugins.themes.vestnik.ep.submission"}</dt>
		<dd>{translate key="plugins.themes.vestnik.ep.submission.value"}<br><a href="{url page="about" op="submissions" anchor="howToSubmit"}">{translate key="plugins.themes.vestnik.about.howToSubmit"} <span aria-hidden="true">→</span></a></dd>
	</dl>

	<h2 class="vestnik_passport__group">{translate key="plugins.themes.vestnik.ep.group.path"}</h2>
	<dl class="vestnik_passport__list">
		<dt>{translate key="plugins.themes.vestnik.ep.screening"}</dt>
		<dd>{translate key="plugins.themes.vestnik.ep.screening.value"}</dd>
		<dt>{translate key="plugins.themes.vestnik.ep.originality"}</dt>
		<dd>{translate key="plugins.themes.vestnik.ep.originality.value"}</dd>
		<dt>{translate key="plugins.themes.vestnik.passport.review"}</dt>
		<dd>{translate key="plugins.themes.vestnik.ep.review.value"}<br><a href="{url page="peer-review"}">{translate key="plugins.themes.vestnik.about.links.peerReview"} <span aria-hidden="true">→</span></a></dd>
		<dt>{translate key="plugins.themes.vestnik.ep.revisions"}</dt>
		<dd>{translate key="plugins.themes.vestnik.ep.revisions.value"}</dd>
		<dt>{translate key="plugins.themes.vestnik.ep.decision"}</dt>
		<dd>{translate key="plugins.themes.vestnik.ep.decision.value"}</dd>
		<dt>{translate key="plugins.themes.vestnik.ep.term"}</dt>
		<dd>{translate key="plugins.themes.vestnik.ep.term.value"}</dd>
	</dl>

	<h2 class="vestnik_passport__group">{translate key="plugins.themes.vestnik.ep.group.limits"}</h2>
	<dl class="vestnik_passport__list">
		<dt>{translate key="plugins.themes.vestnik.passport.perAuthor"}</dt>
		<dd>{translate key="plugins.themes.vestnik.passport.perAuthor.value"}</dd>
		<dt>{translate key="plugins.themes.vestnik.passport.coauthors"}</dt>
		<dd>{translate key="plugins.themes.vestnik.passport.coauthors.value"}</dd>
		<dt>{translate key="plugins.themes.vestnik.ep.rejected"}</dt>
		<dd>
			<ul class="vestnik_passport__schedule">
				<li>{translate key="plugins.themes.vestnik.ep.rejected.scope"}</li>
				<li>{translate key="plugins.themes.vestnik.ep.rejected.published"}</li>
				<li>{translate key="plugins.themes.vestnik.ep.rejected.errors"}</li>
				<li>{translate key="plugins.themes.vestnik.ep.rejected.machine"}</li>
				<li>{translate key="plugins.themes.vestnik.ep.rejected.facts"}</li>
			</ul>
		</dd>
	</dl>

	<h2 class="vestnik_passport__group">{translate key="plugins.themes.vestnik.ep.group.after"}</h2>
	<dl class="vestnik_passport__list">
		<dt>{translate key="plugins.themes.vestnik.passport.access"}</dt>
		<dd>{translate key="plugins.themes.vestnik.ep.access.value"}<br><a href="{url page="open-access"}">{translate key="plugins.themes.vestnik.about.links.openAccess"} <span aria-hidden="true">→</span></a></dd>
		<dt>{translate key="plugins.themes.vestnik.passport.ethics"}</dt>
		<dd>{translate key="plugins.themes.vestnik.passport.ethics.value"}</dd>
		<dt>{translate key="plugins.themes.vestnik.ep.errors"}</dt>
		<dd>{translate key="plugins.themes.vestnik.ep.errors.value"}<br><a href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="about" op="contact"}">{translate key="about.contact"} <span aria-hidden="true">→</span></a></dd>
	</dl>
</section>
