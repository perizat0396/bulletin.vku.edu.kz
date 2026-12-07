<?php

/**
 * @file plugins/generic/vestnikRules/PrecheckHandler.php
 *
 * Страница отчёта автопроверки /precheck/{id}: вывод, замечания, источники,
 * черновик письма автору и действия секретаря. Автору ничего не уходит без
 * действия секретаря.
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

class PrecheckHandler extends Handler
{
    /** @copydoc PKPHandler::_isBackendPage */
    public $_isBackendPage = true;

    private const ACTIONS = ['rerun', 'dismiss', 'sendFeedback', 'confirmReady'];

    public function __construct(private VestnikRulesPlugin $plugin)
    {
        parent::__construct();
        $this->addRoleAssignment(
            [Role::ROLE_ID_SITE_ADMIN, Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR],
            ['index', 'act']
        );
    }

    public function authorize($request, &$args, $roleAssignments)
    {
        $this->addPolicy(new ContextAccessPolicy($request, $roleAssignments));
        return parent::authorize($request, $args, $roleAssignments);
    }

    public function index($args, $request)
    {
        $this->setupTemplate($request);
        $listUrl = $request->getDispatcher()->url($request, Application::ROUTE_PAGE, null, 'originality');
        $submission = $this->loadSubmission($request, (int) ($args[0] ?? 0));
        if (!$submission) {
            $request->redirectUrl($listUrl . '?error=submission');
        }

        $report = Precheck::report($submission);
        $dismissed = json_decode((string) $submission->getData(VestnikRulesPlugin::PRECHECK_DISMISSED), true) ?: [];
        $open = [];
        $hidden = [];
        foreach ($report['findings'] ?? [] as $finding) {
            $key = self::findingKey($finding);
            $finding['key'] = $key;
            if (isset($dismissed[$key])) {
                $finding['reason'] = $dismissed[$key];
                $hidden[] = $finding;
            } else {
                $open[] = $finding;
            }
        }

        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->addStyleSheet(
            'vestnikOriginality',
            $request->getBaseUrl() . '/' . $this->plugin->getPluginPath() . '/styles/originality.css?v='
                . @filemtime($this->plugin->getPluginPath() . '/styles/originality.css'),
            ['contexts' => 'backend']
        );
        $templateMgr->assign([
            'pageComponent' => 'Page',
            'pageTitle' => __('plugins.generic.vestnikRules.precheck.title'),
            'pageWidth' => TemplateManager::PAGE_WIDTH_FULL,
            'vestnikSubmissionId' => $submission->getId(),
            'vestnikTitle' => (string) $submission->getCurrentPublication()?->getLocalizedFullTitle(),
            'vestnikState' => (string) ($submission->getData(VestnikRulesPlugin::PRECHECK_STATE) ?: 'none'),
            'vestnikReport' => $report,
            'vestnikFindings' => $open,
            'vestnikDismissed' => $hidden,
            'vestnikRefs' => $report['references'] ?? [],
            'vestnikDraft' => (string) ($report['feedback_draft'] ?? ''),
            'vestnikActUrl' => $request->getDispatcher()->url($request, Application::ROUTE_PAGE, null, 'precheck', 'act'),
            'vestnikBackUrl' => $listUrl,
            'vestnikSaved' => in_array($request->getUserVar('saved'), self::ACTIONS, true) ? (string) $request->getUserVar('saved') : '',
            'vestnikError' => $request->getUserVar('error') === 'empty' ? 'plugins.generic.vestnikRules.precheck.error.empty' : '',
        ]);
        $templateMgr->display($this->plugin->getTemplateResource('precheck.tpl'));
    }

    public function act($args, $request)
    {
        $listUrl = $request->getDispatcher()->url($request, Application::ROUTE_PAGE, null, 'originality');
        if (!$request->isPost() || !$request->checkCSRF()) {
            $request->redirectUrl($listUrl);
        }
        $submission = $this->loadSubmission($request, (int) $request->getUserVar('submissionId'));
        if (!$submission) {
            $request->redirectUrl($listUrl . '?error=submission');
        }
        $user = $request->getUser();
        $action = (string) $request->getUserVar('action');
        $back = $request->getDispatcher()->url($request, Application::ROUTE_PAGE, null, 'precheck', 'index', [$submission->getId()]);
        if (!in_array($action, self::ACTIONS, true)) {
            $request->redirectUrl($back);
        }

        switch ($action) {
            case 'rerun':
                (new Precheck($this->plugin))->enqueue($submission);
                break;
            case 'dismiss':
                $key = (string) $request->getUserVar('key');
                $reason = trim((string) $request->getUserVar('reason'));
                $known = array_map([self::class, 'findingKey'], Precheck::report($submission)['findings'] ?? []);
                if ($reason === '' || !in_array($key, $known, true)) {
                    $request->redirectUrl($back . '?error=empty');
                }
                $dismissed = json_decode((string) $submission->getData(VestnikRulesPlugin::PRECHECK_DISMISSED), true) ?: [];
                $dismissed[$key] = $reason;
                Repo::submission()->edit($submission, [
                    VestnikRulesPlugin::PRECHECK_DISMISSED => json_encode($dismissed, JSON_UNESCAPED_UNICODE),
                ]);
                break;
            case 'sendFeedback':
                // Уходит текст из поля формы, который секретарь мог править, а не исходный черновик.
                $text = trim((string) $request->getUserVar('feedback'));
                if ($text === '') {
                    $request->redirectUrl($back . '?error=empty');
                }
                $this->plugin->recordPrecheckFeedback($submission, $text, $user);
                break;
            case 'confirmReady':
                $this->plugin->recordOriginality($submission, VestnikRulesPlugin::STATUS_CHECKING, null, '', $user);
                break;
        }
        $request->redirectUrl($back . '?saved=' . $action);
    }

    /** Устойчивый ключ замечания: правило и подробность. */
    public static function findingKey(array $finding): string
    {
        return md5(($finding['rule_id'] ?? '') . '|' . ($finding['detail'] ?? '') . '|' . ($finding['location'] ?? ''));
    }

    /** Материал журнала на этапе подачи, доступный этому пользователю. */
    private function loadSubmission($request, int $id): ?Submission
    {
        $context = $request->getContext();
        $user = $request->getUser();
        $submission = $id ? Repo::submission()->get($id) : null;
        if (!$submission
            || (int) $submission->getData('contextId') !== (int) $context->getId()
            || (int) $submission->getData('stageId') !== WORKFLOW_STAGE_ID_SUBMISSION
            || (!$this->seesAll() && !$this->isAssigned($submission, (int) $user->getId()))) {
            return null;
        }
        return $submission;
    }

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
