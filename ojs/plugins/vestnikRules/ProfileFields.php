<?php

/**
 * Additional author details in OJS registration and profile forms.
 */

namespace APP\plugins\generic\vestnikRules;

use APP\core\Application;
use APP\template\TemplateManager;
use APP\facades\Repo;
use PKP\form\Form;
use PKP\form\validation\FormValidatorCustom;
use PKP\plugins\Hook;

class ProfileFields
{
    public const CITY = 'vestnikCity';
    public const DEGREE = 'vestnikAcademicDegree';

    public const DEGREES = [
        'none', 'master', 'candidate', 'phd', 'doctor', 'doctorProfile', 'other',
    ];

    public function __construct(private VestnikRulesPlugin $plugin)
    {
    }

    public function addUserProperties(string $hookName, array $args): bool
    {
        $schema = &$args[0];
        $schema->properties->{self::CITY} = (object) [
            'type' => 'string',
            'validation' => ['nullable', 'max:120'],
        ];
        $schema->properties->{self::DEGREE} = (object) [
            'type' => 'string',
            'validation' => ['nullable', 'in:' . implode(',', self::DEGREES)],
        ];
        return Hook::CONTINUE;
    }

    public function prepareForm(string $hookName, array $args): bool
    {
        /** @var Form $form */
        $form = $args[0];
        if ($hookName === 'identityform::Constructor') {
            $form->setTemplate($this->plugin->getTemplateResource('identityForm.tpl'));
        } elseif ($hookName === 'contactform::Constructor') {
            $form->setTemplate($this->plugin->getTemplateResource('contactForm.tpl'));
        }

        if ($hookName !== 'identityform::Constructor') {
            $form->addCheck(new FormValidatorCustom(
                $form, self::CITY, 'required', 'plugins.generic.vestnikRules.profile.cityInvalid',
                fn ($value) => is_string($value) && mb_strlen(trim($value)) > 0 && mb_strlen(trim($value)) <= 120
            ));
        }
        if ($hookName !== 'contactform::Constructor') {
            $form->addCheck(new FormValidatorCustom(
                $form, self::DEGREE, 'required', 'plugins.generic.vestnikRules.profile.degreeInvalid',
                fn ($value) => is_string($value) && in_array($value, self::DEGREES, true)
            ));
        }
        return Hook::CONTINUE;
    }

    public function readFields(string $hookName, array $args): bool
    {
        $vars = &$args[1];
        if ($hookName !== 'identityform::readuservars') {
            $vars[] = self::CITY;
        }
        if ($hookName !== 'contactform::readuservars') {
            $vars[] = self::DEGREE;
        }
        return Hook::CONTINUE;
    }

    public function displayFields(string $hookName, array $args): bool
    {
        /** @var Form $form */
        $form = $args[0];
        $request = Application::get()->getRequest();
        $sessionUser = $request->getUser();
        $user = $sessionUser && $hookName !== 'registrationform::display'
            ? Repo::user()->get($sessionUser->getId())
            : null;
        if ($user && $hookName !== 'registrationform::display') {
            foreach ([self::CITY, self::DEGREE] as $field) {
                if ($form->getData($field) === null) {
                    $form->setData($field, $user->getData($field));
                }
            }
        }
        $options = [];
        foreach (self::DEGREES as $degree) {
            $options[$degree] = __('plugins.generic.vestnikRules.profile.degree.' . $degree);
        }
        TemplateManager::getManager($request)->assign('vestnikDegreeOptions', $options);
        TemplateManager::getManager($request)->assign('vestnikDegreePlaceholder', __('plugins.generic.vestnikRules.profile.degreeChoose'));
        return Hook::CONTINUE;
    }

    public function saveFields(string $hookName, array $args): bool
    {
        /** @var Form $form */
        $form = $args[0];
        $user = $hookName === 'registrationform::execute'
            ? $form->user
            : Application::get()->getRequest()->getUser();
        $storedUser = $hookName === 'registrationform::execute'
            ? null
            : Repo::user()->get($user->getId());
        if ($hookName !== 'identityform::execute') {
            $user->setData(self::CITY, trim($form->getData(self::CITY)));
        } else {
            $user->setData(self::CITY, $storedUser->getData(self::CITY));
        }
        if ($hookName !== 'contactform::execute') {
            $user->setData(self::DEGREE, $form->getData(self::DEGREE));
        } else {
            $user->setData(self::DEGREE, $storedUser->getData(self::DEGREE));
        }
        return Hook::CONTINUE;
    }
}
