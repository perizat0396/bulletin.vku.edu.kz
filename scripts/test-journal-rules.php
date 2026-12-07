<?php
/**
 * Local check of the vestnikRules plugin.
 */
require(dirname(__FILE__) . '/bootstrap.php');
require(dirname(__FILE__) . '/editorial-roles.php');
require(dirname(__FILE__) . '/workflow-fixtures.php');

use APP\core\Application;
use APP\core\PageRouter;
use APP\facades\Repo;
use APP\issue\Issue;
use APP\plugins\generic\vestnikRules\RevisionDeadlines;
use Illuminate\Support\Facades\DB;
use PKP\cliTool\CommandLineTool;
use PKP\config\Config;
use PKP\context\Context;
use PKP\core\PKPRequest;
use PKP\db\DAORegistry;
use PKP\decision\Decision;
use PKP\plugins\PluginRegistry;
use PKP\submissionFile\SubmissionFile;

class RulesCheckRouter extends PageRouter
{
    public ?Context $cliContext = null;

    public function getContext(PKPRequest $request, bool $forceReload = false): ?Context
    {
        return $this->cliContext;
    }
}

class TestJournalRulesTool extends CommandLineTool
{
    use WorkflowFixtures;

    private const BASE = 'http://localhost';

    private array $userIds = [];
    private ?string $pdfPath = null;
    private RulesCheckRouter $router;
    private EditorialRoles $roles;

    private function name(string $role, string $path, string $token): string
    {
        return "rulesqa_{$role}_{$path}_{$token}";
    }

    /** Submission with the given contributor e-mail addresses. */
    private function submission(\PKP\context\Context $journal, array $author, int $submitterId, string $title, array $emails): int
    {
        $sectionId = Repo::section()->getCollector()->filterByContextIds([$journal->getId()])->getMany()
            ->first(fn ($section) => !$section->getData('isInactive'))->getId();
        $submissionId = Repo::submission()->add(
            Repo::submission()->newDataObject([
                'contextId' => $journal->getId(),
                'submitterId' => $submitterId,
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
        foreach ($emails as $seq => $email) {
            $id = Repo::author()->add(Repo::author()->newDataObject([
                'publicationId' => $publication->getId(),
                'givenName' => ['ru' => 'Temporary'],
                'familyName' => ['ru' => 'Rules ' . ($seq + 1)],
                'email' => $email,
                'country' => 'KZ',
                'userGroupId' => $author[2],
                'includeInBrowse' => true,
                'seq' => $seq,
            ]));
            if ($seq === 0) {
                Repo::publication()->edit($publication, ['primaryContactId' => $id]);
            }
        }
        Repo::stageAssignment()->build($submissionId, $author[2], $submitterId, false, true);
        $this->addFile($submissionId, $submitterId, SubmissionFile::SUBMISSION_FILE_SUBMISSION);
        return $submissionId;
    }

    private function issue(int $contextId, string $token, int $number): int
    {
        $issue = Repo::issue()->newDataObject();
        $issue->setJournalId($contextId);
        $issue->setVolume(99);
        $issue->setNumber((string) $number);
        $issue->setYear(2099);
        $issue->setTitle('QA-' . $token, 'ru');
        $issue->setShowVolume(true);
        $issue->setShowNumber(true);
        $issue->setShowYear(true);
        $issue->setPublished(false);
        $issue->setAccessStatus(Issue::ISSUE_ACCESS_OPEN);
        return Repo::issue()->add($issue);
    }

    private function warnings(int $submissionId): array
    {
        $submission = Repo::submission()->get($submissionId);
        return Repo::publication()->validatePublishWarnings($submission->getCurrentPublication(), $submission, ['ru', 'kk', 'en'], 'ru');
    }

    private function checkJournal(string $path, string $token): void
    {
        $journal = DAORegistry::getDAO('JournalDAO')->getByPath($path);
        $this->require($journal && $journal->getData('enabled'), "Journal {$path} is unavailable");
        $this->router->cliContext = $journal;
        $contextId = $journal->getId();
        PluginRegistry::loadCategory('generic', true, $contextId);
        $this->require((bool) PluginRegistry::getPlugin('generic', 'vestnikrulesplugin'), "vestnikRules is not enabled in {$path}");

        $password = bin2hex(random_bytes(16));
        $authorName = $this->name('author', $path, $token);
        $editorName = $this->name('editor', $path, $token);
        $authorId = $this->createUser($authorName, $password, 'RulesAuthor' . $token);
        $editorId = $this->createUser($editorName, $password, 'RulesEditor' . $token);
        $author = $this->assignRole($authorName, $path, 'Author');
        $this->assignRole($editorName, $path, 'Journal editor');
        $mail = fn (string $who) => "rulesqa_{$who}_{$path}_{$token}@vestnik.test";

        // 1. Six authors block submission, five do not.
        $tooMany = __('plugins.generic.vestnikRules.tooManyAuthors', ['max' => 5, 'count' => 6]);
        $six = $this->submission($journal, $author, $authorId, "Rules six {$token}",
            array_map(fn ($i) => $mail("a{$i}"), range(1, 6)));
        $errors = Repo::submission()->validateSubmit(Repo::submission()->get($six), $journal);
        $this->require(in_array($tooMany, $errors['contributors'] ?? [], true), "Six authors were not blocked in {$path}");
        $five = $this->submission($journal, $author, $authorId, "Rules five {$token}",
            array_map(fn ($i) => $mail("b{$i}"), range(1, 5)));
        $errors = Repo::submission()->validateSubmit(Repo::submission()->get($five), $journal);
        $prefix = explode('#', __('plugins.generic.vestnikRules.tooManyAuthors', ['max' => 5, 'count' => '#']))[0];
        $this->require(!array_filter($errors['contributors'] ?? [], fn ($e) => str_starts_with($e, $prefix)),
            "Five authors were blocked in {$path}");

        // 2. Shared author in the same issue and in the adjacent one.
        $first = $this->issue($contextId, $token, 1);
        $second = $this->issue($contextId, $token, 2);
        $third = $this->issue($contextId, $token, 3);
        // Issue 1: "shared" twice (e-mail case differs) and "other" once. Issue 2: "shared".
        // Issue 3: "other", two issues away from its first article.
        $inFirst = $this->submission($journal, $author, $authorId, "Rules first {$token}", [$mail('shared'), $mail('c1')]);
        $sameIssue = $this->submission($journal, $author, $authorId, "Rules same {$token}", [$mail('d1'), strtoupper($mail('shared'))]);
        $other = $this->submission($journal, $author, $authorId, "Rules other {$token}", [$mail('other')]);
        $nextIssue = $this->submission($journal, $author, $authorId, "Rules next {$token}", [$mail('shared')]);
        $farIssue = $this->submission($journal, $author, $authorId, "Rules far {$token}", [$mail('other')]);
        foreach ([$inFirst => $first, $sameIssue => $first, $other => $first, $nextIssue => $second, $farIssue => $third] as $id => $issueId) {
            Repo::publication()->edit(Repo::submission()->get($id)->getCurrentPublication(), ['issueId' => $issueId]);
        }

        $warnings = $this->warnings($sameIssue);
        $this->require(isset($warnings['vestnikSameIssue']), "Same-issue author not reported in {$path}");
        $warnings = $this->warnings($nextIssue);
        $this->require(isset($warnings['vestnikAdjacentIssue']) && !isset($warnings['vestnikSameIssue']),
            "Adjacent-issue author not reported in {$path}: " . json_encode(array_keys($warnings)));
        foreach ([$other, $farIssue] as $id) {
            $warnings = $this->warnings($id);
            $this->require(!isset($warnings['vestnikSameIssue']) && !isset($warnings['vestnikAdjacentIssue']),
                "Author reported without a conflict in {$path}: " . json_encode(array_keys($warnings)));
        }

        // 3. Plagiarism check page: only editors, status from the percent, errors.
        Repo::submission()->submit(Repo::submission()->get($five), $journal);
        $plugin = PluginRegistry::getPlugin('generic', 'vestnikrulesplugin');
        $browser = new PermissionBrowser(self::BASE);
        $browser->login($path, $authorName, $password);
        [$status] = $browser->get(self::BASE . "/{$path}/ru/originality");
        $this->require($status !== 200, "Author opened the plagiarism check page in {$path}");
        $browser = new PermissionBrowser(self::BASE);
        $browser->login($path, $editorName, $password);
        $listUrl = self::BASE . "/{$path}/ru/originality";
        [$status, $html] = $browser->get($listUrl);
        $this->require($status === 200 && str_contains($html, "vestnik-originality-{$five}")
            && !str_contains($html, "vestnik-originality-{$six}"),
            "Plagiarism check page does not list the submitted article only in {$path} (HTTP {$status})");
        $this->require(preg_match('/name="csrfToken" value="([^"]+)"/', $html, $match) === 1, "No CSRF token on the plagiarism page in {$path}");
        $save = fn (array $fields) => $browser->post(self::BASE . "/{$path}/ru/originality/save",
            $fields + ['csrfToken' => $match[1], 'submissionId' => $five]);
        $state = fn () => [Repo::submission()->get($five)->getData('vestnikOriginalityStatus'), Repo::submission()->get($five)->getData('vestnikOriginality')];

        [, , $location] = $save(['action' => 'record', 'percent' => 'abc']);
        $this->require(str_contains($location, 'error=percent') && $state()[0] === null, "Bad percent was accepted in {$path}");
        [, , $location] = $save(['action' => 'record', 'percent' => '50', 'csrfToken' => 'wrong']);
        $this->require($state()[0] === null, "Save without a valid CSRF token worked in {$path}");
        $save(['action' => 'start']);
        $this->require($state() === ['checking', null], "Check start not stored in {$path}: " . json_encode($state()));
        $save(['action' => 'record', 'percent' => '69,6']);
        $this->require($state() === ['passed', 70], "70% after rounding is not a pass in {$path}: " . json_encode($state()));
        [, , $location] = $save(['action' => 'record', 'percent' => '55', 'comment' => 'Too many matches']);
        $this->require($state() === ['failed', 55] && str_contains($location, "saved={$five}"), "Failed check not stored in {$path}: " . json_encode($state()));
        $note = DB::table('queries as q')->join('notes as n', 'n.assoc_id', '=', 'q.query_id')
            ->where('n.assoc_type', Application::ASSOC_TYPE_QUERY)->where('q.assoc_id', $five)
            ->orderByDesc('n.note_id')->first(['n.title', 'n.contents']);
        $this->require($note && str_contains($note->title, "Rules five {$token}") && str_contains($note->contents, '55%')
            && str_contains($note->contents, 'Too many matches'), "Author message for a failed check is wrong in {$path}");
        $this->require(DB::table('query_participants as p')->join('queries as q', 'q.query_id', '=', 'p.query_id')
            ->where('q.assoc_id', $five)->where('p.user_id', $authorId)->count() === 3,
            "Author does not see all plagiarism check messages in {$path}");
        [$status, $html] = $browser->get($listUrl);
        $failedLabel = __('plugins.generic.vestnikRules.originality.status.failed');
        $this->require(str_contains($html, htmlspecialchars($failedLabel) . ': 55%'), "List does not show the failed status in {$path}");
        $due = RevisionDeadlines::deadline(
            new DateTimeImmutable(Repo::submission()->get($five)->getData('vestnikOriginalityDate')))->format('d.m.Y');
        $this->require(str_contains($html, htmlspecialchars(__('plugins.generic.vestnikRules.originality.deadline', ['deadline' => $due]))),
            "List does not show the revision deadline in {$path}");

        // 4. Decision pages show the blocks before the form is filled.
        $notice = fn (int $decision, string $rule) => htmlspecialchars(
            $plugin->decisionBlocks($decision, Repo::submission()->get($five))[$rule] ?? 'missing rule', ENT_QUOTES);
        $page = fn (int $decision, ?int $roundId = null) => $browser->get(self::BASE . "/{$path}/ru/decision/record/{$five}?decision={$decision}"
            . ($roundId ? "&reviewRoundId={$roundId}" : ''));
        $blockText = $notice(Decision::EXTERNAL_REVIEW, 'originality');
        [$status, $html] = $page(Decision::EXTERNAL_REVIEW);
        $this->require($status === 200 && str_contains($html, $blockText), "Review form does not show the plagiarism block in {$path}");
        $this->require(isset($this->decisionErrors($five, $editorId, Decision::EXTERNAL_REVIEW)['decision']),
            "Review decision allowed after a failed check in {$path}");
        $save(['action' => 'record', 'percent' => '91']);
        [$status, $html] = $page(Decision::EXTERNAL_REVIEW);
        $this->require($status === 200 && !str_contains($html, 'vestnik_rules_block'), "Review form still blocked after a pass in {$path}");
        $this->decide($five, $editorId, Decision::EXTERNAL_REVIEW);
        [$status, $html] = $browser->get($listUrl);
        $this->require(!str_contains($html, "vestnik-originality-{$five}"), "Reviewed article stays on the plagiarism page in {$path}");

        $round = DAORegistry::getDAO('ReviewRoundDAO')->getReviewRound($five, WORKFLOW_STAGE_ID_EXTERNAL_REVIEW, 1);
        $issueText = htmlspecialchars(__('plugins.generic.vestnikRules.block.issue'), ENT_QUOTES);
        $reviewsText = $notice(Decision::ACCEPT, 'reviews');
        [$status, $html] = $page(Decision::ACCEPT, $round->getId());
        $this->require($status === 200 && !str_contains($html, $issueText) && str_contains($html, $reviewsText),
            "Accept form blocks are wrong in {$path} (HTTP {$status})");
        [$status, $html] = $page(Decision::PENDING_REVISIONS, $round->getId());
        $this->require($status === 200 && str_contains($html, $notice(Decision::PENDING_REVISIONS, 'reviews')),
            "Revisions form blocks are wrong in {$path}");
        [$status, $html] = $page(Decision::DECLINE, $round->getId());
        $this->require($status === 200 && !str_contains($html, 'vestnik_rules_block'), "Decline form is blocked in {$path}");
        $errors = $this->decisionErrors($five, $editorId, Decision::ACCEPT, $round->getId());
        $this->require(in_array(html_entity_decode($reviewsText, ENT_QUOTES), $errors['decision'] ?? [], true),
            "Accept with no reviews passed validation in {$path}");
        // Production needs volume and number; the rule does not depend on the stage.
        $this->require(isset($plugin->decisionBlocks(Decision::SEND_TO_PRODUCTION, Repo::submission()->get($five))['issue']),
            "Production without an issue is not blocked in {$path}");
        Repo::publication()->edit(Repo::submission()->get($five)->getCurrentPublication(), ['issueId' => $third]);
        $this->require(!isset($plugin->decisionBlocks(Decision::SEND_TO_PRODUCTION, Repo::submission()->get($five))['issue']),
            "Production with an issue is still blocked in {$path}");

        echo "{$path}: author limit, issue warnings, plagiarism check page, decision blocks OK\n";
    }

    public function execute()
    {
        $this->require(Config::getVar('email', 'smtp_server') === 'mail', 'Mailpit SMTP is required');
        $paths = ['tfm', 'nat', 'pp', 'sh', 'el'];
        $target = $this->argv[0] ?? 'tfm';
        $this->roles = new EditorialRoles();
        $this->router = new RulesCheckRouter();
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
        $this->pdfPath = tempnam(sys_get_temp_dir(), 'rules-');
        $pdf = new \Mpdf\Mpdf(['tempDir' => sys_get_temp_dir(), 'default_font' => 'dejavusans']);
        $pdf->WriteHTML('<h1>Temporary rules check</h1><p>Local test only.</p>');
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
        $users = DB::table('users')->where('username', 'like', 'rulesqa\_%')->get()
            ->filter(fn ($user) => str_ends_with($user->username, '_' . $token));
        $authorIds = $users->filter(fn ($user) => str_starts_with($user->username, 'rulesqa_author_'))->pluck('user_id')->all();
        foreach (DB::table('stage_assignments')->whereIn('user_id', $authorIds)->distinct()->pluck('submission_id') as $id) {
            if ($submission = Repo::submission()->get($id)) {
                $this->router->cliContext = DAORegistry::getDAO('JournalDAO')->getById($submission->getData('contextId'));
                Repo::submission()->delete($submission);
            }
        }
        foreach (DB::table('issue_settings')->where('setting_name', 'title')->where('setting_value', 'QA-' . $token)->pluck('issue_id') as $id) {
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
        echo "Temporary rules data for {$token} removed\n";
    }
}

(new TestJournalRulesTool($argv ?? []))->execute();
