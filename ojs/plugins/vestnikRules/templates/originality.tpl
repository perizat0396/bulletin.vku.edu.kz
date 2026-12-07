{**
 * plugins/generic/vestnikRules/templates/originality.tpl
 *
 * Страница «Антиплагиат»: материалы на этапе подачи и статус их проверки.
 *}
{extends file="layouts/backend.tpl"}

{block name="page"}
	<h1 class="app__pageHeading">
		{translate key="plugins.generic.vestnikRules.originality.title"}
	</h1>
	<p class="app__pageDescription">
		{translate key="plugins.generic.vestnikRules.originality.description" threshold=$vestnikThreshold}
	</p>

	{if $vestnikSaved}
		<notification type="success" role="status">{translate key="plugins.generic.vestnikRules.originality.saved" id=$vestnikSaved}</notification>
	{/if}
	{if $vestnikError}
		<notification type="warning" role="alert">{translate key=$vestnikError}</notification>
	{/if}

	<div class="vestnik_originality">
		{if !$vestnikRows}
			<p>{translate key="plugins.generic.vestnikRules.originality.empty"}</p>
		{else}
			<table class="vestnik_originality__table">
				<caption class="-screenReader">{translate key="plugins.generic.vestnikRules.originality.title"}</caption>
				<thead>
					<tr>
						<th scope="col">ID</th>
						<th scope="col">{translate key="plugins.generic.vestnikRules.originality.submission"}</th>
						<th scope="col">{translate key="plugins.generic.vestnikRules.originality.status"}</th>
						<th scope="col">{translate key="plugins.generic.vestnikRules.precheck.column"}</th>
						<th scope="col">{translate key="plugins.generic.vestnikRules.originality.action"}</th>
					</tr>
				</thead>
				<tbody>
					{foreach from=$vestnikRows item=row}
						<tr id="vestnik-originality-{$row.id|escape}">
							<td>{$row.id|escape}</td>
							<td>
								<a href="{$row.url|escape}">{$row.title|escape}</a>
								<div class="vestnik_originality__meta">
									{$row.authors|escape}{if $row.section} · {$row.section|escape}{/if}
									{if $row.dateSubmitted} · {$row.dateSubmitted|date_format:"d.m.Y"}{/if}
								</div>
							</td>
							<td>
								{assign var=statusKey value=$row.status|default:"none"}
								<span class="vestnik_originality__status vestnik_originality__status--{$statusKey|escape}">
									{translate key="plugins.generic.vestnikRules.originality.status.`$statusKey`"}{if $row.percent !== null && $row.percent !== ''}: {$row.percent|escape}%{/if}
								</span>
								{if $row.date}
									<div class="vestnik_originality__meta">{$row.date|date_format:"d.m.Y H:i"}</div>
								{/if}
								{if $row.deadline}
									<div class="vestnik_originality__meta">{translate key="plugins.generic.vestnikRules.originality.deadline" deadline=$row.deadline}</div>
								{/if}
							</td>
							<td>
								<span class="vestnik_originality__status vestnik_precheck__state--{$row.precheckState|escape}">
									{if $row.precheckState == 'done' && $row.precheckVerdict}{translate key="plugins.generic.vestnikRules.precheck.verdict.`$row.precheckVerdict`"}{else}{translate key="plugins.generic.vestnikRules.precheck.state.`$row.precheckState`"}{/if}
								</span>
								{if $row.precheckState != 'none'}
									<div class="vestnik_originality__meta"><a href="{$row.precheckUrl|escape}">{translate key="plugins.generic.vestnikRules.precheck.open"}</a></div>
								{/if}
							</td>
							<td>
								<form class="vestnik_originality__form" method="post" action="{$vestnikSaveUrl|escape}">
									{csrf}
									<input type="hidden" name="submissionId" value="{$row.id|escape}">
									<label class="vestnik_originality__field">
										<span>{translate key="plugins.generic.vestnikRules.originality.percent"}</span>
										<input type="number" name="percent" min="0" max="100" step="0.1" inputmode="decimal" class="pkpFormField__input">
									</label>
									<label class="vestnik_originality__field vestnik_originality__field--wide">
										<span>{translate key="plugins.generic.vestnikRules.originality.comment"}</span>
										<textarea name="comment" rows="2" class="pkpFormField__input"></textarea>
									</label>
									<div class="vestnik_originality__buttons">
										<button type="submit" name="action" value="record" class="pkpButton pkpButton--isPrimary">{translate key="plugins.generic.vestnikRules.originality.record"}</button>
										{if $row.status != 'checking'}
											<button type="submit" name="action" value="start" class="pkpButton">{translate key="plugins.generic.vestnikRules.originality.start"}</button>
										{/if}
									</div>
								</form>
							</td>
						</tr>
					{/foreach}
				</tbody>
			</table>
		{/if}
	</div>

{/block}
