<?php

/**
 * @file plugins/generic/vestnikRules/SpecialistHandler.php
 *
 * Рабочее окно специалиста из ИНСТРУКЦИИ 2: статьи, которые ответственный
 * секретарь принял после рецензирования (этап редактирования OJS), по сериям и
 * разделам; у каждой автор, название, аннотация и кнопки «Скачать», «Принять»,
 * «Отказать».
 *
 * @class SpecialistHandler
 */

namespace APP\plugins\generic\vestnikRules;

use APP\core\Application;
use APP\facades\Repo;
use APP\handler\Handler;
use APP\issue\Issue;
use APP\submission\Submission;
use APP\template\TemplateManager;
use Illuminate\Support\Facades\DB;
use PKP\context\Context;
use PKP\core\Core;
use PKP\decision\Decision;
use PKP\security\authorization\ContextAccessPolicy;
use PKP\security\Role;
use PKP\stageAssignment\StageAssignment;
use PKP\submissionFile\SubmissionFile;
use PKP\user\User;

class SpecialistHandler extends Handler
{
    /** @copydoc PKPHandler::_isBackendPage */
    public $_isBackendPage = true;

    /** Какой файл отдавать по кнопке «Скачать»: первый найденный этап. */
    private const FILE_STAGES = [
        SubmissionFile::SUBMISSION_FILE_FINAL => WORKFLOW_STAGE_ID_EDITING,
        SubmissionFile::SUBMISSION_FILE_REVIEW_REVISION => WORKFLOW_STAGE_ID_EXTERNAL_REVIEW,
        SubmissionFile::SUBMISSION_FILE_SUBMISSION => WORKFLOW_STAGE_ID_SUBMISSION,
    ];

    public function __construct(private VestnikRulesPlugin $plugin)
    {
        parent::__construct();
        $this->addRoleAssignment([Role::ROLE_ID_SITE_ADMIN, Role::ROLE_ID_MANAGER], ['index', 'accept', 'reject']);
    }

    public function authorize($request, &$args, $roleAssignments)
    {
        $this->addPolicy(new ContextAccessPolicy($request, $roleAssignments));
        return parent::authorize($request, $args, $roleAssignments);
    }

    public function index($args, $request)
    {
        $this->setupTemplate($request);
        $user = $request->getUser();
        $groups = [];
        foreach ($this->journals($user) as $journal) {
            $issues = $this->issueOptions($journal);
            $sections = [];
            $submissions = Repo::submission()->getCollector()
                ->filterByContextIds([$journal->getId()])
                ->filterByStageIds([WORKFLOW_STAGE_ID_EDITING, WORKFLOW_STAGE_ID_PRODUCTION])
                ->filterByStatus([Submission::STATUS_QUEUED])
                ->orderBy('dateSubmitted', 'ASC')
                ->getMany();
            foreach ($submissions as $submission) {
                $publication = $submission->getCurrentPublication();
                $section = Repo::section()->get((int) $publication->getData('sectionId'));
                $sectionTitle = $section?->getLocalizedTitle() ?? '';
                $issueId = (int) $publication->getData('issueId');
                $issue = $issueId ? Repo::issue()->get($issueId) : null;
                $sections[$sectionTitle][] = [
                    'id' => $submission->getId(),
                    'contextId' => $journal->getId(),
                    'title' => $publication->getLocalizedFullTitle(),
                    'authors' => implode(', ', array_map(fn ($author) => $author->getFullName(), iterator_to_array($publication->getData('authors') ?? []))),
                    'abstract' => trim(html_entity_decode(strip_tags((string) $publication->getLocalizedData('abstract')), ENT_QUOTES)),
                    'accepted' => (int) $submission->getData('stageId') === WORKFLOW_STAGE_ID_PRODUCTION,
                    'issueId' => $issueId,
                    'issueLabel' => $issue?->getIssueIdentification(),
                    'fileUrl' => $this->fileUrl($request, $journal, $submission),
                    'workflowUrl' => $request->getDispatcher()->url($request, Application::ROUTE_PAGE, $journal->getPath(),
                        'dashboard', 'editorial', null, ['workflowSubmissionId' => $submission->getId()]),
                ];
            }
            ksort($sections);
            $groups[] = [
                'name' => $journal->getLocalizedName(),
                'issues' => $issues,
                'sections' => $sections,
                'count' => array_sum(array_map('count', $sections)),
            ];
        }

        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->addStyleSheet(
            'vestnikOriginality',
            $request->getBaseUrl() . '/' . $this->plugin->getPluginPath() . '/styles/originality.css?v='
                . @filemtime($this->plugin->getPluginPath() . '/styles/originality.css'),
            ['contexts' => 'backend']
        );
        $notice = null;
        foreach (['accepted', 'returned'] as $key) {
            if ($id = (int) $request->getUserVar($key)) {
                $notice = __("plugins.generic.vestnikRules.specialist.done.{$key}", ['id' => $id]);
            }
        }
        $error = (string) $request->getUserVar('error');
        $templateMgr->assign([
            'pageComponent' => 'Page',
            'pageTitle' => __('plugins.generic.vestnikRules.specialist.title'),
            'pageWidth' => TemplateManager::PAGE_WIDTH_FULL,
            'vestnikGroups' => $groups,
            'vestnikNotice' => $notice,
            'vestnikError' => in_array($error, ['submission', 'issue', 'reason', 'decision'], true)
                ? __("plugins.generic.vestnikRules.specialist.error.{$error}") : null,
            'vestnikAcceptUrl' => $request->getDispatcher()->url($request, Application::ROUTE_PAGE, null, 'specialist', 'accept'),
            'vestnikRejectUrl' => $request->getDispatcher()->url($request, Application::ROUTE_PAGE, null, 'specialist', 'reject'),
            'vestnikYear' => (int) date('Y'),
        ]);
        $templateMgr->display($this->plugin->getTemplateResource('specialist.tpl'));
    }

    /** «Принять»: выпуск обязателен, затем в производство. */
    public function accept($args, $request)
    {
        [$submission, $journal] = $this->postedSubmission($request, WORKFLOW_STAGE_ID_EDITING);
        $issueId = (int) $request->getUserVar('issueId');
        if ($issueId) {
            $issue = Repo::issue()->get($issueId);
            if (!$issue || (int) $issue->getJournalId() !== (int) $journal->getId()) {
                $this->back($request, 'error=issue');
            }
        } else {
            $volume = (int) $request->getUserVar('volume');
            $number = trim((string) $request->getUserVar('number'));
            $year = (int) $request->getUserVar('year');
            if ($volume < 1 || $number === '' || mb_strlen($number) > 40 || $year < 1990 || $year > 2100) {
                $this->back($request, 'error=issue');
            }
            $issueId = $this->findOrCreateIssue($journal, $volume, $number, $year);
        }

        Repo::publication()->edit($submission->getCurrentPublication(), ['issueId' => $issueId]);
        if (!$this->decide(Repo::submission()->get($submission->getId()), $journal, Decision::SEND_TO_PRODUCTION, $request->getUser())) {
            $this->back($request, 'error=decision');
        }
        $this->back($request, 'accepted=' . $submission->getId());
    }

    /** «Отказать»: причина обязательна, статья возвращается секретарю. */
    public function reject($args, $request)
    {
        [$submission, $journal] = $this->postedSubmission($request, WORKFLOW_STAGE_ID_EDITING);
        $reason = trim((string) $request->getUserVar('reason'));
        if ($reason === '') {
            $this->back($request, 'error=reason');
        }
        $user = $request->getUser();
        if (!$this->decide($submission, $journal, Decision::BACK_FROM_COPYEDITING, $user)) {
            $this->back($request, 'error=decision');
        }
        $submission = Repo::submission()->get($submission->getId());

        $secretaries = StageAssignment::withSubmissionIds([$submission->getId()])
            ->withRoleIds([Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_MANAGER])
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $title = (string) $submission->getCurrentPublication()->getLocalizedFullTitle();
        Repo::query()->addQuery(
            (int) $submission->getId(),
            (int) $submission->getData('stageId'),
            __('plugins.generic.vestnikRules.specialist.rejected.subject', ['title' => $title]),
            '<p>' . htmlspecialchars(__('plugins.generic.vestnikRules.specialist.rejected.body', [
                'title' => $title,
                'name' => $user->getFullName(),
            ]), ENT_QUOTES) . '</p><p>' . nl2br(htmlspecialchars($reason, ENT_QUOTES)) . '</p>',
            $user,
            array_merge($secretaries, [(int) $user->getId()]),
            (int) $journal->getId(),
            true
        );
        $this->back($request, 'returned=' . $submission->getId());
    }

    /**
     * Журналы, где у пользователя роль уровня главного редактора.
     *
     * @return Context[]
     */
    private function journals(User $user): array
    {
        $all = Application::getContextDAO()->getAll(true)->toArray();
        $roles = (array) $this->getAuthorizedContextObject(Application::ASSOC_TYPE_USER_ROLES);
        if (in_array(Role::ROLE_ID_SITE_ADMIN, $roles, true)) {
            return array_values(array_filter($all, fn ($journal) => $this->plugin->getEnabled((int) $journal->getId())));
        }
        $ids = DB::table('user_user_groups as u')
            ->join('user_groups as g', 'g.user_group_id', '=', 'u.user_group_id')
            ->where('u.user_id', $user->getId())
            ->where('g.role_id', Role::ROLE_ID_MANAGER)
            ->pluck('g.context_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        return array_values(array_filter($all, fn ($journal) => in_array((int) $journal->getId(), $ids, true)
            && $this->plugin->getEnabled((int) $journal->getId())));
    }

    /** @return array<int, string> выпуск => «Том 2, № 2 (2026)», сначала неопубликованные. */
    private function issueOptions(Context $journal): array
    {
        $issues = Repo::issue()->getCollector()->filterByContextIds([$journal->getId()])->getMany()->all();
        usort($issues, fn (Issue $a, Issue $b) => [(int) $a->getPublished(), -(int) $a->getYear(), -(int) $a->getVolume(), -(int) $a->getNumber()]
            <=> [(int) $b->getPublished(), -(int) $b->getYear(), -(int) $b->getVolume(), -(int) $b->getNumber()]);
        $options = [];
        foreach ($issues as $issue) {
            $label = $issue->getIssueIdentification();
            $options[$issue->getId()] = $issue->getPublished() ? $label . ' - ' . __('plugins.generic.vestnikRules.specialist.published') : $label;
        }
        return $options;
    }

    private function findOrCreateIssue(Context $journal, int $volume, string $number, int $year): int
    {
        $existing = DB::table('issues')
            ->where('journal_id', $journal->getId())
            ->where('volume', $volume)
            ->where('number', $number)
            ->where('year', $year)
            ->value('issue_id');
        if ($existing) {
            return (int) $existing;
        }
        $issue = Repo::issue()->newDataObject();
        $issue->setJournalId($journal->getId());
        $issue->setVolume($volume);
        $issue->setNumber($number);
        $issue->setYear($year);
        $issue->setShowVolume(true);
        $issue->setShowNumber(true);
        $issue->setShowYear(true);
        $issue->setShowTitle(false);
        $issue->setPublished(false);
        $issue->setAccessStatus(Issue::ISSUE_ACCESS_OPEN);
        return Repo::issue()->add($issue);
    }

    private function decide(Submission $submission, Context $journal, int $code, User $user): bool
    {
        $props = [
            'decision' => $code,
            'submissionId' => $submission->getId(),
            'editorId' => $user->getId(),
            'stageId' => (int) $submission->getData('stageId'),
            'dateDecided' => Core::getCurrentDate(),
        ];
        $errors = Repo::decision()->validate($props, Repo::decision()->getDecisionType($code), $submission, $journal);
        if ($errors) {
            return false;
        }
        Repo::decision()->add(Repo::decision()->newDataObject($props));
        return true;
    }

    /**
     * Материал из формы: POST с CSRF, этап редактирования, журнал из списка
     * пользователя.
     *
     * @return array{0: Submission, 1: Context}
     */
    private function postedSubmission($request, int $stageId): array
    {
        if (!$request->isPost() || !$request->checkCSRF()) {
            $this->back($request, 'error=submission');
        }
        $submission = Repo::submission()->get((int) $request->getUserVar('submissionId'));
        $journals = [];
        foreach ($this->journals($request->getUser()) as $journal) {
            $journals[(int) $journal->getId()] = $journal;
        }
        if (!$submission
            || !isset($journals[(int) $submission->getData('contextId')])
            || (int) $submission->getData('stageId') !== $stageId
            || (int) $submission->getData('status') !== Submission::STATUS_QUEUED) {
            $this->back($request, 'error=submission');
        }
        return [$submission, $journals[(int) $submission->getData('contextId')]];
    }

    private function fileUrl($request, Context $journal, Submission $submission): ?string
    {
        // stageId - этап самого файла: по нему OJS проверяет доступ.
        foreach (self::FILE_STAGES as $fileStage => $workflowStage) {
            $file = Repo::submissionFile()->getCollector()
                ->filterBySubmissionIds([$submission->getId()])
                ->filterByFileStages([$fileStage])
                ->getMany()
                ->sortByDesc(fn ($file) => $file->getData('createdAt'))
                ->first();
            if ($file) {
                return $request->getDispatcher()->url($request, Application::ROUTE_COMPONENT, $journal->getPath(),
                    'api.file.FileApiHandler', 'downloadFile', null, [
                        'submissionFileId' => $file->getId(),
                        'submissionId' => $submission->getId(),
                        'stageId' => $workflowStage,
                    ]);
            }
        }
        return null;
    }

    private function back($request, string $query): never
    {
        $request->redirectUrl($request->getDispatcher()->url($request, Application::ROUTE_PAGE, null, 'specialist') . '?' . $query);
        exit;
    }
}
