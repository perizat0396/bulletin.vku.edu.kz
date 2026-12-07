<?php

/**
 * @file plugins/generic/vestnikRules/ReviewerApplicationsHandler.php
 *
 * «Заявки рецензентов» в кабинете редакции (страница reviewerapplications
 * серии): ожидающие заявки - имя, учёная степень, место работы, город, почта,
 * ORCID, темы, опыт и публикации, дата - с кнопками «Одобрить» и «Отклонить»
 * (причина по желанию, уходит заявителю).
 *
 * @class ReviewerApplicationsHandler
 */

namespace APP\plugins\generic\vestnikRules;

use APP\core\Application;
use APP\facades\Repo;
use APP\handler\Handler;
use APP\template\TemplateManager;
use PKP\security\authorization\ContextAccessPolicy;
use PKP\security\Role;

class ReviewerApplicationsHandler extends Handler
{
    /** @copydoc PKPHandler::_isBackendPage */
    public $_isBackendPage = true;

    public function __construct(private VestnikRulesPlugin $plugin)
    {
        parent::__construct();
        $this->addRoleAssignment([Role::ROLE_ID_SITE_ADMIN, Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR], ['index', 'approve', 'reject']);
    }

    public function authorize($request, &$args, $roleAssignments)
    {
        $this->addPolicy(new ContextAccessPolicy($request, $roleAssignments));
        return parent::authorize($request, $args, $roleAssignments);
    }

    public function index($args, $request)
    {
        $this->setupTemplate($request);
        $context = $request->getContext();
        $rows = ReviewerApplications::table()->where('context_id', $context->getId())
            ->orderByRaw("status = 'pending' desc")->orderByDesc('application_id')->limit(100)->get();
        $pending = [];
        $decided = [];
        foreach ($rows as $row) {
            $user = Repo::user()->get((int) $row->user_id, true);
            if (!$user) {
                continue;
            }
            $degree = (string) $user->getData(ProfileFields::DEGREE);
            $item = [
                'id' => (int) $row->application_id,
                'name' => $user->getFullName(),
                'email' => $user->getEmail(),
                'affiliation' => (string) $user->getLocalizedData('affiliation'),
                'city' => (string) $user->getData(ProfileFields::CITY),
                'degree' => $degree !== '' ? __('plugins.generic.vestnikRules.profile.degree.' . $degree) : '',
                'noDegree' => in_array($degree, ReviewerApplications::DEGREES_NEED_EXPERIENCE, true),
                'orcid' => $user->hasVerifiedOrcid() ? (string) $user->getOrcid() : '',
                'topics' => (string) $row->topics,
                'experience' => (string) $row->experience,
                'created' => substr((string) $row->created_at, 0, 10),
                'status' => (string) $row->status,
                'reason' => (string) $row->reason,
                'decided' => substr((string) $row->decided_at, 0, 10),
                'decidedBy' => $row->decided_by ? (string) Repo::user()->get((int) $row->decided_by, true)?->getFullName() : '',
            ];
            if ($row->status === ReviewerApplications::PENDING) {
                $pending[] = $item;
            } elseif (count($decided) < 20) {
                $decided[] = $item;
            }
        }

        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->addStyleSheet(
            'vestnikOriginality',
            $request->getBaseUrl() . '/' . $this->plugin->getPluginPath() . '/styles/originality.css?v='
                . @filemtime($this->plugin->getPluginPath() . '/styles/originality.css'),
            ['contexts' => 'backend']
        );
        $done = (string) $request->getUserVar('done');
        $templateMgr->assign([
            'pageTitle' => __('plugins.generic.vestnikRules.reviewerApplications.title'),
            'vestnikPending' => $pending,
            'vestnikDecided' => $decided,
            'vestnikNotice' => in_array($done, ['approved', 'rejected'], true) ? __('plugins.generic.vestnikRules.reviewerApplications.' . $done) : null,
            'vestnikError' => $request->getUserVar('error') ? __('plugins.generic.vestnikRules.reviewerApplications.error') : null,
            'vestnikApproveUrl' => $request->getDispatcher()->url($request, Application::ROUTE_PAGE, null, 'reviewerapplications', 'approve'),
            'vestnikRejectUrl' => $request->getDispatcher()->url($request, Application::ROUTE_PAGE, null, 'reviewerapplications', 'reject'),
        ]);
        $templateMgr->display($this->plugin->getTemplateResource('reviewerApplications.tpl'));
    }

    public function approve($args, $request)
    {
        $application = $this->posted($request);
        $this->back($request, ReviewerApplications::approve($application, $request->getUser()) ? 'done=approved' : 'error=1');
    }

    public function reject($args, $request)
    {
        $application = $this->posted($request);
        $ok = ReviewerApplications::reject($application, (string) $request->getUserVar('reason'), $request->getUser());
        $this->back($request, $ok ? 'done=rejected' : 'error=1');
    }

    /** Заявка из формы - только ожидающая и только этой серии. */
    private function posted($request): object
    {
        if (!$request->isPost() || !$request->checkCSRF()) {
            $this->back($request, 'error=1');
        }
        $application = ReviewerApplications::get((int) $request->getUserVar('applicationId'));
        if (!$application || (int) $application->context_id !== (int) $request->getContext()->getId()
            || $application->status !== ReviewerApplications::PENDING) {
            $this->back($request, 'error=1');
        }
        return $application;
    }

    private function back($request, string $query): never
    {
        $request->redirectUrl($request->getDispatcher()->url($request, Application::ROUTE_PAGE, null, 'reviewerapplications') . '?' . $query);
        exit;
    }
}
