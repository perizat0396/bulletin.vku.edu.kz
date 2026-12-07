<?php

/**
 * @file plugins/generic/vestnikRules/SendValidationEmail.php
 *
 * Письмо со ссылкой подтверждения почты после регистрации - фоновым заданием.
 */

namespace APP\plugins\generic\vestnikRules;

use APP\core\Application;
use APP\facades\Repo;
use Illuminate\Support\Facades\Mail;
use PKP\config\Config;
use PKP\db\DAORegistry;
use PKP\facades\Locale;
use PKP\invitation\invitations\registrationAccess\RegistrationAccessInvite;
use PKP\jobs\BaseJob;
use PKP\mail\mailables\ValidateEmailContext;
use PKP\mail\mailables\ValidateEmailSite;

class SendValidationEmail extends BaseJob
{
    /** Попыток при сбое почтового сервера (каждая - через минуту). */
    public $tries = 5;

    public int $backoff = 60;

    /**
     * $locale - язык страницы регистрации; письмо уходит на языке писем,
     * выбранном человеком (EmailLanguage), он по умолчанию такой же.
     */
    public function __construct(public int $userId, public int $contextId, public string $locale)
    {
        parent::__construct();
    }

    public function handle(): void
    {
        if (!Config::getVar('email', 'require_validation')) {
            return;
        }
        $user = Repo::user()->get($this->userId, true);
        if (!$user || !$user->getDisabled() || $user->getDateValidated()) {
            return;
        }
        $context = $this->contextId ? app()->get('context')->get($this->contextId) : null;
        if ($this->contextId && !$context) {
            return;
        }
        Locale::setLocale(EmailLanguage::forUser($user, $context));

        if ($context) {
            $mailable = new ValidateEmailContext($context);
            $mailable->from($context->getData('supportEmail'), $context->getData('supportName'));
        } else {
            $site = DAORegistry::getDAO('SiteDAO')->getSite();
            $mailable = new ValidateEmailSite($site);
            $mailable->from($site->getLocalizedContactEmail(), $site->getLocalizedContactName());
        }

        $invite = new RegistrationAccessInvite();
        // Портал - контекст сайта (в OJS 3.5 это null, а не 0).
        $contextId = $this->contextId ?: Application::SITE_CONTEXT_ID;
        $invite->initialize($user->getId(), $contextId, null);
        $invite->invite();
        $invite->updateMailableWithUrl($mailable);

        $template = Repo::emailTemplate()->getByKey($contextId, $mailable::getEmailTemplateKey());
        $mailable
            ->body($template->getLocalizedData('body'))
            ->subject($template->getLocalizedData('subject'))
            ->recipients([$user]);

        Mail::send($mailable);
    }
}
