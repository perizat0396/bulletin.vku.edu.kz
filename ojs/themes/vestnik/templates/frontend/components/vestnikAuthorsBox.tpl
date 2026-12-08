{**
 * plugins/themes/vestnik/templates/frontend/components/vestnikAuthorsBox.tpl
 *
 * Блок «Авторам» рядом с паспортом журнала на главной серии.
 *}
<section class="vestnik_authors_box" aria-labelledby="vestnikAuthorsBoxTitle">
	<h2 id="vestnikAuthorsBoxTitle">{translate key="plugins.themes.vestnik.authorsBox.title"}</h2>
	<ul>
		<li><a href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="about" op="submissions" anchor="authorGuidelines"}">{translate key="plugins.themes.vestnik.authorsBox.guidelines"}</a></li>
		<li><a href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="peer-review"}">{translate key="plugins.themes.vestnik.authorsBox.review"}</a></li>
		<li><a href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="publication-ethics"}">{translate key="plugins.themes.vestnik.authorsBox.ethics"}</a></li>
		<li><a href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="open-access"}">{translate key="plugins.themes.vestnik.openAccess"}</a></li>
	</ul>
	<div class="vestnik_authors_box__foot">
		{if $vestnikDeadline}
			<p class="vestnik_authors_box__deadline">{translate key="plugins.themes.vestnik.hero.deadlineLabel"} <b>{$vestnikDeadline.deadline|escape}</b></p>
		{/if}
		<a class="vestnik_authors_box__cta" href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="about" op="submissions"}">{translate key="plugins.themes.vestnik.action.submit"}</a>
	</div>
</section>
