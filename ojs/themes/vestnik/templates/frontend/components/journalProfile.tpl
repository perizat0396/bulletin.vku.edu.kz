{**
 * Тематика и паспорт журнала на главной серии.
 *}
<section class="vestnik_profile" id="homepageAbout" aria-labelledby="vestnikProfileTitle">
	<div class="vestnik_profile__intro">
		<h2 id="vestnikProfileTitle">{translate key="plugins.themes.vestnik.scope"}</h2>
		{if $vestnikSections && $vestnikSections->count()}
			<ul class="vestnik_profile__scope">
				{foreach from=$vestnikSections item=section}
					<li>{$section->getLocalizedTitle()|escape}</li>
				{/foreach}
			</ul>
		{/if}
		{* На самой странице «О журнале» ссылка на неё не нужна. *}
		{if !$vestnikOnAboutPage}
			<a class="vestnik_profile__more" href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="about"}">
				{translate key="plugins.themes.vestnik.action.about"} <span aria-hidden="true">→</span>
			</a>
		{/if}
	</div>
	{* На главной паспорт - краткая сводка и кнопка, полный паспорт в окне;
	   на странице «О журнале» он остаётся на странице целиком. *}
	{if !$vestnikOnAboutPage}
		<div class="vestnik_passport_summary">
			<div class="vestnik_passport_summary__head">
				<h2>{translate key="plugins.themes.vestnik.passport"}</h2>
				<button type="button" class="vestnik_pill" data-vestnik-open="vestnikPassportDialog">{translate key="plugins.themes.vestnik.passport.open"}</button>
			</div>
			<ul class="vestnik_passport_summary__grid">
				<li><span>{translate key="plugins.themes.vestnik.passport.status"}</span><b>{if $currentContext->getEnabled()}{translate key="plugins.themes.vestnik.status.active"}{else}{translate key="plugins.themes.vestnik.status.archived"}{/if}</b></li>
				<li><span>{translate key="plugins.themes.vestnik.passport.frequency"}</span><b>{translate key="plugins.themes.vestnik.passport.frequency.value"}</b></li>
				<li><span>{translate key="plugins.themes.vestnik.passport.languages"}</span><b>{translate key="plugins.themes.vestnik.passport.languages.value"}</b></li>
				{if $publisher}<li><span>{translate key="plugins.themes.vestnik.passport.founder"}</span><b>{$publisher|escape}</b></li>{/if}
			</ul>
		</div>
		<dialog class="vestnik_profile__facts vestnik_passport_dialog" id="vestnikPassportDialog" aria-labelledby="vestnikPassportTitle">
			<form method="dialog" class="vestnik_passport_dialog__close"><button type="submit" aria-label="{translate|escape key="common.close"}">&times;</button></form>
	{else}
	<div class="vestnik_profile__facts">
	{/if}
		<h2{if !$vestnikOnAboutPage} id="vestnikPassportTitle"{/if}>{translate key="plugins.themes.vestnik.passport"}</h2>

		<h3 class="vestnik_passport__group">{translate key="plugins.themes.vestnik.passport.group.edition"}</h3>
		<dl class="vestnik_passport__list">
			<dt>{translate key="plugins.themes.vestnik.passport.status"}</dt>
			<dd>
				{if $currentContext->getEnabled()}
					{translate key="plugins.themes.vestnik.status.active"}
				{else}
					{translate key="plugins.themes.vestnik.status.archived"}
				{/if}
			</dd>
			{* Учредитель по ТЗ - тот же университет, что издатель; печатную
			   версию выпускает издательство «Берел». *}
			{if $publisher}
				<dt>{translate key="plugins.themes.vestnik.passport.founder"}</dt>
				<dd>{$publisher|escape}</dd>
			{/if}
			<dt>{translate key="plugins.themes.vestnik.passport.print"}</dt>
			<dd>{translate key="plugins.themes.vestnik.passport.print.value"}</dd>
			<dt>{translate key="plugins.themes.vestnik.passport.languages"}</dt>
			<dd>{translate key="plugins.themes.vestnik.passport.languages.value"}</dd>
			<dt>{translate key="plugins.themes.vestnik.passport.frequency"}</dt>
			<dd>{translate key="plugins.themes.vestnik.passport.frequency.value"}</dd>
			{if $vestnikSchedule}
				<dt>{translate key="plugins.themes.vestnik.passport.schedule"}</dt>
				<dd>
					<ul class="vestnik_passport__schedule">
						{foreach from=$vestnikSchedule item=row}
							<li>{translate key="plugins.themes.vestnik.passport.schedule.row" number=$row.number out=$row.out deadline=$row.deadline}</li>
						{/foreach}
					</ul>
				</dd>
			{/if}
			<dt>{translate key="plugins.themes.vestnik.passport.history"}</dt>
			<dd>{translate key="plugins.themes.vestnik.passport.history.value"}</dd>
			<dt>{translate key="plugins.themes.vestnik.passport.territory"}</dt>
			<dd>{translate key="plugins.themes.vestnik.passport.territory.value"}</dd>
		</dl>

		<h3 class="vestnik_passport__group">{translate key="plugins.themes.vestnik.passport.group.review"}</h3>
		<dl class="vestnik_passport__list">
			<dt>{translate key="plugins.themes.vestnik.passport.review"}</dt>
			<dd>{translate key="plugins.themes.vestnik.passport.review.value"}</dd>
			<dt>{translate key="plugins.themes.vestnik.passport.articleTypes"}</dt>
			<dd>{translate key="plugins.themes.vestnik.passport.articleTypes.value"}</dd>
			{* Ограничения из правил для авторов (ТЗ). *}
			<dt>{translate key="plugins.themes.vestnik.passport.perAuthor"}</dt>
			<dd>{translate key="plugins.themes.vestnik.passport.perAuthor.value"}</dd>
			<dt>{translate key="plugins.themes.vestnik.passport.coauthors"}</dt>
			<dd>{translate key="plugins.themes.vestnik.passport.coauthors.value"}</dd>
			<dt>{translate key="plugins.themes.vestnik.passport.ethics"}</dt>
			<dd>{translate key="plugins.themes.vestnik.passport.ethics.value"}</dd>
			<dt>{translate key="plugins.themes.vestnik.passport.submissionSystem"}</dt>
			<dd>{translate key="plugins.themes.vestnik.passport.submissionSystem.value"}</dd>
		</dl>

		<h3 class="vestnik_passport__group">{translate key="plugins.themes.vestnik.passport.group.access"}</h3>
		<dl class="vestnik_passport__list">
			<dt>{translate key="plugins.themes.vestnik.passport.access"}</dt>
			<dd>{translate key="plugins.themes.vestnik.passport.access.value"}</dd>
			{if $printIssn}
				<dt>{translate key="plugins.themes.vestnik.issnPrint"}</dt>
				<dd><a href="https://portal.issn.org/resource/ISSN/{$printIssn|escape:'url'}" rel="noopener external" target="_blank" title="{translate|escape key="plugins.themes.vestnik.issnPortal"}">{$printIssn|escape}</a></dd>
			{/if}
			{if $onlineIssn}
				<dt>{translate key="plugins.themes.vestnik.issnOnline"}</dt>
				<dd><a href="https://portal.issn.org/resource/ISSN/{$onlineIssn|escape:'url'}" rel="noopener external" target="_blank" title="{translate|escape key="plugins.themes.vestnik.issnPortal"}">{$onlineIssn|escape}</a></dd>
			{/if}
			{if $currentContext->getData('enableDois') && $doiPrefix}
				<dt>{translate key="plugins.themes.vestnik.passport.doi"}</dt>
				<dd>{translate key="plugins.themes.vestnik.passport.doi.value" prefix=$doiPrefix}</dd>
			{/if}
			{* Только то, что работает сейчас: метаданные для Google Scholar,
			   OAI-PMH и ленты. Индексы и базы - когда заказчик их подтвердит. *}
			<dt>{translate key="plugins.themes.vestnik.passport.metadata"}</dt>
			<dd>
				Google Scholar,
				<a href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="oai"}">OAI-PMH</a>,
				<a href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="gateway" op="plugin" path=["WebFeedGatewayPlugin", "rss2"]}">RSS</a>
			</dd>
		</dl>
		{* Паспорт - кратко; полностью, с названием на трёх языках и адресами, -
		   на «Выходных данных». *}
		<a class="vestnik_profile__more vestnik_profile__all" href="{url page="publication-details"}">
			{translate key="plugins.themes.vestnik.passport.allDetails"} <span aria-hidden="true">→</span>
		</a>
	{if $vestnikOnAboutPage}</div>{else}</dialog>{/if}
	{* «О журнале»: страницы политик и правил тем же списком
	   «ссылка и строка пояснения», что на страницах «Читателям» и
	   «Библиотекам». *}
	{if $vestnikOnAboutPage}
		<section class="vestnik_info_links vestnik_profile__links" aria-labelledby="vestnikAboutLinks">
			<h2 id="vestnikAboutLinks">{translate key="plugins.themes.vestnik.about.links"}</h2>
			<ul>
				<li>
					<a href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="about" op="editorialMasthead"}">{translate key="plugins.themes.vestnik.masthead.title"}</a>
					<p>{translate key="plugins.themes.vestnik.about.links.mastheadNote"}</p>
				</li>
				<li>
					<a href="{url page="editorial-policy"}">{translate key="plugins.themes.vestnik.about.links.editorialPolicy"}</a>
					<p>{translate key="plugins.themes.vestnik.about.links.editorialPolicyNote"}</p>
				</li>
				<li>
					<a href="{url page="peer-review"}">{translate key="plugins.themes.vestnik.about.links.peerReview"}</a>
					<p>{translate key="plugins.themes.vestnik.about.links.peerReviewNote"}</p>
				</li>
				<li>
					<a href="{url page="publication-ethics"}">{translate key="plugins.themes.vestnik.about.links.ethics"}</a>
					<p>{translate key="plugins.themes.vestnik.about.links.ethicsNote"}</p>
				</li>
				<li>
					<a href="{url page="open-access"}">{translate key="plugins.themes.vestnik.about.links.openAccess"}</a>
					<p>{translate key="plugins.themes.vestnik.about.links.openAccessNote"}</p>
				</li>
				<li>
					<a href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="about" op="submissions"}">{translate key="plugins.themes.vestnik.about.links.guidelines"}</a>
					<p>{translate key="plugins.themes.vestnik.about.links.guidelinesNote"}</p>
				</li>
			</ul>
		</section>
	{/if}
</section>
