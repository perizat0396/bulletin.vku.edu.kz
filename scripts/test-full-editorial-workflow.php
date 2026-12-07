<?php
/**
 * Local end-to-end editorial workflow check.
 */
require(dirname(__FILE__) . '/bootstrap.php');
require(dirname(__FILE__) . '/editorial-roles.php');
require(dirname(__FILE__) . '/workflow-fixtures.php');

use APP\core\Application;
use APP\core\PageRouter;
use APP\facades\Repo;
use APP\issue\Issue;
use Illuminate\Support\Facades\DB;
use PKP\cliTool\CommandLineTool;
use PKP\config\Config;
use PKP\context\Context;
use PKP\core\Core;
use PKP\core\PKPRequest;
use PKP\db\DAORegistry;
use PKP\plugins\PluginRegistry;
use PKP\decision\Decision;
use PKP\mail\mailables\DecisionAcceptNotifyAuthor;
use PKP\mail\mailables\DecisionNotifyReviewer;
use PKP\mail\mailables\DecisionSendToProductionNotifyAuthor;
use PKP\mail\mailables\DecisionRequestRevisionsNotifyAuthor;
use PKP\mail\mailables\RevisedVersionNotify;
use PKP\submission\PKPSubmission;
use PKP\submission\reviewAssignment\ReviewAssignment;
use PKP\submission\reviewRound\ReviewRound;
use PKP\submissionFile\SubmissionFile;

class WorkflowCheckRouter extends PageRouter
{
    public ?Context $cliContext = null;

    public function getContext(PKPRequest $request, bool $forceReload = false): ?Context
    {
        return $this->cliContext;
    }
}

class TestFullEditorialWorkflowTool extends CommandLineTool
{
    use WorkflowFixtures;

    private array $submissionIds = [];
    private array $issueIds = [];
    private array $userIds = [];
    private array $baseline = [];
    private ?string $pdfPath = null;
    private WorkflowCheckRouter $router;
    private EditorialRoles $roles;

    private function checkJournal(array $row, string $token): void
    {
        $path = $row['path'];
        $journal = DAORegistry::getDAO('JournalDAO')->getByPath($path);
        $this->require((bool) $journal, "Missing journal {$path}");
        $this->router->cliContext = $journal;
        $contextId = $journal->getId();
        $this->baseline[$contextId] = [
            DB::table('submissions')->where('context_id', $contextId)->count(),
            DB::table('issues')->where('journal_id', $contextId)->count(),
        ];

        $authorName = "workflow_author_{$path}_{$token}";
        $editorName = "workflow_editor_{$path}_{$token}";
        $authorId = $this->createUser($authorName, null, 'Workflow Check', [
            'vestnikCity' => 'Усть-Каменогорск',
            'vestnikAcademicDegree' => 'phd',
        ]);
        $authorProfile = Repo::user()->get($authorId);
        $this->require($authorProfile->getData('vestnikCity') === 'Усть-Каменогорск'
            && $authorProfile->getData('vestnikAcademicDegree') === 'phd',
            "Author city or academic degree not stored in {$path}");
        $editorId = $this->createUser($editorName);
        $author = $this->assignRole($authorName, $path, 'Author');
        $editor = $this->assignRole($editorName, $path, 'Section editor', array_column($row['sections'], 'abbrev'));
        $reviewers = [];
        foreach (range(1, $path === 'tfm' ? 3 : 2) as $index) {
            $name = "workflow_reviewer_{$path}_{$index}_{$token}";
            $reviewers[] = $this->createUser($name);
            $this->assignRole($name, $path, 'Reviewer');
        }

        $submission = Repo::submission()->newDataObject([
            'contextId' => $contextId,
            'submitterId' => $authorId,
            'stageId' => WORKFLOW_STAGE_ID_SUBMISSION,
            'submissionProgress' => 1,
            'locale' => 'ru',
        ]);
        $publication = Repo::publication()->newDataObject([
            'sectionId' => $editor[3][0],
            'title' => ['ru' => "Temporary workflow check {$path} {$token}"],
            'abstract' => ['ru' => '<p>Temporary local manuscript. Not a scholarly publication.</p>'],
        ]);
        $submissionId = Repo::submission()->add($submission, $publication, $journal);
        $this->submissionIds[$submissionId] = $journal;
        $publication = Repo::submission()->get($submissionId)->getCurrentPublication();
        $contributor = Repo::author()->newDataObject([
            'publicationId' => $publication->getId(),
            'givenName' => ['ru' => 'Temporary'],
            'familyName' => ['ru' => 'Author'],
            'email' => "{$authorName}@vestnik.test",
            'country' => 'KZ',
            'userGroupId' => $author[2],
            'includeInBrowse' => true,
            'seq' => 0,
        ]);
        $contributorId = Repo::author()->add($contributor);
        Repo::publication()->edit($publication, ['primaryContactId' => $contributorId]);
        Repo::stageAssignment()->build($submissionId, $author[2], $authorId, false, true);
        $this->addFile($submissionId, $authorId, SubmissionFile::SUBMISSION_FILE_SUBMISSION);
        Repo::submission()->submit(Repo::submission()->get($submissionId), $journal);
        $this->require(DB::table('stage_assignments')->where('submission_id', $submissionId)
            ->where('user_id', $editorId)->exists(), "Editor not assigned in {$path}");

        // Запрет: на рецензирование только после антиплагиата не ниже 70%.
        $this->blocked($submissionId, $editorId, Decision::EXTERNAL_REVIEW, null, 'originality', $path);
        $this->setOriginality($submissionId, $editorId, 'checking');
        $this->blocked($submissionId, $editorId, Decision::EXTERNAL_REVIEW, null, 'originality', $path);
        $this->setOriginality($submissionId, $editorId, 'failed', 64);
        $this->blocked($submissionId, $editorId, Decision::EXTERNAL_REVIEW, null, 'originality', $path);
        $this->setOriginality($submissionId, $editorId, 'passed', 86);
        $submission = Repo::submission()->get($submissionId);
        $this->require($submission->getData('vestnikOriginalityStatus') === 'passed'
            && (int) $submission->getData('vestnikOriginality') === 86, "Originality status not stored in {$path}");
        $notes = DB::table('queries as q')->join('notes as n', 'n.assoc_id', '=', 'q.query_id')
            ->where('q.assoc_id', $submissionId)->where('n.assoc_type', Application::ASSOC_TYPE_QUERY)->count();
        $this->require($notes === 3, "Expected 3 originality discussions in {$path}, got {$notes}");
        $this->require(DB::table('query_participants as p')->join('queries as q', 'q.query_id', '=', 'p.query_id')
            ->where('q.assoc_id', $submissionId)->where('p.user_id', $authorId)->count() === 3,
            "Author is not a participant of originality discussions in {$path}");

        $this->decide($submissionId, $editorId, Decision::EXTERNAL_REVIEW);
        $this->require((int) Repo::submission()->get($submissionId)->getData('stageId') === WORKFLOW_STAGE_ID_EXTERNAL_REVIEW,
            "Review stage not reached in {$path}");
        $roundDao = DAORegistry::getDAO('ReviewRoundDAO');
        $round = $roundDao->getReviewRound($submissionId, WORKFLOW_STAGE_ID_EXTERNAL_REVIEW, 1);
        $this->require((bool) $round, "Review round not created in {$path}");
        $form = DAORegistry::getDAO('ReviewFormDAO')->getByAssocId(Application::getContextAssocType(), $contextId)->toArray()[0];
        // Запрет: решение по рецензиям только после двух рецензий.
        $this->blocked($submissionId, $editorId, Decision::PENDING_REVISIONS, $round->getId(), 'reviews', $path);
        $reviews = [];
        foreach ($reviewers as $index => $reviewerId) {
            $recommendation = $path === 'tfm' && $index === 1
                ? ReviewAssignment::SUBMISSION_REVIEWER_RECOMMENDATION_PENDING_REVISIONS
                : ReviewAssignment::SUBMISSION_REVIEWER_RECOMMENDATION_ACCEPT;
            $reviews[] = $this->submitReview($submissionId, $round->getId(), $reviewerId, $editorId, $form->getId(), $recommendation);
        }
        $this->require(DB::table('review_assignments')->where('submission_id', $submissionId)->count() === count($reviewers),
            "Wrong reviewer count in {$path}");

        $revisionDecision = $this->decide($submissionId, $editorId, Decision::PENDING_REVISIONS, $round->getId());
        $this->sendMail('EDITOR_DECISION_REVISIONS', new DecisionRequestRevisionsNotifyAuthor(
            $journal, Repo::submission()->get($submissionId), $revisionDecision, $reviews), $editorId, $authorId);
        $this->require($roundDao->getById($round->getId())->getStatus() === ReviewRound::REVIEW_ROUND_STATUS_REVISIONS_REQUESTED,
            "Revisions not requested in {$path}");
        sleep(1); // updatedAt must be later than the decision's second-precision timestamp.
        $this->addFile($submissionId, $authorId, SubmissionFile::SUBMISSION_FILE_REVIEW_REVISION, $round->getId());
        $roundDao->updateStatus($roundDao->getById($round->getId()));
        $this->sendMail('REVISED_VERSION_NOTIFY', new RevisedVersionNotify($journal, Repo::submission()->get($submissionId),
            Repo::user()->get($authorId), $roundDao->getById($round->getId())), $authorId, $editorId);
        $this->require($roundDao->getById($round->getId())->getStatus() === ReviewRound::REVIEW_ROUND_STATUS_REVISIONS_SUBMITTED,
            "Author revision not detected in {$path}");

        $issue = Repo::issue()->newDataObject();
        $issue->setJournalId($contextId);
        $issue->setVolume(999);
        $issue->setNumber('QA-' . $token);
        $issue->setYear(2026);
        $issue->setShowVolume(true);
        $issue->setShowNumber(true);
        $issue->setShowYear(true);
        $issue->setPublished(false);
        $issue->setAccessStatus(Issue::ISSUE_ACCESS_OPEN);
        $issueId = Repo::issue()->add($issue);
        $this->issueIds[$issueId] = $journal;

        $acceptDecision = $this->decide($submissionId, $editorId, Decision::ACCEPT, $round->getId());
        $this->sendMail('EDITOR_DECISION_ACCEPT', new DecisionAcceptNotifyAuthor(
            $journal, Repo::submission()->get($submissionId), $acceptDecision, $reviews), $editorId, $authorId);
        foreach ($reviewers as $reviewerId) {
            // В интерфейсе описание решения подставляет форма письма.
            $this->sendMail('EDITOR_DECISION_NOTIFY_REVIEWERS', (new DecisionNotifyReviewer(
                $journal, Repo::submission()->get($submissionId), $acceptDecision))
                ->addData([DecisionNotifyReviewer::DECISION_DESCRIPTION => 'Accepted for publication.']), $editorId, $reviewerId);
        }
        $this->require((int) Repo::submission()->get($submissionId)->getData('stageId') === WORKFLOW_STAGE_ID_EDITING,
            "Editing stage not reached in {$path}");
        // Запрет: в производство только с томом и номером.
        $this->blocked($submissionId, $editorId, Decision::SEND_TO_PRODUCTION, null, 'issue', $path);
        Repo::publication()->edit(Repo::submission()->get($submissionId)->getCurrentPublication(), ['issueId' => $issueId]);
        $productionDecision = $this->decide($submissionId, $editorId, Decision::SEND_TO_PRODUCTION);
        $this->sendMail('EDITOR_DECISION_SEND_TO_PRODUCTION', new DecisionSendToProductionNotifyAuthor(
            $journal, Repo::submission()->get($submissionId), $productionDecision), $editorId, $authorId);
        $this->require((int) Repo::submission()->get($submissionId)->getData('stageId') === WORKFLOW_STAGE_ID_PRODUCTION,
            "Production stage not reached in {$path}");

        $publication = Repo::submission()->get($submissionId)->getCurrentPublication();
        $galley = Repo::galley()->newDataObject([
            'publicationId' => $publication->getId(),
            'label' => 'PDF',
            'locale' => 'ru',
            'seq' => 0,
            'isApproved' => true,
        ]);
        $galleyId = Repo::galley()->add($galley);
        $this->addFile($submissionId, $editorId, SubmissionFile::SUBMISSION_FILE_PROOF, null, $galleyId);

        Repo::issue()->edit(Repo::issue()->get($issueId), [
            'published' => true,
            'datePublished' => Core::getCurrentDate(),
        ]);
        Repo::publication()->publish(Repo::publication()->get($publication->getId()));
        $this->require((int) Repo::publication()->get($publication->getId())->getData('status') === PKPSubmission::STATUS_PUBLISHED,
            "Article not published in {$path}");
        $html = @file_get_contents("http://localhost/{$path}/ru/article/view/{$submissionId}");
        $this->require($html !== false && str_contains($html, "Temporary workflow check {$path} {$token}"),
            "Published article not visible in {$path}");
        $pdf = @file_get_contents("http://localhost/{$path}/ru/article/download/{$submissionId}/{$galleyId}");
        $this->require($pdf !== false && str_starts_with($pdf, '%PDF-'), "Published PDF not accessible in {$path}");
        $authorProfile = Repo::user()->get($authorId);
        $this->require($authorProfile->getData('vestnikCity') === 'Усть-Каменогорск'
            && $authorProfile->getData('vestnikAcademicDegree') === 'phd',
            "Author city or academic degree lost during workflow in {$path}");
        echo "{$path}: submission, " . count($reviewers) . " reviews, revision, acceptance, production, issue, article and PDF OK\n";
    }

    /** Решение не проходит, и именно по этому правилу. */
    private function blocked(int $submissionId, int $editorId, int $code, ?int $roundId, string $rule, string $path): void
    {
        $plugin = PluginRegistry::getPlugin('generic', 'vestnikrulesplugin');
        $expected = $plugin->decisionBlocks($code, Repo::submission()->get($submissionId))[$rule] ?? null;
        $errors = $this->decisionErrors($submissionId, $editorId, $code, $roundId);
        $this->require($expected !== null && in_array($expected, $errors['decision'] ?? [], true),
            "Decision {$code} not blocked by rule {$rule} in {$path}: " . json_encode($errors, JSON_UNESCAPED_UNICODE));
    }

    private function checkMail(array $rows, string $token): void
    {
        $response = @file_get_contents('http://mail:8025/api/v1/messages?limit=500');
        $this->require($response !== false, 'Mailpit API is not available');
        $messages = json_decode($response, true, 512, JSON_THROW_ON_ERROR)['messages'] ?? [];
        foreach ($rows as $row) {
            if (($this->argv[0] ?? 'all') !== 'all' && $row['path'] !== $this->argv[0]) {
                continue;
            }
            $path = $row['path'];
            $count = ['author' => 0, 'editor' => 0, 'reviewer' => 0];
            foreach ($messages as $message) {
                $to = $message['To'][0]['Address'] ?? '';
                if (!preg_match("/^workflow_(author|editor|reviewer)_{$path}_.*{$token}@/", $to, $match)) {
                    continue;
                }
                $count[$match[1]]++;
                $subject = $message['Subject'] ?? '';
                if ($match[1] === 'reviewer') {
                    $this->require(str_contains($subject, $row['name']['ru']), "Reviewer subject without journal name in {$path}: {$subject}");
                }
                $full = @file_get_contents('http://mail:8025/api/v1/message/' . $message['ID']);
                $this->require($full !== false, 'Mailpit message is not available');
                $text = $subject . ' ' . (json_decode($full, true)['HTML'] ?? '');
                $this->require(!preg_match('/\{\$[A-Za-z]|\{[a-z_]+\}/', $text), "Unexpanded email variable in {$path}: {$subject}");
            }
            // Автор: получение, доработка, принятие, вёрстка. Редактор: согласия
            // рецензентов и исправленная версия. Рецензент: приглашение и решение.
            $reviewers = $path === 'tfm' ? 3 : 2;
            $this->require($count['author'] >= 7 && $count['editor'] >= $reviewers + 1 && $count['reviewer'] >= 2 * $reviewers,
                "Missing workflow emails in {$path}: " . json_encode($count));
            echo "{$path}: emails author {$count['author']}, editor {$count['editor']}, reviewers {$count['reviewer']} in Mailpit OK\n";
        }
    }

    public function execute()
    {
        $this->require(Config::getVar('email', 'smtp_server') === 'mail', 'Mailpit SMTP is required');
        $rows = json_decode(file_get_contents(dirname(__FILE__) . '/journals.json'), true, 512, JSON_THROW_ON_ERROR)['journals'];
        $path = $this->argv[0] ?? 'all';
        $this->require($path === 'all' || $path === '--cleanup' || in_array($path, array_column($rows, 'path'), true), 'Unknown journal path');
        $this->roles = new EditorialRoles();
        $this->router = new WorkflowCheckRouter();
        $this->router->setApplication(Application::get());
        Application::get()->getRequest()->setRouter($this->router);
        if ($path === '--cleanup') {
            $tokenToClean = $this->argv[1] ?? '';
            $this->require((bool) preg_match('/^[a-f0-9]{6}$/', $tokenToClean), 'Expected six-character test token');
            $this->cleanupToken($tokenToClean);
            return;
        }
        $token = bin2hex(random_bytes(3));
        echo "Temporary run token: {$token}\n";
        $failure = null;

        $this->pdfPath = tempnam(sys_get_temp_dir(), 'workflow-');
        $pdf = new \Mpdf\Mpdf(['tempDir' => sys_get_temp_dir(), 'default_font' => 'dejavusans']);
        $pdf->WriteHTML('<h1>Temporary workflow check</h1><p>Local test only.</p>');
        $pdf->Output($this->pdfPath, \Mpdf\Output\Destination::FILE);

        try {
            foreach ($rows as $row) {
                if ($path === 'all' || $row['path'] === $path) {
                    $this->checkJournal($row, $token);
                }
            }
            $this->checkMail($rows, $token);
        } catch (Throwable $error) {
            $failure = $error;
            fwrite(STDERR, 'Scenario failed: ' . $error->getMessage() . PHP_EOL);
        } finally {
            foreach ($this->submissionIds as $id => $journal) {
                $this->router->cliContext = $journal;
                if ($submission = Repo::submission()->get($id)) {
                    Repo::submission()->delete($submission);
                }
            }
            foreach ($this->issueIds as $id => $journal) {
                $this->router->cliContext = $journal;
                if ($issue = Repo::issue()->get($id)) {
                    Repo::issue()->delete($issue);
                }
            }
            if ($this->userIds) {
                DB::table('subeditor_submission_group')->whereIn('user_id', $this->userIds)->delete();
                foreach ($this->userIds as $id) {
                    if ($user = Repo::user()->get($id)) {
                        Repo::user()->delete($user);
                    }
                }
            }
            if ($this->pdfPath && is_file($this->pdfPath)) {
                unlink($this->pdfPath);
            }
        }
        foreach ($this->baseline as $contextId => [$submissions, $issues]) {
            $this->require(DB::table('submissions')->where('context_id', $contextId)->count() === $submissions,
                "Temporary submission remained in context {$contextId}");
            $this->require(DB::table('issues')->where('journal_id', $contextId)->count() === $issues,
                "Temporary issue remained in context {$contextId}");
        }
        if ($failure) {
            throw $failure;
        }
        echo "Workflow verified; temporary submissions, issues and users removed\n";
    }

    private function cleanupToken(string $token): void
    {
        $users = DB::table('users')->where('username', 'like', 'workflow_%')->get()
            ->filter(fn ($user) => str_ends_with($user->username, '_' . $token));
        $this->require($users->isNotEmpty(), "No temporary users for {$token}");
        $authorIds = $users->filter(fn ($user) => str_starts_with($user->username, 'workflow_author_'))
            ->pluck('user_id')->all();
        $submissionIds = DB::table('stage_assignments')->whereIn('user_id', $authorIds)
            ->distinct()->pluck('submission_id')->all();
        foreach ($submissionIds as $submissionId) {
            $submission = Repo::submission()->get($submissionId);
            $journal = DAORegistry::getDAO('JournalDAO')->getById($submission->getData('contextId'));
            $this->router->cliContext = $journal;
            if ($submission) {
                Repo::submission()->delete($submission);
            }
        }
        foreach (DB::table('issues')->where('number', 'QA-' . $token)->get() as $row) {
            $this->router->cliContext = DAORegistry::getDAO('JournalDAO')->getById($row->journal_id);
            if ($issue = Repo::issue()->get($row->issue_id)) {
                Repo::issue()->delete($issue);
            }
        }
        $userIds = $users->pluck('user_id')->all();
        DB::table('subeditor_submission_group')->whereIn('user_id', $userIds)->delete();
        foreach ($userIds as $id) {
            if ($user = Repo::user()->get($id)) {
                Repo::user()->delete($user);
            }
        }
        echo "Temporary workflow data for {$token} removed\n";
    }
}

(new TestFullEditorialWorkflowTool($argv ?? []))->execute();
