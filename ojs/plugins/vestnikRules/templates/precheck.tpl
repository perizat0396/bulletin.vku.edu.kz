{**
 * plugins/generic/vestnikRules/templates/precheck.tpl
 *
 * Отчёт автопроверки статьи для секретаря. Автору отчёт не показывается.
 *}
{extends file="layouts/backend.tpl"}

{block name="page"}
	<h1 class="app__pageHeading">
		{translate key="plugins.generic.vestnikRules.precheck.title"}: {$vestnikTitle|escape}
	</h1>
	<p class="app__pageDescription">
		<a href="{$vestnikBackUrl|escape}">{translate key="plugins.generic.vestnikRules.precheck.back"}</a>
		· {translate key="plugins.generic.vestnikRules.precheck.hint"}
	</p>

	{if $vestnikSaved}
		<notification type="success" role="status">{translate key="plugins.generic.vestnikRules.precheck.saved.`$vestnikSaved`"}</notification>
	{/if}
	{if $vestnikError}
		<notification type="warning" role="alert">{translate key=$vestnikError}</notification>
	{/if}

	<div class="vestnik_precheck">
		<p>
			<span class="vestnik_originality__status vestnik_precheck__state--{$vestnikState|escape}">
				{translate key="plugins.generic.vestnikRules.precheck.state.`$vestnikState`"}
			</span>
			{if $vestnikReport && $vestnikVerdict}
				<span class="vestnik_originality__status vestnik_precheck__verdict--{$vestnikVerdict|escape}">
					{translate key="plugins.generic.vestnikRules.precheck.verdict.`$vestnikVerdict`"}
				</span>
				{if !$vestnikReport.complete}
					<span class="vestnik_originality__meta">{translate key="plugins.generic.vestnikRules.precheck.incomplete"}
					{if $vestnikReasonKey}{translate key="plugins.generic.vestnikRules.precheck.reason.`$vestnikReasonKey`"}{/if}</span>
				{/if}
			{/if}
		</p>

		<section class="vestnik_precheck__next vestnik_precheck__next--{$vestnikNext|escape}" aria-labelledby="vestnikNextTitle">
			<h2 id="vestnikNextTitle">{translate key="plugins.generic.vestnikRules.precheck.next"}</h2>
			<p>{translate key="plugins.generic.vestnikRules.precheck.next.`$vestnikNext`" days=$vestnikDays}</p>
			<form class="vestnik_originality__form" method="post" action="{$vestnikActUrl|escape}">
				{csrf}
				<input type="hidden" name="submissionId" value="{$vestnikSubmissionId|escape}">
				<div class="vestnik_originality__buttons">
					{if $vestnikCanSend}
						<button type="submit" name="action" value="confirmReady" class="pkpButton{if $vestnikVerdict == 'ready'} pkpButton--isPrimary{/if}">{translate key="plugins.generic.vestnikRules.precheck.confirmReady"}</button>
					{/if}
					<button type="submit" name="action" value="rerun" class="pkpButton">{translate key="plugins.generic.vestnikRules.precheck.rerun"}</button>
				</div>
			</form>
		</section>

		{if $vestnikReport}
			<h2>{translate key="plugins.generic.vestnikRules.precheck.findings"}</h2>
			{if !$vestnikFindings}
				<p>{translate key="plugins.generic.vestnikRules.precheck.noFindings"}</p>
			{else}
				<table class="vestnik_originality__table">
					<thead><tr>
						<th scope="col">{translate key="plugins.generic.vestnikRules.precheck.level"}</th>
						<th scope="col">{translate key="plugins.generic.vestnikRules.precheck.finding"}</th>
						<th scope="col">{translate key="plugins.generic.vestnikRules.precheck.dismiss"}</th>
					</tr></thead>
					<tbody>
						{foreach from=$vestnikFindings item=f}
							<tr>
								<td><span class="vestnik_originality__status vestnik_precheck__level--{$f.level|escape}">{translate key="plugins.generic.vestnikRules.precheck.level.`$f.level`"}</span></td>
								<td>
									{$f.message|escape}
									{if $f.detail}<div class="vestnik_originality__meta">{$f.detail|escape}{if $f.location} · {$f.location|escape}{/if}</div>{/if}
									<div class="vestnik_originality__meta">{$f.rule_id|escape}{if $f.source} · {$f.source|escape}{/if}</div>
								</td>
								<td>
									<form class="vestnik_originality__form" method="post" action="{$vestnikActUrl|escape}">
										{csrf}
										<input type="hidden" name="submissionId" value="{$vestnikSubmissionId|escape}">
										<input type="hidden" name="key" value="{$f.key|escape}">
										<input type="text" name="reason" class="pkpFormField__input" placeholder="{translate key="plugins.generic.vestnikRules.precheck.dismissReason"}" required>
										<button type="submit" name="action" value="dismiss" class="pkpButton">{translate key="plugins.generic.vestnikRules.precheck.dismiss"}</button>
									</form>
								</td>
							</tr>
						{/foreach}
					</tbody>
				</table>
			{/if}
			{if $vestnikDismissed}
				<details>
					<summary>{translate key="plugins.generic.vestnikRules.precheck.dismissed"} ({$vestnikDismissed|@count})</summary>
					<ul>
						{foreach from=$vestnikDismissed item=f}
							<li>{$f.message|escape} - {$f.reason|escape}</li>
						{/foreach}
					</ul>
				</details>
			{/if}

			{if $vestnikRefs}
				<h2>{translate key="plugins.generic.vestnikRules.precheck.references"}</h2>
				<table class="vestnik_originality__table">
					<thead><tr>
						<th scope="col">#</th>
						<th scope="col">{translate key="plugins.generic.vestnikRules.precheck.refEntry"}</th>
						<th scope="col">{translate key="plugins.generic.vestnikRules.precheck.refStatus"}</th>
					</tr></thead>
					<tbody>
						{foreach from=$vestnikRefs item=r}
							<tr>
								<td>{$r.index|escape}</td>
								<td>{$r.raw|escape}</td>
								<td>
									<span class="vestnik_originality__status vestnik_precheck__ref--{$r.status|escape}">{translate key="plugins.generic.vestnikRules.precheck.ref.`$r.status`"}</span>
									{if $r.url}<div class="vestnik_originality__meta"><a href="{$r.url|escape}" target="_blank" rel="noopener noreferrer">{$r.url|escape}</a></div>{/if}
									{foreach from=$r.issues item=issue}<div class="vestnik_originality__meta">{$issue|escape}</div>{/foreach}
								</td>
							</tr>
						{/foreach}
					</tbody>
				</table>
			{/if}

			{if $vestnikShowDraft && ($vestnikDraft || $vestnikVerdict == 'human')}
				<h2>{translate key="plugins.generic.vestnikRules.precheck.draft"}</h2>
				<p class="vestnik_originality__meta">{translate key="plugins.generic.vestnikRules.precheck.draftHint" days=$vestnikDays}</p>
				{if $vestnikDismissed}
					<p class="vestnik_originality__meta">{translate key="plugins.generic.vestnikRules.precheck.draftDismissed"}</p>
				{/if}
				<form method="post" action="{$vestnikActUrl|escape}">
					{csrf}
					<input type="hidden" name="submissionId" value="{$vestnikSubmissionId|escape}">
					<textarea name="feedback" rows="12" class="pkpFormField__input" style="width:100%">{$vestnikDraft|escape}</textarea>
					<div class="vestnik_originality__buttons">
						<button type="submit" name="action" value="sendFeedback" class="pkpButton pkpButton--isPrimary">{translate key="plugins.generic.vestnikRules.precheck.sendFeedback"}</button>
					</div>
				</form>
			{/if}
		{/if}
	</div>
{/block}
