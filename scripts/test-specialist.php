<?php
/**
 * Local check of the specialist page (vestnikRules, SpecialistHandler).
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
use PKP\core\PKPRequest;
use PKP\db\DAORegistry;
use PKP\decision\Decision;
use PKP\plugins\PluginRegistry;
use PKP\submission\reviewAssignment\ReviewAssignment;
use PKP\submissionFile\SubmissionFile;

class SpecialistCheckRouter extends PageRouter
{
    public ?Context $cliContext = null;

    public function getContext(PKPRequest $request, bool $forceReload = false): ?Context
    {
        return $this->cliContext;
    }
}

class TestSpecialistTool extends CommandLineTool
{
    use WorkflowFixtures;

    private const BASE = 'http://localhost';

    private array $userIds = [];
    private ?string $pdfPath = null;
    private SpecialistCheckRouter $router;
    private EditorialRoles $roles;

    private function name(string $role, string $token): string
    {
        return "specqa_{$role}_{$token}";
    }

    /** Submission accepted by the secretary: in the editing stage. */
    private function acceptedSubmission(Context $journal, array $people, string $title): int
    {
        $this->router->cliContext = $journal;
        $sectionId = Repo::section()->getCollector()->filterByContextIds([$journal->getId()])->getMany()
            ->first(fn ($section) => !$section->getData('isInactive'))->getId();
        $id = Repo::submission()->add(
            Repo::submission()->newDataObject([
                'contextId' => $journal->getId(),
                'submitterId' => $people['author'],
                'stageId' => WORKFLOW_STAGE_ID_SUBMISSION,
                'submissionProgress' => 1,
                'locale' => 'ru',
            ]),
            Repo::publication()->newDataObject([
                'sectionId' => $sectionId,
                'title' => ['ru' => $title],
                'abstract' => ['ru' => "<p>Abstract of {$title}. Temporary local manuscript.</p>"],
                'keywords' => ['ru' => ['temporary']],
            ]),
            $journal
        );
        $publication = Repo::submission()->get($id)->getCurrentPublication();
        $contributor = Repo::author()->add(Repo::author()->newDataObject([
            'publicationId' => $publication->getId(),
            'givenName' => ['ru' => 'Temporary'],
            'familyName' => ['ru' => 'Specialist'],
            'email' => Repo::user()->get($people['author'])->getEmail(),
            'country' => 'KZ',
            'userGroupId' => $people['groups'][$journal->getPath()]['author'],
            'includeInBrowse' => true,
            'seq' => 0,
        ]));
        Repo::publication()->edit($publication, ['primaryContactId' => $contributor]);
        Repo::stageAssignment()->build($id, $people['groups'][$journal->getPath()]['author'], $people['author'], false, true);
        $this->addFile($id, $people['author'], SubmissionFile::SUBMISSION_FILE_SUBMISSION);
        Repo::submission()->submit(Repo::submission()->get($id), $journal);
        DB::table('stage_assignments')->where('submission_id', $id)->where('user_id', '!=', $people['author'])->delete();
        Repo::stageAssignment()->build($id, $people['groups'][$journal->getPath()]['secretary'], $people['secretary'], false, true);

        $this->setOriginality($id, $people['secretary'], 'passed', 90);
        $this->decide($id, $people['secretary'], Decision::EXTERNAL_REVIEW);
        $round = DAORegistry::getDAO('ReviewRoundDAO')->getReviewRound($id, WORKFLOW_STAGE_ID_EXTERNAL_REVIEW, 1);
        $form = DAORegistry::getDAO('ReviewFormDAO')->getByAssocId(Application::getContextAssocType(), $journal->getId())->toArray()[0];
        foreach ($people['reviewers'] as $reviewerId) {
            $this->submitReview($id, $round->getId(), $reviewerId, $people['secretary'], $form->getId(),
                ReviewAssignment::SUBMISSION_REVIEWER_RECOMMENDATION_ACCEPT);
        }
        $this->decide($id, $people['secretary'], Decision::ACCEPT, $round->getId());
        $this->require((int) Repo::submission()->get($id)->getData('stageId') === WORKFLOW_STAGE_ID_EDITING, "Submission {$id} not in editing");
        return $id;
    }

    private function stage(int $id): int
    {
        return (int) Repo::submission()->get($id)->getData('stageId');
    }

    private function scenario(string $token): void
    {
        $journals = [];
        foreach (['tfm', 'nat'] as $path) {
            $journals[$path] = DAORegistry::getDAO('JournalDAO')->getByPath($path);
            $this->require((bool) $journals[$path], "Journal {$path} is unavailable");
            PluginRegistry::loadCategory('generic', true, $journals[$path]->getId());
        }
        $this->router->cliContext = $journals['tfm'];
        $password = bin2hex(random_bytes(16));
        $people = ['reviewers' => [], 'groups' => []];
        foreach (['author', 'secretary', 'specialist', 'limited'] as $role) {
            $people[$role] = $this->createUser($this->name($role, $token), $password, 'Specqa' . ucfirst($role) . $token);
        }
        foreach ([1, 2] as $n) {
            $name = $this->name("rev{$n}", $token);
            $people['reviewers'][] = $this->createUser($name, $password, 'SpecqaReviewer' . $token);
        }
        foreach ($journals as $path => $journal) {
            $people['groups'][$path]['author'] = $this->assignRole($this->name('author', $token), $path, 'Author')[2];
            $people['groups'][$path]['secretary'] = $this->assignRole($this->name('secretary', $token), $path, 'Section editor')[2];
            $this->assignRole($this->name('specialist', $token), $path, 'Journal editor');
            foreach ([1, 2] as $n) {
                $this->assignRole($this->name("rev{$n}", $token), $path, 'Reviewer');
            }
        }
        $this->assignRole($this->name('limited', $token), 'tfm', 'Journal editor');

        $accept = $this->acceptedSubmission($journals['tfm'], $people, "Specialist accept {$token}");
        $reject = $this->acceptedSubmission($journals['tfm'], $people, "Specialist reject {$token}");
        $other = $this->acceptedSubmission($journals['nat'], $people, "Specialist nat {$token}");
        $this->router->cliContext = $journals['nat'];
        $natIssue = Repo::issue()->newDataObject();
        $natIssue->setJournalId($journals['nat']->getId());
        $natIssue->setVolume(98);
        $natIssue->setNumber('QA-' . $token);
        $natIssue->setYear(2099);
        $natIssue->setShowVolume(true);
        $natIssue->setShowNumber(true);
        $natIssue->setShowYear(true);
        $natIssue->setPublished(false);
        $natIssue->setAccessStatus(Issue::ISSUE_ACCESS_OPEN);
        $natIssueId = Repo::issue()->add($natIssue);
        $this->router->cliContext = $journals['tfm'];

        // Access: non-specialists cannot open the page or invoke either action by POST.
        foreach (['author', 'secretary', 'rev1'] as $role) {
            $browser = new PermissionBrowser(self::BASE);
            $browser->login('tfm', $this->name($role, $token), $password);
            [$status] = $browser->get(self::BASE . '/tfm/ru/specialist');
            $this->require($status !== 200, "{$role} opened the specialist page");
            foreach (['accept' => ['submissionId' => $accept, 'issueId' => 0, 'volume' => 99,
                'number' => 'QA-' . $token, 'year' => 2099],
                'reject' => ['submissionId' => $reject, 'reason' => 'Unauthorized']] as $op => $fields) {
                [$status, , $location] = $browser->post(self::BASE . "/tfm/ru/specialist/{$op}",
                    $fields + ['csrfToken' => $browser->csrfToken()]);
                $this->require($status !== 200 && !str_contains($location, 'accepted=') && !str_contains($location, 'returned='),
                    "{$role} invoked specialist {$op}");
                $this->require($this->stage($accept) === WORKFLOW_STAGE_ID_EDITING
                    && $this->stage($reject) === WORKFLOW_STAGE_ID_EDITING,
                    "{$role} changed a specialist submission");
            }
        }

        // A journal editor may act only in journals where that role was assigned.
        $limited = new PermissionBrowser(self::BASE);
        $limited->login('tfm', $this->name('limited', $token), $password);
        [$status, $limitedHtml] = $limited->get(self::BASE . '/tfm/ru/specialist');
        $this->require($status === 200 && str_contains($limitedHtml, "vestnik-specialist-{$accept}")
            && !str_contains($limitedHtml, "vestnik-specialist-{$other}"),
            'Journal-limited specialist sees another series');
        foreach (['accept' => ['submissionId' => $other, 'issueId' => $natIssueId],
            'reject' => ['submissionId' => $other, 'reason' => 'Wrong journal']] as $op => $fields) {
            [, , $location] = $limited->post(self::BASE . "/tfm/ru/specialist/{$op}",
                $fields + ['csrfToken' => $limited->csrfToken()]);
            $this->require(str_contains($location, 'error=submission')
                && $this->stage($other) === WORKFLOW_STAGE_ID_EDITING,
                "Journal-limited specialist invoked {$op} in another series");
        }

        $browser = new PermissionBrowser(self::BASE);
        $browser->login('tfm', $this->name('specialist', $token), $password);
        $listUrl = self::BASE . '/tfm/ru/specialist';
        [$status, $html] = $browser->get($listUrl);
        $this->require($status === 200, "Specialist page HTTP {$status}");
        foreach ([$accept, $reject, $other] as $id) {
            $this->require(str_contains($html, "vestnik-specialist-{$id}"), "Article {$id} missing on the specialist page");
        }
        foreach ($journals as $journal) {
            $this->require(str_contains($html, htmlspecialchars($journal->getLocalizedName('ru'), ENT_QUOTES)),
                'Series heading missing: ' . $journal->getPath());
        }
        // The nearest series heading above each article is its own journal.
        $seriesOf = function (int $id) use ($html): string {
            $before = substr($html, 0, (int) strpos($html, "vestnik-specialist-{$id}"));
            $start = (int) strrpos($before, '<h2>');
            return substr($before, $start, (int) strpos($before, '</h2>', $start) - $start);
        };
        foreach ([$accept => 'tfm', $reject => 'tfm', $other => 'nat'] as $id => $path) {
            $this->require(str_contains($seriesOf($id), htmlspecialchars($journals[$path]->getLocalizedName('ru'), ENT_QUOTES)),
                "Article {$id} is not under its series {$path}");
        }
        $section = Repo::section()->get((int) Repo::submission()->get($accept)->getCurrentPublication()->getData('sectionId'));
        $this->require(str_contains($html, htmlspecialchars($section->getLocalizedTitle(), ENT_QUOTES)), 'Section heading missing');
        $this->require(str_contains($html, "Abstract of Specialist accept {$token}"), 'Abstract missing');

        // Download.
        $this->require(preg_match('~id="vestnik-specialist-' . $accept . '".*?href="([^"]*download-?[Ff]ile[^"]*)"~s', $html, $link) === 1, 'No download link');
        [$status, $pdf] = $browser->get(html_entity_decode($link[1], ENT_QUOTES));
        $this->require($status === 200 && str_starts_with($pdf, '%PDF-'), "Download failed: HTTP {$status} " . $link[1] . ' ' . substr($pdf, 0, 200));

        $this->require(preg_match('/name="csrfToken" value="([^"]+)"/', $html, $csrf) === 1, 'No CSRF token');
        $post = fn (string $op, array $fields) => $browser->post(self::BASE . "/tfm/ru/specialist/{$op}", $fields + ['csrfToken' => $csrf[1]]);

        // Accept: issue required, wrong journal's issue refused, then a new issue.
        [, , $location] = $post('accept', ['submissionId' => $accept, 'issueId' => 0, 'volume' => '', 'number' => '', 'year' => 2099]);
        $this->require(str_contains($location, 'error=issue') && $this->stage($accept) === WORKFLOW_STAGE_ID_EDITING, 'Accepted without an issue');
        [, , $location] = $post('accept', ['submissionId' => $accept, 'issueId' => $natIssueId]);
        $this->require(str_contains($location, 'error=issue') && $this->stage($accept) === WORKFLOW_STAGE_ID_EDITING, 'Accepted into another journal\'s issue');
        [, , $location] = $post('accept', ['submissionId' => $accept, 'issueId' => 0, 'volume' => 99, 'number' => 'QA-' . $token, 'year' => 2099, 'csrfToken' => 'wrong']);
        $this->require(str_contains($location, 'error=submission') && $this->stage($accept) === WORKFLOW_STAGE_ID_EDITING, 'Accepted without CSRF');
        [, , $location] = $post('accept', ['submissionId' => $accept, 'issueId' => 0, 'volume' => 99, 'number' => 'QA-' . $token, 'year' => 2099]);
        $this->require(str_contains($location, "accepted={$accept}") && $this->stage($accept) === WORKFLOW_STAGE_ID_PRODUCTION,
            "Accept failed: {$location}");
        $issueId = (int) Repo::submission()->get($accept)->getCurrentPublication()->getData('issueId');
        $issue = Repo::issue()->get($issueId);
        $this->require($issue && (int) $issue->getVolume() === 99 && $issue->getNumber() === 'QA-' . $token
            && (int) $issue->getYear() === 2099 && (int) $issue->getJournalId() === (int) $journals['tfm']->getId(), 'New issue not created right');
        $decision = DB::table('edit_decisions')->where('submission_id', $accept)->orderByDesc('edit_decision_id')->first();
        $this->require((int) $decision->decision === Decision::SEND_TO_PRODUCTION && (int) $decision->editor_id === $people['specialist'],
            'Accept not recorded as the specialist\'s decision');

        // Accept the other journal's article from this page, into its issue.
        [, , $location] = $post('accept', ['submissionId' => $other, 'issueId' => $natIssueId]);
        $this->require(str_contains($location, "accepted={$other}") && $this->stage($other) === WORKFLOW_STAGE_ID_PRODUCTION
            && (int) Repo::submission()->get($other)->getCurrentPublication()->getData('issueId') === $natIssueId, 'Cross-journal accept failed');

        // Reject: reason required, back to review, secretary told.
        [, , $location] = $post('reject', ['submissionId' => $reject, 'reason' => '  ']);
        $this->require(str_contains($location, 'error=reason') && $this->stage($reject) === WORKFLOW_STAGE_ID_EDITING, 'Rejected without a reason');
        [, , $location] = $post('reject', ['submissionId' => $reject, 'reason' => "Figures unreadable {$token}"]);
        $this->require(str_contains($location, "returned={$reject}") && $this->stage($reject) === WORKFLOW_STAGE_ID_EXTERNAL_REVIEW,
            "Reject failed: {$location}");
        $note = DB::table('queries as q')->join('notes as n', 'n.assoc_id', '=', 'q.query_id')
            ->where('n.assoc_type', Application::ASSOC_TYPE_QUERY)->where('q.assoc_id', $reject)
            ->orderByDesc('n.note_id')->first(['q.query_id', 'n.contents']);
        $this->require($note && str_contains($note->contents, "Figures unreadable {$token}"), 'Reason not in the discussion');
        $this->require(DB::table('query_participants')->where('query_id', $note->query_id)->where('user_id', $people['secretary'])->exists(),
            'Secretary is not in the discussion');
        [, , $location] = $post('reject', ['submissionId' => $reject, 'reason' => 'again']);
        $this->require(str_contains($location, 'error=submission'), 'Returned article could be rejected again');

        [$status, $html] = $browser->get($listUrl);
        $this->require(str_contains($html, htmlspecialchars(__('plugins.generic.vestnikRules.specialist.acceptedIn', ['issue' => $issue->getIssueIdentification()]), ENT_QUOTES)),
            'Accepted article does not show its issue');
        $this->require(!str_contains($html, "vestnik-specialist-{$reject}"), 'Returned article stays on the page');
        echo "specialist: access, series and sections, download, accept with issue, cross-journal, reject to secretary OK\n";
    }

    public function execute()
    {
        $this->require(Config::getVar('email', 'smtp_server') === 'mail', 'Mailpit SMTP is required');
        $this->roles = new EditorialRoles();
        $this->router = new SpecialistCheckRouter();
        $this->router->setApplication(Application::get());
        Application::get()->getRequest()->setRouter($this->router);
        if (($this->argv[0] ?? '') === '--cleanup') {
            $token = $this->argv[1] ?? '';
            $this->require((bool) preg_match('/^[a-f0-9]{6}$/', $token), 'Expected six-character test token');
            $this->cleanup($token);
            return;
        }
        $token = bin2hex(random_bytes(3));
        echo "Temporary run token: {$token}\n";
        $this->pdfPath = tempnam(sys_get_temp_dir(), 'spec-');
        $pdf = new \Mpdf\Mpdf(['tempDir' => sys_get_temp_dir(), 'default_font' => 'dejavusans']);
        $pdf->WriteHTML('<h1>Temporary specialist check</h1><p>Local test only.</p>');
        $pdf->Output($this->pdfPath, \Mpdf\Output\Destination::FILE);
        $failure = null;
        try {
            $this->scenario($token);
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
        $users = DB::table('users')->where('username', 'like', 'specqa\_%')->get()
            ->filter(fn ($user) => str_ends_with($user->username, '_' . $token));
        $authorIds = $users->filter(fn ($user) => str_starts_with($user->username, 'specqa_author_'))->pluck('user_id')->all();
        foreach (DB::table('stage_assignments')->whereIn('user_id', $authorIds)->distinct()->pluck('submission_id') as $id) {
            if ($submission = Repo::submission()->get($id)) {
                $this->router->cliContext = DAORegistry::getDAO('JournalDAO')->getById($submission->getData('contextId'));
                Repo::submission()->delete($submission);
            }
        }
        foreach (DB::table('issues')->where('number', 'QA-' . $token)->pluck('issue_id') as $id) {
            if ($issue = Repo::issue()->get($id)) {
                $this->router->cliContext = DAORegistry::getDAO('JournalDAO')->getById($issue->getJournalId());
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
        echo "Temporary specialist data for {$token} removed\n";
    }
}

(new TestSpecialistTool($argv ?? []))->execute();
