{**
 * plugins/generic/vestnikRules/templates/specialist.tpl
 *
 * Рабочее окно специалиста: статьи по сериям и разделам.
 *}
{extends file="layouts/backend.tpl"}

{block name="page"}
	<h1 class="app__pageHeading">
		{translate key="plugins.generic.vestnikRules.specialist.title"}
	</h1>
	<p class="app__pageDescription">
		{translate key="plugins.generic.vestnikRules.specialist.description"}
	</p>

	{if $vestnikNotice}
		<notification type="success" role="status">{$vestnikNotice|escape}</notification>
	{/if}
	{if $vestnikError}
		<notification type="warning" role="alert">{$vestnikError|escape}</notification>
	{/if}

	<div class="vestnik_specialist" v-pre>
		{foreach from=$vestnikGroups item=group}
			<section class="vestnik_specialist__series">
				<h2>{translate key="plugins.generic.vestnikRules.specialist.series"}: {$group.name|escape} <span class="vestnik_specialist__count">({$group.count})</span></h2>
				{if !$group.count}
					<p class="vestnik_originality__meta">{translate key="plugins.generic.vestnikRules.specialist.empty"}</p>
				{/if}
				{foreach from=$group.sections key=sectionTitle item=rows}
					<h3>{translate key="plugins.generic.vestnikRules.specialist.section"}: {$sectionTitle|escape}</h3>
					<ul class="vestnik_specialist__list">
						{foreach from=$rows item=row}
							<li class="vestnik_specialist__item" id="vestnik-specialist-{$row.id|escape}">
								<div class="vestnik_specialist__head">
									<a class="vestnik_specialist__title" href="{$row.workflowUrl|escape}">{$row.title|escape}</a>
									{if $row.accepted}
										<span class="vestnik_originality__status vestnik_originality__status--passed">{translate key="plugins.generic.vestnikRules.specialist.acceptedIn" issue=$row.issueLabel|default:"-"}</span>
									{/if}
								</div>
								<div class="vestnik_originality__meta">№{$row.id|escape} · {$row.authors|escape}</div>
								{if $row.abstract}
									<details class="vestnik_specialist__abstract">
										<summary>{translate key="plugins.generic.vestnikRules.specialist.abstract"}</summary>
										<p>{$row.abstract|escape}</p>
									</details>
								{/if}

								<div class="vestnik_specialist__actions">
									{if $row.fileUrl}
										<a class="vestnik_specialist__button" href="{$row.fileUrl|escape}">{translate key="plugins.generic.vestnikRules.specialist.download"}</a>
									{/if}
								{if !$row.accepted}
									<details class="vestnik_specialist__panel">
										<summary class="vestnik_specialist__button vestnik_specialist__button--primary">{translate key="plugins.generic.vestnikRules.specialist.accept"}</summary>
										<form class="vestnik_originality__form" method="post" action="{$vestnikAcceptUrl|escape}">
											{csrf}
											<input type="hidden" name="submissionId" value="{$row.id|escape}">
											<label class="vestnik_originality__field vestnik_originality__field--wide">
												<span>{translate key="plugins.generic.vestnikRules.specialist.issue"}</span>
												<select name="issueId" class="pkpFormField__input">
													<option value="0">{translate key="plugins.generic.vestnikRules.specialist.newIssue"}</option>
													{foreach from=$group.issues key=issueId item=issueLabel}
														<option value="{$issueId|escape}"{if $issueId == $row.issueId} selected{/if}>{$issueLabel|escape}</option>
													{/foreach}
												</select>
											</label>
											<label class="vestnik_originality__field">
												<span>{translate key="plugins.generic.vestnikRules.specialist.volume"}</span>
												<input type="number" name="volume" min="1" step="1">
											</label>
											<label class="vestnik_originality__field">
												<span>{translate key="plugins.generic.vestnikRules.specialist.number"}</span>
												<input type="text" name="number" maxlength="40">
											</label>
											<label class="vestnik_originality__field">
												<span>{translate key="plugins.generic.vestnikRules.specialist.year"}</span>
												<input type="number" name="year" min="1990" max="2100" value="{$vestnikYear|escape}">
											</label>
											<p class="vestnik_originality__meta vestnik_originality__field--wide">{translate key="plugins.generic.vestnikRules.specialist.issueHint"}</p>
											<div class="vestnik_originality__buttons">
												<button type="submit" class="pkpButton--isPrimary">{translate key="plugins.generic.vestnikRules.specialist.acceptSubmit"}</button>
											</div>
										</form>
									</details>
									<details class="vestnik_specialist__panel">
										<summary class="vestnik_specialist__button">{translate key="plugins.generic.vestnikRules.specialist.reject"}</summary>
										<form class="vestnik_originality__form" method="post" action="{$vestnikRejectUrl|escape}">
											{csrf}
											<input type="hidden" name="submissionId" value="{$row.id|escape}">
											<label class="vestnik_originality__field vestnik_originality__field--wide">
												<span>{translate key="plugins.generic.vestnikRules.specialist.reason"}</span>
												<textarea name="reason" rows="3" required></textarea>
											</label>
											<div class="vestnik_originality__buttons">
												<button type="submit">{translate key="plugins.generic.vestnikRules.specialist.rejectSubmit"}</button>
											</div>
										</form>
									</details>
								{/if}
								</div>
							</li>
						{/foreach}
					</ul>
				{/foreach}
			</section>
		{/foreach}
	</div>
{/block}
