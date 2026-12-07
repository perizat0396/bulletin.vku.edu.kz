<?php

/**
 * @file plugins/generic/vestnikRules/OriginalityHandler.php
 *
 * Страница «Антиплагиат» в кабинете редакции: материалы на этапе подачи, их
 * статус проверки и процент оригинальности.
 *
 * @class OriginalityHandler
 */

namespace APP\plugins\generic\vestnikRules;

use APP\core\Application;
use APP\facades\Repo;
use APP\handler\Handler;
use APP\submission\Submission;
use APP\template\TemplateManager;
use PKP\security\authorization\ContextAccessPolicy;
use PKP\security\Role;
use PKP\stageAssignment\StageAssignment;

class OriginalityHandler extends Handler
{
    /** @copydoc PKPHandler::_isBackendPage */
    public $_isBackendPage = true;

    public function __construct(private VestnikRulesPlugin $plugin)
    {
        parent::__construct();
        $this->addRoleAssignment(
            [Role::ROLE_ID_SITE_ADMIN, Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR],
            ['index', 'save']
        );
    }

    public function authorize($request, &$args, $roleAssignments)
    {
        $this->addPolicy(new ContextAccessPolicy($request, $roleAssignments));
        return parent::authorize($request, $args, $roleAssignments);
    }

    /**
     * Список материалов на этапе подачи.
     */
    public function index($args, $request)
    {
        $this->setupTemplate($request);
        $context = $request->getContext();
        $user = $request->getUser();

        $collector = Repo::submission()->getCollector()
            ->filterByContextIds([$context->getId()])
            ->filterByStageIds([WORKFLOW_STAGE_ID_SUBMISSION])
            ->filterByStatus([Submission::STATUS_QUEUED])
            ->orderBy('dateSubmitted', 'DESC');
        if (!$this->seesAll()) {
            $collector->assignedTo([(int) $user->getId()]);
        }

        $rows = [];
        foreach ($collector->getMany() as $submission) {
            // Незавершённые подачи (автор ещё в мастере) редакции не видны.
            if ($submission->getData('submissionProgress')) {
                continue;
            }
            $publication = $submission->getCurrentPublication();
            $rows[] = [
                'id' => $submission->getId(),
                'title' => $publication?->getLocalizedFullTitle() ?? '',
                'authors' => $publication?->getShortAuthorString() ?? '',
                'section' => Repo::section()->get((int) $publication?->getData('sectionId'))?->getLocalizedTitle() ?? '',
                'dateSubmitted' => $submission->getData('dateSubmitted'),
                'status' => $submission->getData(VestnikRulesPlugin::ORIGINALITY_STATUS),
                'percent' => $submission->getData(VestnikRulesPlugin::ORIGINALITY_PERCENT),
                'date' => $submission->getData(VestnikRulesPlugin::ORIGINALITY_DATE),
                'precheckState' => (string) ($submission->getData(VestnikRulesPlugin::PRECHECK_STATE) ?: 'none'),
                'precheckVerdict' => Precheck::report($submission)['verdict'] ?? '',
                'precheckUrl' => $request->getDispatcher()->url($request, Application::ROUTE_PAGE, null, 'precheck', 'index', [$submission->getId()]),
                'deadline' => $submission->getData(VestnikRulesPlugin::ORIGINALITY_STATUS) === VestnikRulesPlugin::STATUS_FAILED
                    && $submission->getData(VestnikRulesPlugin::ORIGINALITY_DATE)
                    ? RevisionDeadlines::deadline(new \DateTimeImmutable($submission->getData(VestnikRulesPlugin::ORIGINALITY_DATE)))->format('d.m.Y')
                    : null,
                'url' => $request->getDispatcher()->url($request, Application::ROUTE_PAGE, null, 'workflow', 'index', [$submission->getId(), WORKFLOW_STAGE_ID_SUBMISSION]),
            ];
        }

        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->addStyleSheet(
            'vestnikOriginality',
            // Метка времени файла: стили кэшируются браузером на неделю.
            $request->getBaseUrl() . '/' . $this->plugin->getPluginPath() . '/styles/originality.css?v='
                . @filemtime($this->plugin->getPluginPath() . '/styles/originality.css'),
            ['contexts' => 'backend']
        );
        $templateMgr->assign([
            'pageComponent' => 'Page',
            'pageTitle' => __('plugins.generic.vestnikRules.originality.title'),
            'pageWidth' => TemplateManager::PAGE_WIDTH_FULL,
            'vestnikRows' => $rows,
            'vestnikThreshold' => VestnikRulesPlugin::ORIGINALITY_THRESHOLD,
            'vestnikSaved' => (int) $request->getUserVar('saved'),
            'vestnikError' => in_array($request->getUserVar('error'), ['submission', 'percent'], true)
                ? 'plugins.generic.vestnikRules.originality.error.' . $request->getUserVar('error')
                : '',
            'vestnikSaveUrl' => $request->getDispatcher()->url($request, Application::ROUTE_PAGE, null, 'originality', 'save'),
        ]);
        $templateMgr->display($this->plugin->getTemplateResource('originality.tpl'));
    }

    /**
     * Начать проверку или записать результат.
     */
    public function save($args, $request)
    {
        $listUrl = $request->getDispatcher()->url($request, Application::ROUTE_PAGE, null, 'originality');
        if (!$request->isPost() || !$request->checkCSRF()) {
            $request->redirectUrl($listUrl);
        }

        $context = $request->getContext();
        $user = $request->getUser();
        $submission = Repo::submission()->get((int) $request->getUserVar('submissionId'));
        if (!$submission
            || (int) $submission->getData('contextId') !== (int) $context->getId()
            || (int) $submission->getData('stageId') !== WORKFLOW_STAGE_ID_SUBMISSION
            || (!$this->seesAll() && !$this->isAssigned($submission, (int) $user->getId()))) {
            $request->redirectUrl($listUrl . '?error=submission');
        }

        $action = (string) $request->getUserVar('action');
        $comment = trim((string) $request->getUserVar('comment'));
        if ($action === 'start') {
            $status = VestnikRulesPlugin::STATUS_CHECKING;
            $percent = null;
        } elseif ($action === 'record') {
            $raw = str_replace(',', '.', trim((string) $request->getUserVar('percent')));
            if ($raw === '' || !is_numeric($raw) || (float) $raw < 0 || (float) $raw > 100) {
                $request->redirectUrl($listUrl . '?error=percent');
            }
            $percent = (int) round((float) $raw);
            $status = $percent >= VestnikRulesPlugin::ORIGINALITY_THRESHOLD
                ? VestnikRulesPlugin::STATUS_PASSED
                : VestnikRulesPlugin::STATUS_FAILED;
        } else {
            $request->redirectUrl($listUrl);
        }

        $this->plugin->recordOriginality($submission, $status, $percent, $comment, $user);
        $request->redirectUrl($listUrl . '?saved=' . $submission->getId());
    }

    /** Главный редактор и администратор видят все материалы журнала. */
    private function seesAll(): bool
    {
        $roles = (array) $this->getAuthorizedContextObject(Application::ASSOC_TYPE_USER_ROLES);
        return (bool) array_intersect([Role::ROLE_ID_SITE_ADMIN, Role::ROLE_ID_MANAGER], $roles);
    }

    private function isAssigned(Submission $submission, int $userId): bool
    {
        return StageAssignment::withSubmissionIds([$submission->getId()])
            ->withUserId($userId)
            ->withRoleIds([Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR])
            ->exists();
    }
}
