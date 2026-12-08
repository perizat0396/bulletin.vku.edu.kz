{**
 * plugins/themes/vestnik/templates/frontend/components/footer.tpl
 *
 * Копия подвала ядра OJS 3.5.0-6, перестроенная в колонки: о портале, колонки меню шапки («О журнале», «Редакция»,
 * «Информация», «Навигация»), ниже строкой «Индексация и сервисы», затем
 * реквизиты редакции (pageFooter) и строка с годом.
 *}

	</div><!-- pkp_structure_main -->

	{* Общая боковая колонка внутренних страниц (вид aside из VestnikThemePlugin::pageKind). *}
	{if $vestnikPageKind == 'aside'}
		<aside class="vestnik_page_aside vestnik_journal_aside" aria-label="{translate|escape key="plugins.themes.vestnik.aside.title"}">
			{include file="frontend/components/vestnikAside.tpl"}
		</aside>
	{/if}

	{* Sidebars *}
	{if empty($isFullWidth)}
		{capture assign="sidebarCode"}{call_hook name="Templates::Common::Sidebar"}{/capture}
		{if $sidebarCode}
			<div class="pkp_structure_sidebar left" role="complementary">
				{$sidebarCode}
			</div><!-- pkp_sidebar.left -->
		{/if}
	{/if}
</div><!-- pkp_structure_content -->

<div class="pkp_structure_footer_wrapper" role="contentinfo">
	<a id="pkp_content_footer"></a>

	<div class="pkp_structure_footer">

		<div class="vf_cta">
			<p class="vf_cta__title">{translate key="plugins.themes.vestnik.footer.cta"}</p>
			<a class="vf_cta__btn" href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="about" op="submissions"}">{translate key="plugins.themes.vestnik.action.submit"}</a>
		</div>

		{* Колонки: о портале, меню шапки, индексация.
		   Контакты редакции ниже - из настройки pageFooter. *}
		<div class="vestnik_footer_columns">
			<section class="vestnik_footer_col vestnik_footer_col--about">
				<p class="vestnik_footer_col__brand">{$vestnikTitle.brand|escape}</p>
				<p>{translate key="plugins.themes.vestnik.footer.platform"}</p>
				<a href="https://www.vku.edu.kz" rel="noopener external" target="_blank">{translate key="plugins.themes.vestnik.universitySite"} <span aria-hidden="true">&#8599;</span></a>
			</section>

			{if $currentContext}
				{* Колонки навигации - из меню шапки, см. vestnikFooterMenu.tpl. *}
				{load_menu name="primary" path="frontend/components/vestnikFooterMenu.tpl" id="vestnikFooterMenu"}
			{/if}

			{if !$currentContext && $vestnikFooterJournals}
				<nav class="vestnik_footer_col vestnik_footer_col--series" aria-labelledby="vestnikFooterSeries">
					<h2 id="vestnikFooterSeries">{translate key="plugins.themes.vestnik.footer.series"}</h2>
					<ul>
						{foreach from=$vestnikFooterJournals item=footerJournal}
							<li><a href="{url journal=$footerJournal.path}">{$footerJournal.name|escape}</a></li>
						{/foreach}
					</ul>
				</nav>
				{* Издатель: тот же блок, что в подвале серий (настройка журнала
				   pageFooter). *}
				{if $vestnikPublisherBlock}
					<section class="vestnik_footer_col vestnik_footer_col--publisher" aria-labelledby="vestnikFooterPublisher">
						<h2 id="vestnikFooterPublisher">{translate key="plugins.themes.vestnik.footer.publisher"}</h2>
						{$vestnikPublisherBlock|strip_unsafe_html}
					</section>
				{/if}
			{/if}

		{if $currentContext}
			<section class="vestnik_services vestnik_footer_col" aria-labelledby="vestnikServicesTitle">
				<h2 id="vestnikServicesTitle" class="vestnik_services__title">
					{translate key="plugins.themes.vestnik.services"}
				</h2>
				<ul class="vestnik_services__list">
					<li class="vestnik_services__item">
						<a class="vestnik_services__name" href="https://www.crossref.org/" rel="noopener external" target="_blank">Crossref</a>
						<span class="vestnik_services__note">
							{translate key="plugins.themes.vestnik.services.crossref" prefix=$currentContext->getData('doiPrefix')}
						</span>
					</li>
					<li class="vestnik_services__item">
						<a class="vestnik_services__name" href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="oai"}" rel="noopener">OAI-PMH</a>
						<span class="vestnik_services__note">
							{translate key="plugins.themes.vestnik.services.oai"}
						</span>
					</li>
					{* Ленты RSS и Atom в подвале не показываем: нажав,
					   посетитель видит XML-код. *}
					<li class="vestnik_services__item">
						<span class="vestnik_services__name">Google Scholar</span>
						<span class="vestnik_services__note">
							{translate key="plugins.themes.vestnik.services.scholar"}
						</span>
					</li>
				</ul>
			</section>
		{/if}
		</div>

		{if $pageFooter}
			<div class="pkp_footer_content">
				{$pageFooter}
			</div>
		{/if}

		<div class="pkp_brand_footer">
			<p class="vestnik_footer_copy">&copy; {$smarty.now|date_format:"Y"} {$vestnikTitle.brand|escape}</p>
			<a href="{url page="about" op="aboutThisPublishingSystem"}">
				<img alt="{translate key="about.aboutThisPublishingSystem"}" src="{$baseUrl}/{$brandImage}">
			</a>
		</div>
	</div>
</div><!-- pkp_structure_footer_wrapper -->

</div><!-- pkp_structure_page -->

{load_script context="frontend"}

{call_hook name="Templates::Common::Footer::PageFooter"}
</body>
</html>
