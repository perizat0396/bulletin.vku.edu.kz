{**
 * «Открытый доступ»: вводная строка и условия доступа карточкой.
 *}
{assign var="doiPrefix" value=$currentContext->getData('doiPrefix')}

<p class="vestnik_policy_lead">{translate key="plugins.themes.vestnik.oa.lead" name=$currentContext->getLocalizedName()|escape}</p>

<section class="vestnik_imprint">
	<h2 class="vestnik_passport__group">{translate key="plugins.themes.vestnik.oa.group.readers"}</h2>
	<dl class="vestnik_passport__list">
		<dt>{translate key="plugins.themes.vestnik.passport.access"}</dt>
		<dd>{translate key="plugins.themes.vestnik.oa.access.value"}</dd>
		<dt>{translate key="plugins.themes.vestnik.oa.use"}</dt>
		<dd>{translate key="plugins.themes.vestnik.oa.use.value"}</dd>
		<dt>{translate key="plugins.themes.vestnik.oa.formats"}</dt>
		<dd>{translate key="plugins.themes.vestnik.oa.formats.value"}</dd>
		<dt>{translate key="plugins.themes.vestnik.oa.archive"}</dt>
		<dd><a href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="issue" op="archive"}">{translate key="plugins.themes.vestnik.oa.archive.value"}</a></dd>
	</dl>

	<h2 class="vestnik_passport__group">{translate key="plugins.themes.vestnik.oa.group.authors"}</h2>
	<dl class="vestnik_passport__list">
		<dt>{translate key="plugins.themes.vestnik.oa.when"}</dt>
		<dd>{translate key="plugins.themes.vestnik.oa.when.value"}</dd>
		{if $currentContext->getData('enableDois') && $doiPrefix}
			<dt>{translate key="plugins.themes.vestnik.passport.doi"}</dt>
			<dd>{translate key="plugins.themes.vestnik.oa.doi.value" prefix=$doiPrefix}</dd>
		{/if}
	</dl>

	<h2 class="vestnik_passport__group">{translate key="plugins.themes.vestnik.oa.group.metadata"}</h2>
	<dl class="vestnik_passport__list">
		<dt>{translate key="plugins.themes.vestnik.oa.search"}</dt>
		<dd>Google Scholar</dd>
		<dt>OAI-PMH</dt>
		<dd><a href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="oai"}">{translate key="plugins.themes.vestnik.oa.oai.value"}</a></dd>
		<dt>{translate key="plugins.themes.vestnik.oa.feeds"}</dt>
		<dd>
			<a href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="gateway" op="plugin" path=["WebFeedGatewayPlugin", "rss2"]}">RSS</a>,
			<a href="{url router=PKP\core\PKPApplication::ROUTE_PAGE page="gateway" op="plugin" path=["WebFeedGatewayPlugin", "atom"]}">Atom</a>
		</dd>
	</dl>
</section>
