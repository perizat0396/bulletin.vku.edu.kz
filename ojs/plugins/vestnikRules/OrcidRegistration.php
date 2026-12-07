<?php

/**
 * @file plugins/generic/vestnikRules/OrcidRegistration.php
 *
 * ORCID на формах входа и регистрации (обмен с orcid.org - OrcidLoginHandler).
 *
 * @class OrcidRegistration
 */

namespace APP\plugins\generic\vestnikRules;

use APP\core\Application;
use APP\template\TemplateManager;
use PKP\form\Form;
use PKP\form\validation\FormValidatorCustom;
use PKP\plugins\Hook;

class OrcidRegistration
{
    /** Сообщения после возврата с orcid.org (параметр vestnikOrcid). */
    public const LOGIN_MESSAGES = ['failed', 'denied', 'disabled', 'notValidated', 'alreadyLinked'];
    public const REGISTER_MESSAGES = ['notLinked', 'linked', 'denied', 'failed'];

    public function register(): void
    {
        Hook::add('registrationform::Constructor', $this->addCheck(...));
        Hook::add('registrationform::display', $this->display(...));
        Hook::add('registrationform::execute', $this->execute(...));
        Hook::add('TemplateManager::display', $this->loginPage(...));
    }

    public function addCheck(string $hookName, array $args): bool
    {
        /** @var Form $form */
        $form = $args[0];
        $form->addCheck(new FormValidatorCustom(
            $form,
            'vestnikOrcid',
            'required',
            'plugins.generic.vestnikRules.orcid.alreadyLinked',
            function (): bool {
                $pending = OrcidLoginHandler::pending();
                return !$pending || !OrcidLoginHandler::verifiedOwner($pending['data']['orcid']);
            }
        ));
        return Hook::CONTINUE;
    }

    public function display(string $hookName, array $args): bool
    {
        /** @var Form $form */
        $form = $args[0];
        $request = Application::get()->getRequest();
        $templateMgr = TemplateManager::getManager($request);
        $enabled = OrcidLoginHandler::enabled();
        $pending = $enabled ? OrcidLoginHandler::pending() : null;
        if ($pending && $pending['name'] !== '' && !$form->getData('givenName') && !$form->getData('familyName')) {
            $parts = preg_split('/\s+/u', trim($pending['name']));
            $family = count($parts) > 1 ? array_pop($parts) : '';
            $form->setData('givenName', implode(' ', $parts));
            $form->setData('familyName', $family);
        }
        $message = (string) $request->getUserVar('vestnikOrcid');
        $templateMgr->assign([
            // Кнопка OJS скрыта: вместо неё - своя, с проверкой через orcid.org.
            'orcidEnabled' => false,
            'vestnikOrcidEnabled' => $enabled,
            'vestnikOrcidPending' => $pending ? $pending['data']['orcid'] : null,
            'vestnikOrcidMessage' => in_array($message, self::REGISTER_MESSAGES, true) ? $message : null,
        ]);
        return Hook::CONTINUE;
    }

    public function execute(string $hookName, array $args): bool
    {
        /** @var Form $form */
        $form = $args[0];
        $user = $form->user;
        $pending = OrcidLoginHandler::enabled() ? OrcidLoginHandler::pending() : null;
        if ($pending) {
            $user->setVerifiedOrcidOAuthData($pending['data']);
            Application::get()->getRequest()->getSession()->forget(OrcidLoginHandler::SESSION_PENDING);
        } else {
            // iD из поля формы (кнопка OJS) не проверен - не сохраняем.
            $user->setOrcid(null);
        }
        return Hook::CONTINUE;
    }

    public function loginPage(string $hookName, array $args): bool
    {
        if (($args[1] ?? null) !== 'frontend/pages/userLogin.tpl') {
            return Hook::CONTINUE;
        }
        $templateMgr = $args[0];
        $message = (string) Application::get()->getRequest()->getUserVar('vestnikOrcid');
        $templateMgr->assign([
            'vestnikOrcidEnabled' => OrcidLoginHandler::enabled(),
            'vestnikOrcidMessage' => in_array($message, self::LOGIN_MESSAGES, true) ? $message : null,
        ]);
        return Hook::CONTINUE;
    }
}
