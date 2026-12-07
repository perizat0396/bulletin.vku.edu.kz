<?php
/**
 * Local check of the revision deadline (5 working days, then auto-decline).
 */
require(dirname(__FILE__) . '/bootstrap.php');
require(dirname(__FILE__) . '/editorial-roles.php');
require(dirname(__FILE__) . '/workflow-fixtures.php');

use APP\core\Application;
use APP\core\PageRouter;
use APP\facades\Repo;
use APP\plugins\generic\vestnikRules\RevisionDeadlines;
use APP\submission\Submission;
use Illuminate\Support\Facades\DB;
use PKP\cliTool\CommandLineTool;
use PKP\config\Config;
use PKP\context\Context;
use PKP\core\PKPRequest;
use PKP\db\DAORegistry;
use PKP\decision\Decision;
use PKP\plugins\PluginRegistry;
use PKP\submission\reviewAssignment\ReviewAssignment;
use PKP\submissionFile\SubmissionFile;

class DeadlineCheckRouter extends PageRouter
{
    public ?Context $cliContext = null;

    public function getContext(PKPRequest $request, bool $forceReload = false): ?Context
    {
        return $this->cliContext;
    }
}

class TestRevisionDeadlinesTool extends CommandLineTool
{
    use WorkflowFixtures;

    private array $userIds = [];
    private ?string $pdfPath = null;
    private DeadlineCheckRouter $router;
    private EditorialRoles $roles;

    private function name(string $role, string $path, string $token): string
    {
        return "deadlineqa_{$role}_{$path}_{$token}";
    }

    /** Calendar: known deadlines in 2026 and over the new year. */
    private function checkCalendar(): void
    {
        $cases = [
            '2026-11-20' => '2026-11-27', // Friday: plain week
            '2026-03-06' => '2026-03-16', // 8 March on Sunday, Monday 9 March off
            '2026-03-20' => '2026-04-01', // Nauryz 21-23 March, two days moved to 24-25 March
            '2026-08-28' => '2026-09-07', // 30 August on Sunday, Monday 31 August off
            '2026-12-14' => '2026-12-22', // 16 December on Wednesday
            '2026-05-22' => '2026-06-01', // Kurban ait 27 May (extra holiday)
        ];
        foreach ($cases as $start => $expected) {
            $actual = RevisionDeadlines::deadline(new DateTimeImmutable("{$start} 15:30"))->format('Y-m-d');
            $this->require($actual === $expected, "Deadline from {$start}: {$actual}, expected {$expected}");
        }
        $this->require(!RevisionDeadlines::isWorkingDay(new DateTimeImmutable('2026-01-07')), '7 January is a working day');
        $this->require(RevisionDeadlines::isWorkingDay(new DateTimeImmutable('2026-11-20')), '20 November 2026 is not a working day');
        echo "calendar: " . count($cases) . " deadlines, holidays and transfers OK\n";
    }

    private function submission(Context $journal, array $author, int $authorId, string $title, int $editorGroupId, int $editorId): int
    {
        $sectionId = Repo::section()->getCollector()->filterByContextIds([$journal->getId()])->getMany()
            ->first(fn ($section) => !$section->getData('isInactive'))->getId();
        $submissionId = Repo::submission()->add(
            Repo::submission()->newDataObject([
                'contextId' => $journal->getId(),
                'submitterId' => $authorId,
                'stageId' => WORKFLOW_STAGE_ID_SUBMISSION,
                'submissionProgress' => 1,
                'locale' => 'ru',
            ]),
            Repo::publication()->newDataObject([
                'sectionId' => $sectionId,
                'title' => ['ru' => $title],
                'abstract' => ['ru' => '<p>Temporary local manuscript. Not a scholarly publication.</p>'],
                'keywords' => ['ru' => ['temporary']],
            ]),
            $journal
        );
        $publication = Repo::submission()->get($submissionId)->getCurrentPublication();
        $id = Repo::author()->add(Repo::author()->newDataObject([
            'publicationId' => $publication->getId(),
            'givenName' => ['ru' => 'Temporary'],
            'familyName' => ['ru' => 'Deadline'],
            'email' => Repo::user()->get($authorId)->getEmail(),
            'country' => 'KZ',
            'userGroupId' => $author[2],
            'includeInBrowse' => true,
            'seq' => 0,
        ]));
        Repo::publication()->edit($publication, ['primaryContactId' => $id]);
        Repo::stageAssignment()->build($submissionId, $author[2], $authorId, false, true);
        $this->addFile($submissionId, $authorId, SubmissionFile::SUBMISSION_FILE_SUBMISSION);
        Repo::submission()->submit(Repo::submission()->get($submissionId), $journal);
        // Our editor decides, whoever else the section assigns automatically.
        DB::table('stage_assignments')->where('submission_id', $submissionId)->where('user_id', '!=', $authorId)->delete();
        Repo::stageAssignment()->build($submissionId, $editorGroupId, $editorId, false, true);
        return $submissionId;
    }

    /** Last message to the author on the submission: title. */
    private function lastMessage(int $submissionId, int $authorId): ?string
    {
        return DB::table('queries as q')
            ->join('notes as n', 'n.assoc_id', '=', 'q.query_id')
            ->join('query_participants as p', 'p.query_id', '=', 'q.query_id')
            ->where('n.assoc_type', Application::ASSOC_TYPE_QUERY)
            ->where('q.assoc_id', $submissionId)
            ->where('p.user_id', $authorId)
            ->orderByDesc('n.note_id')
            ->value('n.title');
    }

    private function checkJournal(string $path, string $token): void
    {
        $journal = DAORegistry::getDAO('JournalDAO')->getByPath($path);
        $this->require($journal && $journal->getData('enabled'), "Journal {$path} is unavailable");
        $this->router->cliContext = $journal;
        $contextId = (int) $journal->getId();
        PluginRegistry::loadCategory('generic', true, $contextId);
        $plugin = PluginRegistry::getPlugin('generic', 'vestnikrulesplugin');
        $this->require((bool) $plugin, "vestnikRules is not enabled in {$path}");
        $deadlines = new RevisionDeadlines($plugin);

        $authorName = $this->name('author', $path, $token);
        $editorName = $this->name('editor', $path, $token);
        $authorId = $this->createUser($authorName, null, 'DeadlineAuthor' . $token);
        $editorId = $this->createUser($editorName, null, 'DeadlineEditor' . $token);
        $author = $this->assignRole($authorName, $path, 'Author');
        $editor = $this->assignRole($editorName, $path, 'Journal editor');
        $reviewers = [];
        foreach ([1, 2] as $n) {
            $name = $this->name("rev{$n}", $path, $token);
            $reviewers[] = $this->createUser($name, null, 'DeadlineReviewer' . $token);
            $this->assignRole($name, $path, 'Reviewer');
        }
        $make = fn (string $label) => $this->submission($journal, $author, $authorId, "Deadline {$label} {$token}", $editor[2], $editorId);
        $run = fn (DateTimeImmutable $now, array $ids) => $deadlines->run($now, [$contextId], $ids);
        $ours = fn (array $ids) => array_intersect_key($deadlines->running($contextId), array_flip($ids));

        // 1. Failed plagiarism check: deadline, reply stops it.
        $failed = $make('failed');
        $replied = $make('replied');
        $passed = $make('passed');
        $ids = [$failed, $replied, $passed];
        foreach ([$failed, $replied] as $id) {
            $this->setOriginality($id, $editorId, 'failed', 52);
        }
        $this->setOriginality($passed, $editorId, 'passed', 88);
        $start = new DateTimeImmutable(Repo::submission()->get($failed)->getData('vestnikOriginalityDate'));
        $queryId = DB::table('queries')->where('assoc_id', $replied)->orderByDesc('query_id')->value('query_id');
        DB::table('notes')->insert([
            'assoc_type' => Application::ASSOC_TYPE_QUERY,
            'assoc_id' => $queryId,
            'user_id' => $authorId,
            'date_created' => $start->modify('+1 minute')->format('Y-m-d H:i:s'),
            'date_modified' => $start->modify('+1 minute')->format('Y-m-d H:i:s'),
            'title' => '',
            'contents' => '<p>Corrected version attached.</p>',
        ]);
        $running = $ours($ids);
        $this->require(array_keys($running) === [$failed], "Running deadlines in {$path}: " . json_encode(array_keys($running)));
        $deadline = $running[$failed]['deadline'];
        $this->require($deadline == RevisionDeadlines::deadline($start), "Wrong deadline in {$path}");
        $failMessage = $this->lastMessage($failed, $authorId);

        $this->require(!$run($deadline->modify('-1 day')->setTime(12, 0), $ids)['reminded'], "Reminder came early in {$path}");
        $done = $run($deadline->setTime(9, 0), $ids);
        $this->require($done['reminded'] === [$failed] && !$done['declined'] && !$done['errors'],
            "Reminder on the last day failed in {$path}: " . json_encode($done));
        $this->require($this->lastMessage($failed, $authorId) !== $failMessage, "No reminder message in {$path}");
        $done = $run($deadline->setTime(15, 0), $ids);
        $this->require(!$done['reminded'] && !$done['declined'], "Reminder repeated in {$path}: " . json_encode($done));

        $done = $run($deadline->modify('+1 day')->setTime(0, 30), $ids);
        $this->require($done['declined'] === [$failed] && !$done['errors'], "Overdue submission not declined in {$path}: " . json_encode($done));
        $submission = Repo::submission()->get($failed);
        $this->require((int) $submission->getData('status') === Submission::STATUS_DECLINED, "Status is not declined in {$path}");
        $decision = DB::table('edit_decisions')->where('submission_id', $failed)->orderByDesc('edit_decision_id')->first();
        $this->require($decision && (int) $decision->decision === Decision::INITIAL_DECLINE && (int) $decision->editor_id === $editorId,
            "Initial decline not recorded by the assigned editor in {$path}");
        $declined = __('plugins.generic.vestnikRules.deadline.declined.originality.subject', ['title' => "Deadline failed {$token}"], 'ru');
        $this->require($this->lastMessage($failed, $authorId) === $declined, "Author not told about the decline in {$path}");
        $done = $run($deadline->modify('+2 day'), $ids);
        $this->require(!$done['declined'], "Declined twice in {$path}");
        foreach ([$replied, $passed] as $id) {
            $this->require((int) Repo::submission()->get($id)->getData('status') === Submission::STATUS_QUEUED,
                "Submission {$id} without a running deadline was declined in {$path}");
        }

        // 2. Revisions after review: deadline, uploaded revision stops it.
        $form = DAORegistry::getDAO('ReviewFormDAO')->getByAssocId(Application::getContextAssocType(), $contextId)->toArray()[0];
        $roundDao = DAORegistry::getDAO('ReviewRoundDAO');
        $late = $make('late');
        $onTime = $make('ontime');
        $ids = [$late, $onTime];
        $rounds = [];
        foreach ($ids as $id) {
            $this->setOriginality($id, $editorId, 'passed', 90);
            $this->decide($id, $editorId, Decision::EXTERNAL_REVIEW);
            $round = $roundDao->getReviewRound($id, WORKFLOW_STAGE_ID_EXTERNAL_REVIEW, 1);
            foreach ($reviewers as $reviewerId) {
                $this->submitReview($id, $round->getId(), $reviewerId, $editorId, $form->getId(),
                    ReviewAssignment::SUBMISSION_REVIEWER_RECOMMENDATION_PENDING_REVISIONS);
            }
            $this->decide($id, $editorId, Decision::PENDING_REVISIONS, $round->getId());
            $rounds[$id] = $round->getId();
        }
        sleep(1); // file created_at must be later than the decision's second-precision date
        $this->addFile($onTime, $authorId, SubmissionFile::SUBMISSION_FILE_REVIEW_REVISION, $rounds[$onTime]);
        $running = $ours($ids);
        $this->require(array_keys($running) === [$late] && $running[$late]['kind'] === RevisionDeadlines::KIND_REVISIONS,
            "Running revision deadlines in {$path}: " . json_encode(array_keys($running)));
        $done = $run($running[$late]['deadline']->modify('+1 day')->setTime(8, 0), $ids);
        $this->require($done['declined'] === [$late] && !$done['errors'], "Late revision not declined in {$path}: " . json_encode($done));
        $decision = DB::table('edit_decisions')->where('submission_id', $late)->orderByDesc('edit_decision_id')->first();
        $this->require((int) $decision->decision === Decision::DECLINE && (int) $decision->review_round_id === $rounds[$late],
            "Decline after review not recorded in {$path}");
        $this->require((int) Repo::submission()->get($onTime)->getData('status') === Submission::STATUS_QUEUED,
            "Submission with an uploaded revision was declined in {$path}");

        echo "{$path}: plagiarism and revision deadlines, reminder, auto-decline OK\n";
    }

    public function execute()
    {
        $this->require(Config::getVar('email', 'smtp_server') === 'mail', 'Mailpit SMTP is required');
        $paths = ['tfm', 'nat', 'pp', 'sh', 'el'];
        $target = $this->argv[0] ?? 'tfm';
        $this->roles = new EditorialRoles();
        $this->router = new DeadlineCheckRouter();
        $this->router->setApplication(Application::get());
        Application::get()->getRequest()->setRouter($this->router);
        if ($target === '--cleanup') {
            $token = $this->argv[1] ?? '';
            $this->require((bool) preg_match('/^[a-f0-9]{6}$/', $token), 'Expected six-character test token');
            $this->cleanup($token);
            return;
        }
        $this->require($target === 'all' || in_array($target, $paths, true), 'Unknown journal path');
        $token = bin2hex(random_bytes(3));
        echo "Temporary run token: {$token}\n";
        $this->checkCalendar();
        $this->pdfPath = tempnam(sys_get_temp_dir(), 'deadline-');
        $pdf = new \Mpdf\Mpdf(['tempDir' => sys_get_temp_dir(), 'default_font' => 'dejavusans']);
        $pdf->WriteHTML('<h1>Temporary deadline check</h1><p>Local test only.</p>');
        $pdf->Output($this->pdfPath, \Mpdf\Output\Destination::FILE);
        $failure = null;
        try {
            foreach ($target === 'all' ? $paths : [$target] as $path) {
                $this->checkJournal($path, $token);
            }
        } catch (Throwable $error) {
            $failure = $error;
            fwrite(STDERR, 'Scenario failed: ' . $error->getMessage() . PHP_EOL);
        } finally {
            $this->cleanup($token);
            @unlink($this->pdfPath);
        }
        if ($failure) {
            throw $failure;
        }
    }

    private function cleanup(string $token): void
    {
        $users = DB::table('users')->where('username', 'like', 'deadlineqa\_%')->get()
            ->filter(fn ($user) => str_ends_with($user->username, '_' . $token));
        $authorIds = $users->filter(fn ($user) => str_starts_with($user->username, 'deadlineqa_author_'))->pluck('user_id')->all();
        foreach (DB::table('stage_assignments')->whereIn('user_id', $authorIds)->distinct()->pluck('submission_id') as $id) {
            if ($submission = Repo::submission()->get($id)) {
                $this->router->cliContext = DAORegistry::getDAO('JournalDAO')->getById($submission->getData('contextId'));
                Repo::submission()->delete($submission);
            }
        }
        $userIds = $users->pluck('user_id')->all();
        DB::table('subeditor_submission_group')->whereIn('user_id', $userIds)->delete();
        foreach ($userIds as $id) {
            if ($user = Repo::user()->get($id)) {
                Repo::user()->delete($user);
            }
        }
        echo "Temporary deadline data for {$token} removed\n";
    }
}

(new TestRevisionDeadlinesTool($argv ?? []))->execute();
