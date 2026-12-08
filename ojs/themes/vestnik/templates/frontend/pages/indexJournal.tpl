{**
 * plugins/themes/vestnik/templates/frontend/pages/indexJournal.tpl
 *
 * Главная страница серии.
 *
 * @uses $currentContext Journal текущая серия
 * @uses $issue Issue текущий выпуск, если опубликован
 * @uses $issueGalleys файлы текущего выпуска (PDF всего выпуска)
 * @uses $vestnikTitle название на две части: журнал и серия
 * @uses $vestnikSections, $vestnikRecentIssues, $vestnikIssueTiles, $vestnikStats,
 *       $vestnikCharts, $vestnikDeadline, $vestnikSchedule, $vestnikMostRead,
 *       $vestnikContact - из VestnikThemePlugin::addJournalIndexData()
 *}
{include file="frontend/components/header.tpl" pageTitleTranslated=$currentJournal->getLocalizedName()}

{assign var="printIssn" value=$currentContext->getData('printIssn')}
{assign var="onlineIssn" value=$currentContext->getData('onlineIssn')}
{* Настройка publisherInstitution в OJS одна на все языки, поэтому название
   издателя берём из переводов темы. *}
{capture assign="publisher"}{translate key="plugins.themes.vestnik.publisher"}{/capture}
{assign var="doiPrefix" value=$currentContext->getData('doiPrefix')}

{assign var="seriesImg" value="`$baseUrl`/plugins/themes/vestnik/assets/series/`$currentContext->getPath()`"}
<div class="page_index_journal vestnik_journal">

	{call_hook name="Templates::Index::journal"}

	{assign var="issueCover" value=""}
	{if $issue}{assign var="issueCover" value=$issue->getLocalizedCoverImageUrl()}{/if}

	{* Первый экран: название, описание и факты слева, обложка справа. *}
	<header class="vestnik_hero" style="--vh: url('{$seriesImg}/hero.jpg'), url('{$seriesImg}/hero.svg')">
		<div class="vestnik_hero__text">
			<a class="vestnik_hero__back" href="{url journal="index"}"><span class="fa fa-long-arrow-left" aria-hidden="true"></span> {translate key="plugins.themes.vestnik.action.allJournals"}</a>
			<p class="vestnik_hero__kicker">{translate key="plugins.themes.vestnik.journal.kicker"}</p>
			<h1>
				{if $vestnikTitle.series}
					<span class="vestnik_hero__brand">{$vestnikTitle.brand|escape}</span>
					<span class="vestnik_hero__series">{$vestnikTitle.series|escape}</span>
				{else}
					{$currentContext->getLocalizedName()|escape}
				{/if}
			</h1>
			{* Описание серии из настроек журнала; пока редакция его не
			   написала - общее описание журнала из ТЗ. *}
			<div class="vestnik_hero__lead">
				<p>{translate key="plugins.themes.vestnik.journal.lead"}</p>
			</div>
			<p class="vestnik_actions vestnik_hero__actions">
				<a class="vestnik_actions__primary" href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="about" op="submissions"}">{translate key="plugins.themes.vestnik.action.submit"} <span aria-hidden="true">→</span></a>
				<a class="vestnik_hero__link" href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="about" op="submissions" anchor="authorGuidelines"}">{translate key="plugins.themes.vestnik.action.authorInfo"}</a>
			</p>
			{* Факты строкой: история и периодичность из ТЗ, остальное - что
			   настроено в OJS. *}
			<ul class="vestnik_hero__issn">
				<li>{translate key="plugins.themes.vestnik.journal.since"}</li>
				<li>{translate key="plugins.themes.vestnik.journal.frequency"}</li>
				{if $printIssn}<li><span>{translate key="plugins.themes.vestnik.issnPrint"}</span> <a href="https://portal.issn.org/resource/ISSN/{$printIssn|escape:'url'}" rel="noopener external" target="_blank" title="{translate|escape key="plugins.themes.vestnik.issnPortal"}">{$printIssn|escape}</a></li>{/if}
				{if $onlineIssn}<li><span>{translate key="plugins.themes.vestnik.issnOnline"}</span> <a href="https://portal.issn.org/resource/ISSN/{$onlineIssn|escape:'url'}" rel="noopener external" target="_blank" title="{translate|escape key="plugins.themes.vestnik.issnPortal"}">{$onlineIssn|escape}</a></li>{/if}
				{if $doiPrefix}<li><span>DOI</span> {$doiPrefix|escape}</li>{/if}
				<li>{translate key="plugins.themes.vestnik.openAccess"}</li>
			</ul>
			{* Факты, как у Жетысу: члены редакции появятся, когда их назначат
			   в OJS и отметят для состава редакции. *}
			<dl class="vestnik_hero__facts">
				{foreach from=$vestnikFacts.editors item=editorRole}
					<div><dt>{$editorRole.role|escape}</dt><dd>{$editorRole.names|escape}</dd></div>
				{/foreach}
				{if $vestnikFacts.publisher}
					<div><dt>{translate key="plugins.themes.vestnik.passport.publisher"}</dt><dd>{$vestnikFacts.publisher|escape}</dd></div>
				{/if}
				<div><dt>{translate key="plugins.themes.vestnik.passport.languages"}</dt><dd>{translate key="plugins.themes.vestnik.passport.languages.value"}</dd></div>
			</dl>
		</div>
		<aside class="vestnik_hero__cards" aria-label="{translate|escape key="plugins.themes.vestnik.hero.cardsLabel"}">
			{if $vestnikDeadline}
				<div class="vestnik_glass vestnik_glass--accent">
					<span class="vestnik_glass__label">{translate key="plugins.themes.vestnik.hero.deadlineLabel"}</span>
					<b>{$vestnikDeadline.deadline|escape}</b>
					<span>{translate key="plugins.themes.vestnik.hero.deadlineIssue" number=$vestnikDeadline.number year=$vestnikDeadline.year out=$vestnikDeadline.out}</span>
				</div>
			{/if}
			<div class="vestnik_glass">
				<span class="vestnik_glass__label">{translate key="plugins.themes.vestnik.hero.indexLabel"}</span>
				<ul>
					{if $printIssn}<li><span>ISSN</span> {$printIssn|escape}</li>{/if}
					{if $onlineIssn}<li><span>e-ISSN</span> {$onlineIssn|escape}</li>{/if}
					{if $doiPrefix}<li><span>DOI</span> {$doiPrefix|escape}</li>{/if}
				</ul>
			</div>
			<div class="vestnik_glass">
				<span class="vestnik_glass__label">{translate key="plugins.themes.vestnik.openAccess"}</span>
				<b>{translate key="plugins.themes.vestnik.passport.review.value"}</b>
				<span>{translate key="plugins.themes.vestnik.passport.review"}</span>
			</div>
		</aside>
		{if $issueCover}
			<img class="vestnik_hero__image" src="{$issueCover|escape}" alt="{$issue->getLocalizedCoverImageAltText()|escape|default:''}">
		{else}
			{include file="frontend/components/vestnikCover.tpl" series=$vestnikTitle.series}
		{/if}
	</header>

	{* Полоса орнамента, как на первой странице портала: серия и портал -
	   одно издание. *}
	<div class="vestnik_ornament vestnik_ornament--journal" aria-hidden="true"></div>

	{* О журнале: коллаж картинок по сферам серии (c1-c4.jpg или заглушки .svg),
	   текст, три числа и подпись; как блок «About Us» в макете. *}
	<section class="vestnik_about" data-watermark="{translate|escape key="plugins.themes.vestnik.home.about"}" aria-labelledby="vestnikAboutTitle">
		<div class="vestnik_about__collage" aria-hidden="true">
			<span class="vestnik_about__pic vestnik_about__pic--1" style="--img: url('{$seriesImg}/c1.jpg'), url('{$seriesImg}/c1.svg')"></span>
			<span class="vestnik_about__pic vestnik_about__pic--2" style="--img: url('{$seriesImg}/c2.jpg'), url('{$seriesImg}/c2.svg')"></span>
			<span class="vestnik_about__pic vestnik_about__pic--3" style="--img: url('{$seriesImg}/c3.jpg'), url('{$seriesImg}/c3.svg')"></span>
			<span class="vestnik_about__pic vestnik_about__pic--4" style="--img: url('{$seriesImg}/c4.jpg'), url('{$seriesImg}/c4.svg')"></span>
			<a class="vestnik_about__badge" tabindex="-1" href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="about" op="submissions"}"><span>→</span></a>
		</div>
		<div class="vestnik_about__text">
			<p class="vestnik_eyebrow">{translate key="plugins.themes.vestnik.home.about"}</p>
			<h2 id="vestnikAboutTitle">{$vestnikTitle.brand|escape} <span>{$vestnikTitle.series|escape}</span></h2>
			<div class="vestnik_about__lead">
				{if $vestnikProfileDescription}{$vestnikProfileDescription|strip_unsafe_html}{else}<p>{translate key="plugins.themes.vestnik.home.about.text"}</p>{/if}
			</div>
			<ul class="vestnik_about__stats">
				<li><b>1999</b><span>{translate key="plugins.themes.vestnik.home.stat.since"}</span></li>
				<li><b>4</b><span>{translate key="plugins.themes.vestnik.home.stat.frequency"}</span></li>
				<li><b>3</b><span>{translate key="plugins.themes.vestnik.home.stat.languages"}</span></li>
			</ul>
			<p class="vestnik_about__sign">
				{if $vestnikFacts.editors|@count}
					{assign var="chief" value=$vestnikFacts.editors|@reset}
					<b>{$chief.names|escape}</b><span>{$chief.role|escape}</span>
				{else}
					<b>{$publisher|escape}</b>
				{/if}
			</p>
		</div>
	</section>

	{* Тематика и разделы карточками, как «Our Services» в макете. *}
	{if $vestnikSections && $vestnikSections->count()}
		<section class="vestnik_services" data-watermark="{translate|escape key="plugins.themes.vestnik.scope"}" aria-labelledby="vestnikScopeTitle">
			<div class="vestnik_services__head">
				<div>
					<h2 id="vestnikScopeTitle">{capture assign="scopeTitle"}{translate key="plugins.themes.vestnik.scope"}{/capture}{$scopeTitle|escape|regex_replace:'/(\S+)$/u':'<span>$1</span>'}</h2>
				</div>
				<a class="vestnik_pill" href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="about"}">{translate key="plugins.themes.vestnik.action.about"}</a>
			</div>
			<ul class="vestnik_services__grid">
				{foreach from=$vestnikSections item=section name=sec}
					<li class="vestnik_card">
						<span class="vestnik_card__icon" aria-hidden="true">{$smarty.foreach.sec.iteration|string_format:"%02d"}</span>
						<h3>{$section->getLocalizedTitle()|escape}</h3>
						<a href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="about" op="submissions"}">{translate key="plugins.themes.vestnik.action.submit"} <span aria-hidden="true">→</span></a>
					</li>
				{/foreach}
			</ul>
		</section>
	{/if}

	<div class="vestnik_journal_layout">
		<div class="vestnik_journal_body">
			{if $highlights->count()}
				{include file="frontend/components/highlights.tpl" highlights=$highlights}
			{/if}

			{include file="frontend/components/journalProfile.tpl"}

			{include file="frontend/objects/announcements_list.tpl" numAnnouncements=$numAnnouncementsHomepage}

			{* Текущий выпуск: номер, дата, число статей и ссылки, ниже
			   содержание. Обложка уже есть на первом экране - здесь её нет. *}
			{if $issue}
				{capture assign="issueUrl"}{url router=PKP\core\PKPApplication::ROUTE_PAGE page="issue" op="view" path=$issue->getBestIssueId()}{/capture}
				<section class="current_issue vestnik_current vestnik_current--plain">
					<a id="homepageIssue"></a>
					<div class="vestnik_current__banner">
						<div class="vestnik_current__info">
							<h2>{translate key="journal.currentIssue"}</h2>
							<p class="vestnik_current__title current_issue_title">{$issue->getIssueIdentification()|escape}</p>
							<p class="vestnik_current__meta">
								{if $issue->getDatePublished()}
									<span>{translate key="submissions.published"}: {$issue->getDatePublished()|date_format:$dateFormatShort}</span>
								{/if}
								{if $vestnikIssueArticles}
									<span>{translate key="plugins.themes.vestnik.issueArticles" number=$vestnikIssueArticles}</span>
								{/if}
							</p>
							<div class="vestnik_current__buttons">
								<a class="vestnik_current__primary" href="{$issueUrl|escape}">{translate key="plugins.themes.vestnik.issue.view"}</a>
								{* PDF всего выпуска (его собирает модуль правил) - здесь, а не
								   отдельным блоком «Весь выпуск» над содержанием. *}
								{foreach from=$issueGalleys item=galley}
									<a href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="issue" op="view" path=$issue->getBestIssueId()|to_array:$galley->getBestGalleyId()}">{translate key="plugins.themes.vestnik.issue.download"} {$galley->getGalleyLabel()|escape}</a>
								{/foreach}
								<a href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="issue" op="archive"}">{translate key="plugins.themes.vestnik.action.archive"}</a>
							</div>
						</div>
					</div>
					<h3 class="vestnik_current__toc">{translate key="plugins.themes.vestnik.issue.contents"}</h3>
					{include file="frontend/objects/issue_toc.tpl" heading="h3"}
				</section>
			{/if}

			{* Прошлые выпуски плитками: крупный номер, том и год, число статей,
			   PDF выпуска. *}
			{if $vestnikRecentIssues && $vestnikRecentIssues->count() > 1}
				<section class="vestnik_issues vestnik_tiles">
					<h2>{translate key="plugins.themes.vestnik.recentIssues"}</h2>
					<ul class="vestnik_tiles__list">
						{foreach from=$vestnikRecentIssues item=recentIssue}
							{if !$issue || $recentIssue->getId() != $issue->getId()}
								{include file="frontend/components/vestnikIssueTile.tpl" tileIssue=$recentIssue tileData=$vestnikIssueTiles[$recentIssue->getId()] tileDate=$vestnikIssueDates[$recentIssue->getId()]}
							{/if}
						{/foreach}
					</ul>
				</section>
			{elseif !$issue}
				{* Серия без выпусков: вместо пустого блока - когда ждать первый
				   выпуск и до какого числа принимают статьи. *}
				<section class="vestnik_issues vestnik_issues--empty">
					<h2>{translate key="plugins.themes.vestnik.recentIssues"}</h2>
					{if $vestnikDeadline}
						<p>{translate key="plugins.themes.vestnik.recentIssues.firstOpen" deadline=$vestnikDeadline.deadline}</p>
						<p><a href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="about" op="submissions"}">{translate key="plugins.themes.vestnik.action.submit"} <span aria-hidden="true">→</span></a></p>
					{else}
						<p>{translate key="plugins.themes.vestnik.recentIssues.empty"}</p>
					{/if}
				</section>
			{/if}

			{if $additionalHomeContent}
				<div class="additional_content">{$additionalHomeContent}</div>
			{/if}
		</div>

		{* Боковая колонка: страницы о журнале и самые читаемые статьи. *}
		<aside class="vestnik_journal_aside" aria-label="{translate|escape key="plugins.themes.vestnik.aside.title"}">
			{include file="frontend/components/vestnikAside.tpl"}
		</aside>
	</div>

	{if $vestnikStats && $vestnikStats.articles}
		<section class="vestnik_numbers">
			<h2>{translate key="plugins.themes.vestnik.numbers"}</h2>
			{* Один ряд чисел: публикации, рукописи и сроки. Сроки - медиана в
			   днях, выводится, только когда за ней хотя бы три рукописи. *}
			<ul class="vestnik_numbers__list">
				<li><b>{$vestnikStats.articles}</b><span>{translate key="plugins.themes.vestnik.numbers.articles"}</span></li>
				<li><b>{$vestnikStats.issues}</b><span>{translate key="plugins.themes.vestnik.numbers.issues"}</span></li>
				<li><b>{$vestnikStats.authors}</b><span>{translate key="plugins.themes.vestnik.numbers.authors"}</span></li>
				{if $vestnikCharts.submitted}<li><b>{$vestnikCharts.submitted}</b><span>{translate key="plugins.themes.vestnik.numbers.submitted"}</span></li>{/if}
				{if $vestnikCharts.acceptance}<li><b>{$vestnikCharts.acceptance.rate}%</b><span>{translate key="plugins.themes.vestnik.numbers.accepted"}</span></li>{/if}
				{if $vestnikStats.daysToDecision}<li><b>{$vestnikStats.daysToDecision}</b><span>{translate key="plugins.themes.vestnik.numbers.daysToDecision"}</span></li>{/if}
				{if $vestnikStats.daysToPublication}<li><b>{$vestnikStats.daysToPublication}</b><span>{translate key="plugins.themes.vestnik.numbers.daysToPublication"}</span></li>{/if}
				<li><b>{$vestnikStats.views}</b><span>{translate key="plugins.themes.vestnik.numbers.views"}</span></li>
				<li><b>{$vestnikStats.downloads}</b><span>{translate key="plugins.themes.vestnik.numbers.downloads"}</span></li>
			</ul>

			{* Графики: данные только из базы, графика без данных нет. *}
			{if $vestnikCharts.views || $vestnikCharts.submissions || $vestnikCharts.languages || $vestnikCharts.review}
				<div class="vestnik_charts">
					{foreach from=['views', 'submissions'] item=chartKey}
						{if $vestnikCharts.$chartKey}
							{assign var="chart" value=$vestnikCharts.$chartKey}
							<figure class="vestnik_chart vestnik_chart--{$chartKey}">
								<figcaption>
									<span>{$chart.title|escape}</span>
									{if $chart.years|@count > 1}
										<span class="vestnik_chart__years" role="group" aria-label="{translate|escape key="plugins.themes.vestnik.charts.year"}">
											{foreach from=$chart.years key=chartYear item=yearChart}
												<button type="button" data-year="{$chartYear}" aria-pressed="{if $chartYear == $chart.current}true{else}false{/if}">{$chartYear}</button>
											{/foreach}
										</span>
									{else}
										<span class="vestnik_chart__year">{$chart.current}</span>
									{/if}
								</figcaption>
								{foreach from=$chart.years key=chartYear item=yearChart}
									<div class="vestnik_chart__panel" data-year="{$chartYear}"{if $chartYear != $chart.current} hidden{/if}>
										{$yearChart.svg}
										{$yearChart.table}
									</div>
								{/foreach}
							</figure>
						{/if}
					{/foreach}

					{if $vestnikCharts.languages}
						<figure class="vestnik_chart vestnik_chart--languages">
							<figcaption>{translate key="plugins.themes.vestnik.charts.languages"}</figcaption>
							<ul class="vestnik_langbars">
								{foreach from=$vestnikCharts.languages item=language}
									<li>
										<span class="vestnik_langbars__name">{$language.name|escape}</span>
										<span class="vestnik_langbars__track" aria-hidden="true"><span class="vestnik_langbars__bar" style="width: {$language.percent}%"></span></span>
										<span class="vestnik_langbars__value">{$language.percent}% <small>({$language.count})</small></span>
									</li>
								{/foreach}
							</ul>
						</figure>
					{/if}

					{* Итоги рассмотрения одной полосой: принято, отклонено, на
					   рассмотрении - в том же стиле, что языки. *}
					{if $vestnikCharts.review}
						{assign var="review" value=$vestnikCharts.review}
						<figure class="vestnik_chart vestnik_chart--review">
							<figcaption>{translate key="plugins.themes.vestnik.charts.review"}</figcaption>
							<span class="vestnik_review__bar" aria-hidden="true">
								{if $review.accepted}<span class="vestnik_review__part vestnik_review__part--accepted" style="width: {$review.acceptedPercent}%"></span>{/if}
								{if $review.declined}<span class="vestnik_review__part vestnik_review__part--declined" style="width: {$review.declinedPercent}%"></span>{/if}
								{if $review.inWork}<span class="vestnik_review__part vestnik_review__part--work" style="width: {$review.inWorkPercent}%"></span>{/if}
							</span>
							<ul class="vestnik_review__legend">
								<li class="vestnik_review__key vestnik_review__key--accepted">{translate key="plugins.themes.vestnik.review.accepted"}: <b>{$review.accepted}</b></li>
								<li class="vestnik_review__key vestnik_review__key--declined">{translate key="plugins.themes.vestnik.review.declined"}: <b>{$review.declined}</b></li>
								<li class="vestnik_review__key vestnik_review__key--work">{translate key="plugins.themes.vestnik.review.inWork"}: <b>{$review.inWork}</b></li>
							</ul>
						</figure>
					{/if}
				</div>
			{/if}
		</section>
	{/if}

	{* «Как опубликоваться»: четыре шага с правилами, которые сайт и правда
	   проверяет (модуль vestnikRules), и ближайший срок подачи по графику. *}
	<section class="vestnik_publish" data-watermark="{translate|escape key="plugins.themes.vestnik.publish.title"}" aria-labelledby="vestnikPublishTitle">
		<div class="vestnik_publish__head">
			<p class="vestnik_eyebrow">{translate key="plugins.themes.vestnik.action.submit"}</p>
			<h2 id="vestnikPublishTitle">{capture assign="pubTitle"}{translate key="plugins.themes.vestnik.publish.title"}{/capture}{$pubTitle|escape|regex_replace:'/(\S+)$/u':'<span>$1</span>'}</h2>
			{if $vestnikDeadline}
				<p class="vestnik_publish__deadline">{translate key="plugins.themes.vestnik.publish.deadline" number=$vestnikDeadline.number year=$vestnikDeadline.year deadline=$vestnikDeadline.deadline out=$vestnikDeadline.out}</p>
			{/if}
		</div>
		<ol class="vestnik_publish__steps">
			{foreach from=[1, 2, 3, 4] item=step}
				<li>
					<b>{translate key="plugins.themes.vestnik.publish.step`$step`"}</b>
					<span>{translate key="plugins.themes.vestnik.publish.step`$step`.text"}</span>
				</li>
			{/foreach}
		</ol>
	</section>

	<div class="vestnik_ornament vestnik_ornament--journal vestnik_ornament--footer" aria-hidden="true"></div>

	{* «Стандарты журнала» и «Порядок подачи» убраны с главной: то же самое
	   есть в «Паспорте журнала» и в «Как опубликоваться». *}

	{if $vestnikContact.email || $vestnikContact.address}
		<section class="vestnik_home_contacts">
			<h2>{translate key="plugins.themes.vestnik.contacts"}</h2>
			<dl>
				{if $vestnikContact.address}
					<dt>{translate key="plugins.themes.vestnik.contacts.address"}</dt>
					{* Ссылка на карту вместо встроенной карты: встроенная грузит
					   чужой скрипт и передаёт ему данные посетителя. *}
					<dd>{$vestnikContact.address|escape} <a class="vestnik_home_contacts__map" href="https://www.openstreetmap.org/search?query={$vestnikContact.address|escape:'url'}" rel="noopener external" target="_blank">{translate key="plugins.themes.vestnik.contacts.map"}</a></dd>
				{/if}
				{if $vestnikContact.email}
					<dt>{translate key="plugins.themes.vestnik.contacts.email"}</dt>
					<dd><a href="mailto:{$vestnikContact.email|escape}">{$vestnikContact.email|escape}</a></dd>
				{/if}
			</dl>
			<a class="vestnik_home_contacts__more" href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="about" op="contact"}">{translate key="plugins.themes.vestnik.contacts.all"} <span aria-hidden="true">→</span></a>
		</section>
	{/if}
</div><!-- .page -->

{include file="frontend/components/footer.tpl"}
