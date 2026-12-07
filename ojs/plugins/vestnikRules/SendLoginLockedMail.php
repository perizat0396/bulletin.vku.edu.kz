<?php

/**
 * @file plugins/generic/vestnikRules/SendLoginLockedMail.php
 *
 * Письмо владельцу учётной записи: подряд несколько неудачных попыток входа,
 * вход временно закрыт (LoginThrottle).
 *
 * @class SendLoginLockedMail
 */

namespace APP\plugins\generic\vestnikRules;

use APP\core\Application;
use APP\facades\Repo;
use Illuminate\Support\Facades\Mail;
use PKP\facades\Locale;
use PKP\jobs\BaseJob;
use PKP\mail\Mailable;

class SendLoginLockedMail extends BaseJob
{
    public $tries = 5;

    public int $backoff = 60;

    public function __construct(public int $userId, public int $contextId, public string $locale)
    {
        parent::__construct();
    }

    public function handle(): void
    {
        $user = Repo::user()->get($this->userId, true);
        if (!$user || !$user->getEmail()) {
            return;
        }
        $context = $this->contextId ? app()->get('context')->get($this->contextId) : null;
        $site = Application::get()->getRequest()->getSite();
        // На языке писем владельца (EmailLanguage), а не на том, на котором
        // пытались войти.
        Locale::setLocale(EmailLanguage::forUser($user, $context));

        [$fromEmail, $fromName] = $context
            ? [$context->getData('supportEmail'), $context->getData('supportName')]
            : [$site->getLocalizedData('contactEmail'), $site->getLocalizedData('contactName')];
        if (!$fromEmail) {
            return;
        }

        $request = Application::get()->getRequest();
        $params = [
            'name' => htmlspecialchars($user->getFullName()),
            'site' => htmlspecialchars($context ? $context->getLocalizedName() : (string) $site->getLocalizedTitle()),
            'attempts' => LoginThrottle::ACCOUNT_LIMIT,
            'minutes' => (int) (LoginThrottle::WINDOW / 60),
            'url' => $request->getDispatcher()->url(
                $request,
                Application::ROUTE_PAGE,
                $context ? $context->getPath() : Application::SITE_CONTEXT_PATH,
                'login',
                'lostPassword'
            ),
        ];

        $mail = new Mailable();
        $mail->from($fromEmail, (string) $fromName)
            ->to($user->getEmail(), $user->getFullName())
            ->subject(__('plugins.generic.vestnikRules.login.lockedMail.subject', $params))
            ->body(__('plugins.generic.vestnikRules.login.lockedMail.body', $params));
        Mail::send($mail);
    }
}
