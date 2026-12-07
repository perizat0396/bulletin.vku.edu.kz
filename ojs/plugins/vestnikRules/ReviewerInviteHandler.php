<?php

/**
 * @file plugins/generic/vestnikRules/ReviewerInviteHandler.php
 *
 * Окно «Добавить рецензента»: текст приглашения на языке рецензента
 * (EmailLanguage), а не на языке интерфейса редактора.
 *
 * @class ReviewerInviteHandler
 */

namespace APP\plugins\generic\vestnikRules;

use APP\controllers\grid\users\reviewer\ReviewerGridHandler;
use APP\facades\Repo;
use Illuminate\Support\Facades\Mail;
use PKP\core\JSONMessage;
use PKP\core\PKPRequest;
use PKP\mail\Mailable;
use PKP\mail\traits\Sender;

class ReviewerInviteHandler extends ReviewerGridHandler
{
    public function fetchTemplateBody(array $args, PKPRequest $request): ?JSONMessage
    {
        $reviewerId = (int) $request->getUserVar('reviewerId');
        if (!$reviewerId) {
            return parent::fetchTemplateBody($args, $request);
        }
        $context = $request->getContext();
        $template = Repo::emailTemplate()->getByKey($context->getId(), (string) $request->getUserVar('template'));
        if (!$template) {
            return null;
        }
        $locale = EmailLanguage::forUser(Repo::user()->get($reviewerId, true), $context);
        if (!$template->getData('body', $locale)) {
            $locale = \PKP\facades\Locale::getLocale();
        }

        // Как в OJS (PKPReviewerGridHandler::fetchTemplateBody), но на языке
        // рецензента; данные рецензента и сроки OJS подставит при отправке.
        $previous = \PKP\facades\Locale::getLocale();
        \PKP\facades\Locale::setLocale($locale);
        try {
            $mailable = new class ([$context, $this->getSubmission()]) extends Mailable {
                use Sender;
            };
            $mailable->sender($request->getUser());
            $mailable->addData([
                'messageToReviewer' => __('reviewer.step1.requestBoilerplate'),
                'abstractTermIfEnabled' => ($this->getSubmission()->getCurrentPublication()->getLocalizedData('abstract', $locale) == '' ? '' : __('common.abstract')),
            ]);
            $body = Mail::compileParams((string) $template->getData('body', $locale), $mailable->getData($locale));
        } finally {
            \PKP\facades\Locale::setLocale($previous);
        }
        return new JSONMessage(true, $body, '0', ['vestnikLocale' => $locale]);
    }
}
