{**
 * Строка человека в составе редакции: слева имя и учёная степень, справа место
 * работы, город и страна, ORCID.
 *
 * @param $person \PKP\user\User
 * @param $verifiedOrcid bool - показывать ли ссылку ORCID (как у ядра:
 *        только подтверждённый)
 * @param $period string - сроки в роли (редакционная история), необязательно
 *}
{assign var="degree" value=$person->getData('vestnikAcademicDegree')}
{assign var="city" value=$person->getData('vestnikCity')}
{assign var="country" value=$person->getCountryLocalized()}
<li class="vestnik_people__item">
	<div class="vestnik_people__who">
		<span class="vestnik_people__name">{$person->getFullName()|escape}</span>
		{if $degree && $degree != 'none' && $degree != 'other'}
			<span class="vestnik_people__degree">{translate key="plugins.generic.vestnikRules.profile.degree.`$degree`"}</span>
		{/if}
		{if $period}
			<span class="vestnik_people__degree">{$period}</span>
		{/if}
	</div>
	<div class="vestnik_people__where">
		{if $person->getLocalizedData('affiliation')}
			<span>{$person->getLocalizedData('affiliation')|escape}</span>
		{/if}
		{if $city || $country}
			<span>{if $city}{$city|escape}{if $country}, {/if}{/if}{if $country}{$country|escape}{/if}</span>
		{/if}
		{if $verifiedOrcid && $person->getData('orcid')}
			<a href="{$person->getData('orcid')|escape}" target="_blank" rel="noopener noreferrer">ORCID</a>
		{/if}
	</div>
</li>
