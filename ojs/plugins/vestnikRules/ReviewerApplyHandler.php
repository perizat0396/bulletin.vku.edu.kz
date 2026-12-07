<?php

/**
 * @file plugins/generic/vestnikRules/ReviewerApplyHandler.php
 *
 * «Заявка в рецензенты» для зарегистрированных (страница reviewerapply серии;
 * ссылка - в разделе «Как стать рецензентом» страницы «Рецензентам»).
 *
 * @class ReviewerApplyHandler
 */

namespace APP\plugins\generic\vestnikRules;

use APP\core\Application;
use APP\facades\Repo;
use APP\handler\Handler;
use APP\template\TemplateManager;
use PKP\security\Validation;

class ReviewerApplyHandler extends Handler
{
    public function __construct(private VestnikRulesPlugin $plugin)
    {
        parent::__construct();
    }

    public function index($args, $request)
    {
        $this->show($request, []);
    }

    public function send($args, $request)
    {
        if (!$request->isPost() || !$request->checkCSRF()) {
            $request->redirect(null, 'reviewerapply');
        }
        $user = $this->user($request);
        $context = $request->getContext();
        if (ReviewerApplications::blocker((int) $user->getId(), (int) $context->getId()) !== null) {
            $request->redirect(null, 'reviewerapply');
        }
        $topics = (string) $request->getUserVar('topics');
        $experience = (string) $request->getUserVar('experience');
        $error = ReviewerApplications::validationError($topics, $experience, $user->getData(ProfileFields::DEGREE));
        if ($error !== null) {
            $this->show($request, ['topics' => $topics, 'experience' => $experience, 'error' => $error]);
            return;
        }
        ReviewerApplications::create($user, $context, $topics, $experience);
        $request->redirect(null, 'reviewerapply', null, null, ['sent' => 1]);
    }

    private function user($request)
    {
        if (!Validation::isLoggedIn()) {
            $source = $request->getRequestPath();
            $request->redirect(null, 'login', null, null, ['source' => $source]);
        }
        return Repo::user()->get((int) $request->getUser()->getId());
    }

    private function show($request, array $vars): void
    {
        $context = $request->getContext();
        if (!$context) {
            $request->redirect(null, 'index');
        }
        $user = $this->user($request);
        $this->setupTemplate($request);
        $degree = (string) $user->getData(ProfileFields::DEGREE);
        $interests = Repo::userInterest()->getInterestsForUser($user);
        TemplateManager::getManager($request)->assign($vars + [
            'pageTitle' => 'plugins.generic.vestnikRules.reviewerApply.title',
            'vestnikBlocker' => ReviewerApplications::blocker((int) $user->getId(), (int) $context->getId()),
            'vestnikSent' => (bool) $request->getUserVar('sent'),
            'vestnikProfile' => [
                'degree' => $degree !== '' ? __('plugins.generic.vestnikRules.profile.degree.' . $degree) : '',
                'affiliation' => (string) $user->getLocalizedData('affiliation'),
                'city' => (string) $user->getData(ProfileFields::CITY),
                'orcid' => $user->hasVerifiedOrcid() ? (string) $user->getOrcid() : '',
            ],
            'vestnikNeedExperience' => in_array($degree, ReviewerApplications::DEGREES_NEED_EXPERIENCE, true),
            'topics' => implode(', ', array_map('strval', is_array($interests) ? $interests : [])),
            'experience' => '',
            'error' => null,
            'vestnikRetryDays' => ReviewerApplications::RETRY_DAYS,
        ]);
        TemplateManager::getManager($request)->display($this->plugin->getTemplateResource('reviewerApply.tpl'));
    }
}
