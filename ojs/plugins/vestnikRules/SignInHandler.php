<?php

/**
 * @file plugins/generic/vestnikRules/SignInHandler.php
 *
 * Вход по паролю с ограничением неудачных попыток (LoginThrottle): тот же
 * обработчик страницы login ядра, только signIn обёрнут.
 *
 * @class SignInHandler
 */

namespace APP\plugins\generic\vestnikRules;

use APP\template\TemplateManager;
use PKP\config\Config;
use PKP\core\PKPRequest;
use PKP\facades\Locale;
use PKP\form\validation\FormValidatorAltcha;
use PKP\pages\login\LoginHandler;
use PKP\security\Validation;

class SignInHandler extends LoginHandler
{
    public function signIn(array $args, PKPRequest $request): void
    {
        $login = trim((string) $request->getUserVar('username'));
        if (!$request->isPost() || $login === '' || Validation::isLoggedIn()) {
            parent::signIn($args, $request);
            return;
        }
        $ip = (string) $request->getRemoteAddr();

        $wait = LoginThrottle::lockedFor($login, $ip);
        if ($wait > 0) {
            $this->showLocked($request, $login, $wait);
            return;
        }

        // Успешный вход ядро завершает перенаправлением (exit), поэтому
        // обнуляем счётчик при завершении запроса.
        register_shutdown_function(function () use ($login): void {
            if (Validation::isLoggedIn()) {
                LoginThrottle::succeeded($login);
            }
        });

        parent::signIn($args, $request);

        $templateMgr = TemplateManager::getManager($request);
        if ($templateMgr->getTemplateVars('error') === 'user.login.loginError') {
            $context = $request->getContext();
            LoginThrottle::failed($login, $ip, $context ? (int) $context->getId() : null, Locale::getLocale());
        }
    }

    /** Форма входа с сообщением о блокировке: как ответ ядра на ошибку. */
    private function showLocked(PKPRequest $request, string $login, int $wait): void
    {
        $this->setupTemplate($request);
        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign([
            'username' => $login,
            'remember' => $request->getUserVar('remember'),
            'source' => $request->getUserVar('source'),
            'error' => 'plugins.generic.vestnikRules.login.locked',
            // Шаблон входа передаёт в перевод ошибки параметр reason.
            'reason' => (string) max(1, (int) ceil($wait / 60)),
        ]);
        if (Config::getVar('captcha', 'altcha') && Config::getVar('captcha', 'altcha_on_login')) {
            FormValidatorAltcha::addAltchaJavascript($templateMgr);
            FormValidatorAltcha::insertFormChallenge($templateMgr);
        }
        $templateMgr->display('frontend/pages/userLogin.tpl');
    }
}
