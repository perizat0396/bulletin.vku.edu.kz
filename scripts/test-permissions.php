<?php
/**
 * Local check of who can see and act on a submission at each workflow stage.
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
use PKP\submissionFile\SubmissionFile;
use PKP\submission\reviewAssignment\ReviewAssignment;

class PermissionCheckRouter extends PageRouter
{
    public ?Context $cliContext = null;

    public function getContext(PKPRequest $request, bool $forceReload = false): ?Context
    {
        return $this->cliContext;
    }
}

class TestPermissionsTool extends CommandLineTool
{
    use WorkflowFixtures;

    private const BASE = 'http://localhost';
    private const ROLES = ['author', 'other', 'editor', 'editor2', 'chief', 'rev1', 'rev2', 'rev3', 'revx'];

    private array $userIds = [];
    private ?string $pdfPath = null;
    private PermissionCheckRouter $router;
    private EditorialRoles $roles;
    /** @var array<string, PermissionBrowser> */
    private array $browsers = [];
    private array $csrfTokens = [];
    private array $ids = [];

    private function name(string $role, string $path, string $token): string
    {
        return "permqa_{$role}_{$path}_{$token}";
    }

    /**
     * What each role sees at one stage.
     */
    private function observe(string $path, int $submissionId, int $decision, ?int $roundId): array
    {
        $query = $roundId ? "?decision={$decision}&reviewRoundId={$roundId}" : "?decision={$decision}";
        $urls = [
            'api' => self::BASE . "/{$path}/api/v1/submissions/{$submissionId}",
            'files' => self::BASE . "/{$path}/api/v1/submissions/{$submissionId}/files?fileStages[]=" . SubmissionFile::SUBMISSION_FILE_REVIEW_FILE,
            'decide' => self::BASE . "/{$path}/ru/decision/record/{$submissionId}{$query}",
            'review' => self::BASE . "/{$path}/ru/reviewer/submission/{$submissionId}",
        ];
        $rows = [];
        foreach ($this->browsers as $role => $browser) {
            foreach ($urls as $probe => $url) {
                [$status, $body, $location] = $browser->get($url);
                $rows[$role][$probe] = $status;
                $rows[$role]['body'][$probe] = $status === 200 ? $body : '';
                $rows[$role]['location'][$probe] = $location;
            }
        }
        return $rows;
    }

    /**
     * Names a role must not see under double anonymous review: the author
     * sees no reviewer, a reviewer sees neither the author nor other reviewers.
     */
    private function leaks(string $role, array $row): array
    {
        $hidden = [];
        if ($role === 'author') {
            $hidden = ['PermqaRev', 'permqa_rev'];
        } elseif (str_starts_with($role, 'rev')) {
            $hidden = ['PermqaAuthor', 'permqa_author_'];
            foreach (['rev1', 'rev2', 'rev3'] as $other) {
                if ($other !== $role) {
                    $hidden[] = 'Permqa' . ucfirst($other);
                    $hidden[] = "permqa_{$other}_";
                }
            }
        }
        $found = [];
        foreach ($row['body'] as $probe => $body) {
            foreach ($hidden as $needle) {
                if ($body !== '' && stripos($body, $needle) !== false) {
                    $found[] = "{$probe}:{$needle}";
                }
            }
        }
        return array_values(array_unique($found));
    }

    private function report(string $stage, array $rows): void
    {
        echo "\n{$stage}\n";
        printf("  %-8s %5s %5s %6s %6s\n", '', 'api', 'files', 'decide', 'review');
        foreach ($rows as $role => $row) {
            printf("  %-8s %5d %5d %6d %6d  %s\n", $role, $row['api'], $row['files'], $row['decide'], $row['review'],
                implode(' ', $this->leaks($role, $row)));
        }
    }

    private function postDecision(string $path, string $role, int $submissionId, int $decision, ?int $roundId): array
    {
        $fields = ['csrfToken' => $this->csrfTokens[$role], 'decision' => $decision];
        if ($roundId) {
            $fields['reviewRoundId'] = $roundId;
        }
        return $this->browsers[$role]->post(
            self::BASE . "/{$path}/api/v1/submissions/{$submissionId}/decisions", $fields,
            ['X-CSRF-TOKEN: ' . $this->csrfTokens[$role]]
        );
    }

    private function checkDecisionWrite(string $path, int $submissionId, int $decision, ?int $roundId,
        bool $execute = true, string $actor = 'editor'): void
    {
        $stage = (int) Repo::submission()->get($submissionId)->getData('stageId');
        $count = DB::table('edit_decisions')->where('submission_id', $submissionId)->count();
        foreach (['author', 'other', 'editor2', 'rev1', 'revx'] as $role) {
            [$status, $body] = $this->postDecision($path, $role, $submissionId, $decision, $roundId);
            $this->require(in_array($status, [401, 403, 404], true),
                "{$role} decision {$decision} returned HTTP {$status} in {$path}: " . substr($body, 0, 250));
            $this->require(DB::table('edit_decisions')->where('submission_id', $submissionId)->count() === $count
                && (int) Repo::submission()->get($submissionId)->getData('stageId') === $stage,
                "{$role} changed the submission with decision {$decision} in {$path}");
        }
        if ($execute) {
            [$status, $body] = $this->postDecision($path, $actor, $submissionId, $decision, $roundId);
            $this->require($status === 200, "{$actor} decision {$decision} returned HTTP {$status} in {$path}: "
                . (json_decode($body, true)['error'] ?? substr($body, 0, 350)));
            $this->require(DB::table('edit_decisions')->where('submission_id', $submissionId)->count() === $count + 1,
                "{$actor} decision {$decision} was not recorded in {$path}");
        }
    }

    private function checkOriginalityWrite(string $path, int $submissionId): void
    {
        $url = self::BASE . "/{$path}/ru/originality/save";
        $notes = DB::table('queries')->where('assoc_id', $submissionId)->count();
        foreach (['author', 'other', 'editor2', 'rev1', 'revx'] as $role) {
            [$status, , $location] = $this->browsers[$role]->post($url, [
                'csrfToken' => $this->csrfTokens[$role],
                'submissionId' => $submissionId,
                'action' => 'record',
                'percent' => '90',
            ]);
            $this->require(!str_contains($location, "saved={$submissionId}")
                && Repo::submission()->get($submissionId)->getData('vestnikOriginalityStatus') === null
                && DB::table('queries')->where('assoc_id', $submissionId)->count() === $notes,
                "{$role} recorded originality in {$path} (HTTP {$status})");
        }
        [, , $location] = $this->browsers['editor']->post($url, [
            'csrfToken' => $this->csrfTokens['editor'],
            'submissionId' => $submissionId,
            'action' => 'record',
            'percent' => '90',
        ]);
        $this->require(str_contains($location, "saved={$submissionId}")
            && Repo::submission()->get($submissionId)->getData('vestnikOriginalityStatus') === 'passed',
            "Assigned editor could not record originality in {$path}");
    }

    private function transition(string $path, int $submissionId, int $decision, ?int $roundId = null,
        string $actor = 'editor'): void
    {
        if (in_array('--report', $this->argv, true)) {
            $this->decide($submissionId, $this->ids[$actor], $decision, $roundId);
            return;
        }
        $this->checkDecisionWrite($path, $submissionId, $decision, $roundId, true, $actor);
    }

    private function checkJournal(string $path, string $token): void
    {
        $journal = DAORegistry::getDAO('JournalDAO')->getByPath($path);
        $this->require($journal && $journal->getData('enabled'), "Journal {$path} is unavailable");
        $this->router->cliContext = $journal;
        $contextId = $journal->getId();

        $sections = [];
        foreach (Repo::section()->getCollector()->filterByContextIds([$contextId])->getMany() as $section) {
            if (!$section->getData('isInactive')) {
                $sections[$section->getLocalizedData('abbrev')] = $section->getId();
            }
        }
        $this->require(count($sections) >= 2, "Need two active sections in {$path}");
        $ownCode = array_key_first($sections);
        $otherCodes = array_slice(array_keys($sections), 1);

        $password = bin2hex(random_bytes(16));
        $prepared = [];
        $groups = [
            'author' => ['Author', []], 'other' => ['Author', []],
            'editor' => ['Section editor', [$ownCode]], 'editor2' => ['Section editor', $otherCodes],
            'chief' => ['Journal editor', []],
            'rev1' => ['Reviewer', []], 'rev2' => ['Reviewer', []], 'rev3' => ['Reviewer', []], 'revx' => ['Reviewer', []],
        ];
        foreach ($groups as $role => [$group, $codes]) {
            $name = $this->name($role, $path, $token);
            $this->ids[$role] = $this->createUser($name, $password, 'Permqa' . ucfirst($role) . $token);
            $prepared[$role] = $this->assignRole($name, $path, $group, $codes);
        }
        foreach (array_keys($groups) as $role) {
            $this->browsers[$role] = new PermissionBrowser(self::BASE);
            $this->browsers[$role]->login($path, $this->name($role, $path, $token), $password);
            $this->csrfTokens[$role] = $this->browsers[$role]->csrfToken();
        }

        $author = $prepared['author'];
        $submission = Repo::submission()->newDataObject([
            'contextId' => $contextId,
            'submitterId' => $this->ids['author'],
            'stageId' => WORKFLOW_STAGE_ID_SUBMISSION,
            'submissionProgress' => 1,
            'locale' => 'ru',
        ]);
        $publication = Repo::publication()->newDataObject([
            'sectionId' => $sections[$ownCode],
            'title' => ['ru' => "Temporary permission check {$path} {$token}"],
            'abstract' => ['ru' => '<p>Temporary local manuscript. Not a scholarly publication.</p>'],
        ]);
        $submissionId = Repo::submission()->add($submission, $publication, $journal);
        $publication = Repo::submission()->get($submissionId)->getCurrentPublication();
        $contributorId = Repo::author()->add(Repo::author()->newDataObject([
            'publicationId' => $publication->getId(),
            'givenName' => ['ru' => 'Temporary'],
            'familyName' => ['ru' => 'PermqaAuthor' . $token],
            'email' => $this->name('author', $path, $token) . '@vestnik.test',
            'country' => 'KZ',
            'userGroupId' => $author[2],
            'includeInBrowse' => true,
            'seq' => 0,
        ]));
        Repo::publication()->edit($publication, ['primaryContactId' => $contributorId]);
        Repo::stageAssignment()->build($submissionId, $author[2], $this->ids['author'], false, true);
        $this->addFile($submissionId, $this->ids['author'], SubmissionFile::SUBMISSION_FILE_SUBMISSION);
        Repo::submission()->submit(Repo::submission()->get($submissionId), $journal);
        $editorId = $this->ids['editor'];
        $form = DAORegistry::getDAO('ReviewFormDAO')->getByAssocId(Application::getContextAssocType(), $contextId)->toArray()[0];
        $roundDao = DAORegistry::getDAO('ReviewRoundDAO');

        $stages = [];
        $stages['1 submitted'] = $this->observe($path, $submissionId, Decision::EXTERNAL_REVIEW, null);

        // Правила журнала: на рецензирование только после антиплагиата.
        if (in_array('--report', $this->argv, true)) {
            $this->setOriginality($submissionId, $editorId, 'passed', 90);
        } else {
            $this->checkOriginalityWrite($path, $submissionId);
        }
        $this->transition($path, $submissionId, Decision::EXTERNAL_REVIEW);
        $round1 = $roundDao->getReviewRound($submissionId, WORKFLOW_STAGE_ID_EXTERNAL_REVIEW, 1);
        $this->addFile($submissionId, $this->ids['author'], SubmissionFile::SUBMISSION_FILE_REVIEW_FILE, $round1->getId());
        foreach (['rev1', 'rev2'] as $role) {
            $this->submitReview($submissionId, $round1->getId(), $this->ids[$role], $editorId, $form->getId(),
                ReviewAssignment::SUBMISSION_REVIEWER_RECOMMENDATION_PENDING_REVISIONS);
        }
        $stages['2 review round 1'] = $this->observe($path, $submissionId, Decision::PENDING_REVISIONS, $round1->getId());

        $this->transition($path, $submissionId, Decision::PENDING_REVISIONS, $round1->getId());
        sleep(1);
        $this->addFile($submissionId, $this->ids['author'], SubmissionFile::SUBMISSION_FILE_REVIEW_REVISION, $round1->getId());
        $roundDao->updateStatus($roundDao->getById($round1->getId()));
        $stages['3 revision uploaded'] = $this->observe($path, $submissionId, Decision::NEW_EXTERNAL_ROUND, $round1->getId());

        $this->transition($path, $submissionId, Decision::NEW_EXTERNAL_ROUND, $round1->getId());
        $round2 = $roundDao->getReviewRound($submissionId, WORKFLOW_STAGE_ID_EXTERNAL_REVIEW, 2);
        $this->require((bool) $round2, "Second review round not created in {$path}");
        $this->submitReview($submissionId, $round2->getId(), $this->ids['rev3'], $editorId, $form->getId(),
            ReviewAssignment::SUBMISSION_REVIEWER_RECOMMENDATION_ACCEPT);
        $stages['4 review round 2'] = $this->observe($path, $submissionId, Decision::ACCEPT, $round2->getId());

        // Правила журнала: в производство только с томом и номером.
        $issue = Repo::issue()->newDataObject();
        $issue->setJournalId($contextId);
        $issue->setVolume(99);
        $issue->setNumber('1');
        $issue->setYear(2099);
        $issue->setTitle('QA-' . $token, 'ru');
        $issue->setPublished(false);
        $issue->setAccessStatus(Issue::ISSUE_ACCESS_OPEN);
        Repo::publication()->edit(Repo::submission()->get($submissionId)->getCurrentPublication(), ['issueId' => Repo::issue()->add($issue)]);
        $this->transition($path, $submissionId, Decision::ACCEPT, $round2->getId(), 'chief');
        $stages['5 copyediting'] = $this->observe($path, $submissionId, Decision::SEND_TO_PRODUCTION, null);

        $this->transition($path, $submissionId, Decision::SEND_TO_PRODUCTION);
        $stages['6 production'] = $this->observe($path, $submissionId, Decision::BACK_FROM_PRODUCTION, null);
        if (!in_array('--report', $this->argv, true)) {
            $this->checkDecisionWrite($path, $submissionId, Decision::BACK_FROM_PRODUCTION, null, false);
        }

        if (in_array('--report', $this->argv, true)) {
            foreach ($stages as $stage => $rows) {
                $this->report("{$path}: {$stage}", $rows);
            }
            return;
        }
        $failures = [];
        foreach (array_values($stages) as $index => $rows) {
            $stage = array_keys($stages)[$index];
            foreach ($rows as $role => $row) {
                foreach ($this->expected($role, $index + 1) as $probe => $allowed) {
                    if (($row[$probe] === 200) !== $allowed) {
                        $failures[] = "{$stage}, {$role}, {$probe}: HTTP {$row[$probe]}, expected " . ($allowed ? 'access' : 'no access');
                    }
                }
                foreach ($this->leaks($role, $row) as $leak) {
                    $failures[] = "{$stage}, {$role} sees a hidden name ({$leak})";
                }
            }
        }
        // The leak check is meaningful only if the same response carries the names for editors.
        $editorView = $stages['2 review round 1']['editor']['body']['api'];
        foreach (['PermqaAuthor' . $token, 'PermqaRev1' . $token] as $needle) {
            if (!str_contains($editorView, $needle)) {
                $failures[] = "editor API response lacks {$needle}: anonymity check would be blind";
            }
        }
        $this->require(!$failures, "{$path}:\n  " . implode("\n  ", $failures));
        echo "{$path}: " . count($stages) . ' stages x ' . count(self::ROLES) . " roles OK, no hidden names exposed\n";
    }

    /**
     * Who may do what at stage 1-6 (submitted, review round 1, revision
     * uploaded, review round 2, copyediting, production).
     */
    private function expected(string $role, int $stage): array
    {
        $none = ['api' => false, 'files' => false, 'decide' => false, 'review' => false];
        return match ($role) {
            // Own submission without review files or reviewer identities.
            'author' => ['api' => true] + $none,
            // Editor of the submission's section and the journal editor.
            'editor', 'chief' => ['api' => true, 'files' => true, 'decide' => true, 'review' => false],
            // A reviewer gets access from the round they are invited to and keeps the own review afterwards.
            'rev1', 'rev2' => $stage >= 2 ? ['api' => true, 'review' => true] + $none : $none,
            'rev3' => $stage >= 4 ? ['api' => true, 'review' => true] + $none : $none,
            // Another author, an editor of other sections, an uninvited reviewer.
            default => $none,
        };
    }

    public function execute()
    {
        $this->require(Config::getVar('email', 'smtp_server') === 'mail', 'Mailpit SMTP is required');
        $paths = ['tfm', 'nat', 'pp', 'sh', 'el'];
        $target = $this->argv[0] ?? 'tfm';
        $this->roles = new EditorialRoles();
        $this->router = new PermissionCheckRouter();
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

        $this->pdfPath = tempnam(sys_get_temp_dir(), 'perm-');
        $pdf = new \Mpdf\Mpdf(['tempDir' => sys_get_temp_dir(), 'default_font' => 'dejavusans']);
        $pdf->WriteHTML('<h1>Temporary permission check</h1><p>Local test only.</p>');
        $pdf->Output($this->pdfPath, \Mpdf\Output\Destination::FILE);
        $failure = null;
        try {
            foreach ($target === 'all' ? $paths : [$target] as $path) {
                $this->browsers = [];
                $this->csrfTokens = [];
                $this->ids = [];
                $this->checkJournal($path, $token);
            }
        } catch (Throwable $error) {
            $failure = $error;
            fwrite(STDERR, 'Scenario failed: ' . $error->getMessage() . PHP_EOL);
        } finally {
            $this->browsers = [];
            $this->cleanup($token);
            @unlink($this->pdfPath);
        }
        if ($failure) {
            throw $failure;
        }
    }

    private function cleanup(string $token): void
    {
        $users = DB::table('users')->where('username', 'like', 'permqa\_%')->get()
            ->filter(fn ($user) => str_ends_with($user->username, '_' . $token));
        $authorIds = $users->filter(fn ($user) => str_starts_with($user->username, 'permqa_author_'))
            ->pluck('user_id')->all();
        foreach (DB::table('stage_assignments')->whereIn('user_id', $authorIds)->distinct()->pluck('submission_id') as $id) {
            if ($submission = Repo::submission()->get($id)) {
                $this->router->cliContext = DAORegistry::getDAO('JournalDAO')->getById($submission->getData('contextId'));
                Repo::submission()->delete($submission);
            }
        }
        foreach (DB::table('issue_settings')->where('setting_name', 'title')->where('setting_value', 'QA-' . $token)->pluck('issue_id') as $id) {
            if ($issue = Repo::issue()->get($id)) {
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
        echo "Temporary permission data for {$token} removed\n";
    }
}

(new TestPermissionsTool($argv ?? []))->execute();
