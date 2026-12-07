<?php

/**
 * @file plugins/generic/vestnikRules/ValidationHandler.php
 *
 * «Не пришло письмо для подтверждения почты?» - повторная отправка ссылки
 * (адрес /{серия}/{язык}/validation, на портале /index/{язык}/validation).
 *
 * @class ValidationHandler
 */

namespace APP\plugins\generic\vestnikRules;

use APP\facades\Repo;
use APP\handler\Handler;
use APP\template\TemplateManager;
use Illuminate\Support\Facades\Cache;
use PKP\config\Config;
use PKP\facades\Locale;
use PKP\form\validation\FormValidatorAltcha;
use PKP\security\Validation;

class ValidationHandler extends Handler
{
    /** Не чаще одного письма в 10 минут для одной учётной записи. */
    public const RESEND_INTERVAL = 600;

    public function __construct(private VestnikRulesPlugin $plugin)
    {
        parent::__construct();
    }

    public function index($args, $request)
    {
        if (Validation::isLoggedIn()) {
            $request->redirect(null, 'index');
        }
        $this->show($request, ['email' => (string) $request->getUserVar('email')]);
    }

    public function send($args, $request)
    {
        if (!$request->isPost() || !$request->checkCSRF()) {
            $request->redirect(null, 'validation');
        }
        $email = trim((string) $request->getUserVar('email'));
        $error = null;
        if ($this->altchaEnabled()) {
            try {
                FormValidatorAltcha::validateResponse($request->getUserVar('altcha'), $request->getRemoteAddr());
            } catch (\Exception $exception) {
                $error = 'common.captcha.error.missing-input-response';
            }
        }
        if ($error === null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'user.profile.form.emailRequired';
        }
        if ($error !== null) {
            $this->show($request, ['email' => $email, 'error' => $error]);
            return;
        }

        $user = Repo::user()->getByEmail($email, true);
        if ($user
            && Config::getVar('email', 'require_validation')
            && $user->getDisabled()
            && !$user->getDateValidated()
            && Cache::add('vestnikValidationResend.' . $user->getId(), time(), self::RESEND_INTERVAL)
        ) {
            $context = $request->getContext();
            SendValidationEmail::dispatch((int) $user->getId(), $context ? (int) $context->getId() : 0, Locale::getLocale());
        }
        $this->show($request, ['sent' => true]);
    }

    private function altchaEnabled(): bool
    {
        return Config::getVar('captcha', 'altcha') && Config::getVar('captcha', 'altcha_on_register');
    }

    private function show($request, array $vars): void
    {
        $this->setupTemplate($request);
        $templateMgr = TemplateManager::getManager($request);
        if (empty($vars['sent']) && $this->altchaEnabled()) {
            FormValidatorAltcha::addAltchaJavascript($templateMgr);
            FormValidatorAltcha::insertFormChallenge($templateMgr);
        }
        $templateMgr->assign($vars + ['email' => '', 'error' => null, 'sent' => false]);
        $templateMgr->display($this->plugin->getTemplateResource('resendValidation.tpl'));
    }
}
