{**
 * «Заявки рецензентов» в кабинете редакции (ReviewerApplicationsHandler).
 *}
{extends file="layouts/backend.tpl"}

{block name="page"}
	<h1 class="app__pageHeading">{translate key="plugins.generic.vestnikRules.reviewerApplications.title"}</h1>
	<p class="app__pageDescription">{translate key="plugins.generic.vestnikRules.reviewerApplications.description"}</p>

	{if $vestnikNotice}
		<notification type="success" role="status">{$vestnikNotice|escape}</notification>
	{/if}
	{if $vestnikError}
		<notification type="warning" role="alert">{$vestnikError|escape}</notification>
	{/if}

	<div class="vestnik_specialist" v-pre>
		<section class="vestnik_specialist__series">
			<h2>{translate key="plugins.generic.vestnikRules.reviewerApplications.pending"} <span class="vestnik_specialist__count">({$vestnikPending|@count})</span></h2>
			{if !$vestnikPending}
				<p class="vestnik_originality__meta">{translate key="plugins.generic.vestnikRules.reviewerApplications.empty"}</p>
			{/if}
			<ul class="vestnik_specialist__list">
				{foreach from=$vestnikPending item=row}
					<li class="vestnik_specialist__item" id="vestnik-application-{$row.id|escape}">
						<div class="vestnik_specialist__head">
							<strong class="vestnik_specialist__title">{$row.name|escape}</strong>
							{if $row.noDegree}
								<span class="vestnik_originality__status vestnik_originality__status--failed">{translate key="plugins.generic.vestnikRules.reviewerApplications.noDegree"}</span>
							{/if}
						</div>
						<dl class="vestnik_applications__facts">
							<dt>{translate key="plugins.generic.vestnikRules.profile.degree"}</dt><dd>{$row.degree|escape|default:"-"}</dd>
							<dt>{translate key="user.affiliation"}</dt><dd>{$row.affiliation|escape|default:"-"}</dd>
							<dt>{translate key="plugins.generic.vestnikRules.profile.city"}</dt><dd>{$row.city|escape|default:"-"}</dd>
							<dt>{translate key="user.email"}</dt><dd><a href="mailto:{$row.email|escape}">{$row.email|escape}</a></dd>
							<dt>ORCID</dt><dd>{if $row.orcid}<a href="{$row.orcid|escape}" target="_blank" rel="noopener">{$row.orcid|escape}</a>{else}{translate key="plugins.generic.vestnikRules.reviewerApplications.noOrcid"}{/if}</dd>
							<dt>{translate key="plugins.generic.vestnikRules.reviewerApply.topics"}</dt><dd>{$row.topics|escape}</dd>
							<dt>{translate key="plugins.generic.vestnikRules.reviewerApply.experience"}</dt><dd>{if $row.experience}{$row.experience|escape|nl2br}{else}-{/if}</dd>
							<dt>{translate key="plugins.generic.vestnikRules.reviewerApplications.date"}</dt><dd>{$row.created|escape}</dd>
						</dl>
						<div class="vestnik_specialist__actions">
							<form method="post" action="{$vestnikApproveUrl|escape}">
								{csrf}
								<input type="hidden" name="applicationId" value="{$row.id|escape}">
								<button type="submit" class="vestnik_specialist__button vestnik_specialist__button--primary">{translate key="plugins.generic.vestnikRules.reviewerApplications.approve"}</button>
							</form>
							<details class="vestnik_specialist__panel">
								<summary class="vestnik_specialist__button">{translate key="plugins.generic.vestnikRules.reviewerApplications.reject"}</summary>
								<form class="vestnik_originality__form" method="post" action="{$vestnikRejectUrl|escape}">
									{csrf}
									<input type="hidden" name="applicationId" value="{$row.id|escape}">
									<label class="vestnik_originality__field vestnik_originality__field--wide">
										<span>{translate key="plugins.generic.vestnikRules.reviewerApplications.reason"}</span>
										<textarea name="reason" rows="3"></textarea>
									</label>
									<button type="submit">{translate key="plugins.generic.vestnikRules.reviewerApplications.rejectSubmit"}</button>
								</form>
							</details>
						</div>
					</li>
				{/foreach}
			</ul>
		</section>

		{if $vestnikDecided}
			<section class="vestnik_specialist__series">
				<h2>{translate key="plugins.generic.vestnikRules.reviewerApplications.decided"}</h2>
				<ul class="vestnik_specialist__list">
					{foreach from=$vestnikDecided item=row}
						<li class="vestnik_specialist__item">
							<div class="vestnik_specialist__head">
								<strong class="vestnik_specialist__title">{$row.name|escape}</strong>
								<span class="vestnik_originality__status vestnik_originality__status--{if $row.status == 'approved'}passed{else}failed{/if}">{translate key="plugins.generic.vestnikRules.reviewerApplications.status.`$row.status`"}</span>
							</div>
							<div class="vestnik_originality__meta">{$row.decided|escape}{if $row.decidedBy}, {$row.decidedBy|escape}{/if}{if $row.reason} - {$row.reason|escape}{/if}</div>
						</li>
					{/foreach}
				</ul>
			</section>
		{/if}
	</div>
{/block}
