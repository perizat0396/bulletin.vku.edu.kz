<?php
/**
 * Рабочие экраны редакционного пути на одном языке (по умолчанию kk): нет ли
 * непереведённых строк (OJS показывает их как ##ключ##, на английский не
 * откатывается).
 *
 *   python scripts/run-php-test.py test-locale-screens.php [tfm|nat|pp|sh|el] [--locale=kk|ru|en] [--list]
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
use PKP\context\Context;
use PKP\core\PKPRequest;
use PKP\db\DAORegistry;
use PKP\decision\Decision;
use PKP\submissionFile\SubmissionFile;
use PKP\submission\reviewAssignment\ReviewAssignment;

class KkScreensRouter extends PageRouter
{
    public ?Context $cliContext = null;

    public function getContext(PKPRequest $request, bool $forceReload = false): ?Context
    {
        return $this->cliContext;
    }
}

class TestKkScreensTool extends CommandLineTool
{
    use WorkflowFixtures;

    private const BASE = 'http://localhost';
    /** Не открываем: выход, удаление, выгрузки. */
    private const SKIP = '~signOut|logout|delete|remove|download|export|\.csv|\.xml|\.pdf|unassign|cancel|gateway|oai|api/v1|\$\$\$call\$\$\$/[^"]*/(delete|remove)~i';

    private array $userIds = [];
    private ?string $pdfPath = null;
    private KkScreensRouter $router;
    private EditorialRoles $roles;
    private array $ids = [];
    /** @var array<string, PermissionBrowser> */
    private array $browsers = [];
    /** ключ => [адреса] */
    private array $missing = [];
    private int $pages = 0;
    /** Язык проверки: kk, ru или en. */
    private string $lang = 'kk';

    private function name(string $role, string $token): string
    {
        return "kkqa_{$role}_{$token}";
    }

    /** Открыть адрес и всё, на что он ссылается внутри серии (один шаг). */
    private function crawl(string $role, string $path, array $urls): void
    {
        $browser = $this->browsers[$role];
        $seen = [];
        $queue = array_map(fn ($u) => [$u, 0], $urls);
        while ($queue) {
            [$url, $depth] = array_shift($queue);
            if (isset($seen[$url]) || count($seen) > 60) {
                continue;
            }
            $seen[$url] = true;
            [$status, $body, $location] = $browser->get($url);
            $this->pages++;
            if ($status >= 300 && $status < 400 && $location && str_starts_with($location, self::BASE . "/{$path}/{$this->lang}/")) {
                $queue[] = [$location, $depth];
                continue;
            }
            if ($status !== 200) {
                continue;
            }
            if (preg_match_all('/##([A-Za-z0-9_.\-]+)##/', $body, $matches)) {
                foreach (array_unique($matches[1]) as $key) {
                    $this->missing[$key][] = "{$role}: " . str_replace(self::BASE, '', $url);
                }
            }
            if ($depth >= 1) {
                continue;
            }
            $html = str_replace(['\\/', '&amp;'], ['/', '&'], $body);
            preg_match_all('~(?:' . preg_quote(self::BASE, '~') . ')?/' . $path . '/' . $this->lang . '/[^"\'\s<>\\\\]+~', $html, $links);
            foreach (array_unique($links[0]) as $link) {
                $link = str_starts_with($link, 'http') ? $link : self::BASE . $link;
                if (!preg_match(self::SKIP, $link) && !isset($seen[$link])) {
                    $queue[] = [$link, $depth + 1];
                }
            }
        }
    }

    /** Экраны каждой роли на текущем этапе. */
    private function visit(string $path, int $submissionId, ?int $roundId, int $decision): void
    {
        $kk = self::BASE . "/{$path}/{$this->lang}";
        $common = ["{$kk}/submissions", "{$kk}/user/profile", "{$kk}/notification"];
        $query = $roundId ? "?decision={$decision}&reviewRoundId={$roundId}" : "?decision={$decision}";
        $editorial = [
            "{$kk}/dashboard/editorial",
            "{$kk}/dashboard/editorial?workflowSubmissionId={$submissionId}",
            "{$kk}/workflow/access/{$submissionId}",
            "{$kk}/decision/record/{$submissionId}{$query}",
            "{$kk}/originality",
            "{$kk}/reviewerapplications",
        ];
        $screens = [
            'author' => ["{$kk}/dashboard/mySubmissions", "{$kk}/dashboard/mySubmissions?workflowSubmissionId={$submissionId}", "{$kk}/submission"],
            'secretary' => $editorial,
            'specialist' => array_merge($editorial, ["{$kk}/specialist", "{$kk}/manageIssues"]),
            // Главный редактор: настройки, пользователи и роли, приглашение на роль.
            'chief' => array_merge($editorial, ["{$kk}/specialist", "{$kk}/manageIssues", "{$kk}/management/settings/context",
                "{$kk}/management/settings/workflow", "{$kk}/management/settings/access", "{$kk}/invitation/create/userRoleAssignment"]),
            'rev1' => ["{$kk}/dashboard/reviewAssignments", "{$kk}/reviewer/submission/{$submissionId}"],
            'rev2' => ["{$kk}/dashboard/reviewAssignments", "{$kk}/reviewer/submission/{$submissionId}",
                "{$kk}/reviewer/submission/{$submissionId}?step=2", "{$kk}/reviewer/submission/{$submissionId}?step=3"],
        ];
        foreach ($screens as $role => $urls) {
            $this->crawl($role, $path, array_merge($common, $urls));
        }
    }

    private function run(string $path, string $token): void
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
        $codes = array_keys($sections);

        $password = bin2hex(random_bytes(16));
        $groups = [
            'author' => ['Author', []],
            'secretary' => ['Section editor', $codes],
            'specialist' => ['Journal editor', []],
            'chief' => ['Journal manager', []],
            'rev1' => ['Reviewer', []],
            'rev2' => ['Reviewer', []],
        ];
        $prepared = [];
        foreach ($groups as $role => [$group, $sectionCodes]) {
            $this->ids[$role] = $this->createUser($this->name($role, $token), $password, 'Kkqa' . ucfirst($role));
            // Язык интерфейса - казахский.
            DB::table('users')->where('user_id', $this->ids[$role])->update(['locales' => json_encode([$this->lang])]);
            $prepared[$role] = $this->assignRole($this->name($role, $token), $path, $group, $sectionCodes);
        }
        foreach (array_keys($groups) as $role) {
            $this->browsers[$role] = new PermissionBrowser(self::BASE);
            $this->browsers[$role]->login($path, $this->name($role, $token), $password);
        }

        $submission = Repo::submission()->newDataObject([
            'contextId' => $contextId, 'submitterId' => $this->ids['author'],
            'stageId' => WORKFLOW_STAGE_ID_SUBMISSION, 'submissionProgress' => 1, 'locale' => 'kk',
        ]);
        $publication = Repo::publication()->newDataObject([
            'sectionId' => $sections[$codes[0]],
            'title' => ['kk' => "Уақытша тексеру {$token}", 'ru' => "Временная проверка {$token}"],
            'abstract' => ['kk' => '<p>Жергілікті тексеру.</p>', 'ru' => '<p>Локальная проверка.</p>'],
        ]);
        $submissionId = Repo::submission()->add($submission, $publication, $journal);
        $publication = Repo::submission()->get($submissionId)->getCurrentPublication();
        $contributorId = Repo::author()->add(Repo::author()->newDataObject([
            'publicationId' => $publication->getId(),
            'givenName' => ['kk' => 'Уақытша'], 'familyName' => ['kk' => 'KkqaAuthor'],
            'email' => $this->name('author', $token) . '@vestnik.test', 'country' => 'KZ',
            'userGroupId' => $prepared['author'][2], 'includeInBrowse' => true, 'seq' => 0,
        ]));
        Repo::publication()->edit($publication, ['primaryContactId' => $contributorId]);
        Repo::stageAssignment()->build($submissionId, $prepared['author'][2], $this->ids['author'], false, true);
        $this->addFile($submissionId, $this->ids['author'], SubmissionFile::SUBMISSION_FILE_SUBMISSION);
        Repo::submission()->submit(Repo::submission()->get($submissionId), $journal);
        $editorId = $this->ids['secretary'];
        $form = DAORegistry::getDAO('ReviewFormDAO')->getByAssocId(Application::getContextAssocType(), $contextId)->toArray()[0];
        $roundDao = DAORegistry::getDAO('ReviewRoundDAO');

        // 1. Подана.
        $this->visit($path, $submissionId, null, Decision::EXTERNAL_REVIEW);

        // 2. Рецензирование: rev1 сдал рецензию, rev2 приглашён.
        $this->setOriginality($submissionId, $editorId, 'passed', 85);
        $this->decide($submissionId, $editorId, Decision::EXTERNAL_REVIEW);
        $round = $roundDao->getReviewRound($submissionId, WORKFLOW_STAGE_ID_EXTERNAL_REVIEW, 1);
        $this->addFile($submissionId, $this->ids['author'], SubmissionFile::SUBMISSION_FILE_REVIEW_FILE, $round->getId());
        $this->submitReview($submissionId, $round->getId(), $this->ids['rev1'], $editorId, $form->getId(),
            ReviewAssignment::SUBMISSION_REVIEWER_RECOMMENDATION_ACCEPT);
        $invitationId = $this->inviteReviewer($submissionId, $round->getId(), $this->ids['rev2'], $form->getId());
        $this->visit($path, $submissionId, $round->getId(), Decision::ACCEPT);

        // 3. Редактирование (у специалиста) и 4. производство: rev2 сдаёт
        // рецензию (решение «Принять» - после двух рецензий).
        Repo::reviewAssignment()->edit(Repo::reviewAssignment()->get($invitationId), [
            'dateCompleted' => \PKP\core\Core::getCurrentDate(),
            'recommendation' => ReviewAssignment::SUBMISSION_REVIEWER_RECOMMENDATION_ACCEPT,
            'considered' => ReviewAssignment::REVIEW_ASSIGNMENT_CONSIDERED,
        ]);
        $issue = Repo::issue()->newDataObject();
        $issue->setJournalId($contextId);
        $issue->setVolume(99);
        $issue->setNumber('1');
        $issue->setYear(2099);
        $issue->setTitle('KKQA-' . $token, 'ru');
        $issue->setPublished(false);
        $issue->setAccessStatus(Issue::ISSUE_ACCESS_OPEN);
        Repo::publication()->edit(Repo::submission()->get($submissionId)->getCurrentPublication(), ['issueId' => Repo::issue()->add($issue)]);
        $this->decide($submissionId, $editorId, Decision::ACCEPT, $round->getId());
        $this->visit($path, $submissionId, null, Decision::SEND_TO_PRODUCTION);
        $this->decide($submissionId, $this->ids['specialist'], Decision::SEND_TO_PRODUCTION);
        $this->visit($path, $submissionId, null, Decision::BACK_FROM_PRODUCTION);
    }

    /**
     * Приглашение принято, рецензия ещё не сдана: рецензент видит форму
     * рецензии по шагам. Возвращает id назначения.
     */
    private function inviteReviewer(int $submissionId, int $roundId, int $reviewerId, int $formId): int
    {
        $now = \PKP\core\Core::getCurrentDate();
        return Repo::reviewAssignment()->add(Repo::reviewAssignment()->newDataObject([
            'submissionId' => $submissionId, 'reviewerId' => $reviewerId, 'reviewRoundId' => $roundId,
            'stageId' => WORKFLOW_STAGE_ID_EXTERNAL_REVIEW,
            'round' => (int) DB::table('review_rounds')->where('review_round_id', $roundId)->value('round'),
            'reviewMethod' => ReviewAssignment::SUBMISSION_REVIEW_METHOD_DOUBLEANONYMOUS,
            'reviewFormId' => $formId, 'dateAssigned' => $now, 'dateNotified' => $now, 'dateConfirmed' => $now,
            'dateDue' => date('Y-m-d H:i:s', strtotime('+28 days')),
            'dateResponseDue' => date('Y-m-d H:i:s', strtotime('+14 days')),
        ]));
    }

    public function execute()
    {
        $paths = ['tfm', 'nat', 'pp', 'sh', 'el'];
        $target = $this->argv[0] ?? 'tfm';
        foreach ($this->argv as $arg) {
            if (str_starts_with($arg, '--locale=')) {
                $this->lang = substr($arg, 9);
            }
        }
        $this->require(in_array($this->lang, ['kk', 'ru', 'en'], true), 'Locale must be kk, ru or en');
        $this->roles = new EditorialRoles();
        $this->router = new KkScreensRouter();
        $this->router->setApplication(Application::get());
        Application::get()->getRequest()->setRouter($this->router);
        if ($target === '--cleanup') {
            $token = $this->argv[1] ?? '';
            $this->require((bool) preg_match('/^[a-f0-9]{6}$/', $token), 'Expected six-character test token');
            $this->cleanup($token);
            return;
        }
        $this->require(in_array($target, $paths, true), 'Unknown journal path');
        $token = bin2hex(random_bytes(3));
        echo "Temporary run token: {$token}\n";
        $this->pdfPath = tempnam(sys_get_temp_dir(), 'kkqa-');
        $pdf = new \Mpdf\Mpdf(['tempDir' => sys_get_temp_dir(), 'default_font' => 'dejavusans']);
        $pdf->WriteHTML('<h1>Temporary Kazakh screens check</h1>');
        $pdf->Output($this->pdfPath, \Mpdf\Output\Destination::FILE);
        $failure = null;
        try {
            $this->run($target, $token);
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
        ksort($this->missing);
        echo "{$target}: {$this->pages} pages in {$this->lang}, untranslated strings: " . count($this->missing) . "\n";
        foreach ($this->missing as $key => $where) {
            echo "  {$key}" . (in_array('--list', $this->argv, true) ? '  <- ' . implode(', ', array_slice(array_unique($where), 0, 3)) : '') . "\n";
        }
        if ($this->missing) {
            exit(1);
        }
    }

    private function cleanup(string $token): void
    {
        $users = DB::table('users')->where('username', 'like', 'kkqa\_%')->get()
            ->filter(fn ($user) => str_ends_with($user->username, '_' . $token));
        $authorIds = $users->filter(fn ($user) => str_starts_with($user->username, 'kkqa_author_'))->pluck('user_id')->all();
        foreach (DB::table('stage_assignments')->whereIn('user_id', $authorIds)->distinct()->pluck('submission_id') as $id) {
            if ($submission = Repo::submission()->get($id)) {
                $this->router->cliContext = DAORegistry::getDAO('JournalDAO')->getById($submission->getData('contextId'));
                Repo::submission()->delete($submission);
            }
        }
        foreach (DB::table('issue_settings')->where('setting_name', 'title')->where('setting_value', 'KKQA-' . $token)->pluck('issue_id') as $id) {
            if ($issue = Repo::issue()->get($id)) {
                Repo::issue()->delete($issue);
            }
        }
        foreach ($users as $user) {
            if ($object = Repo::user()->get((int) $user->user_id, true)) {
                Repo::user()->delete($object);
            }
        }
        echo "Temporary Kazakh screens data for {$token} removed\n";
    }
}

(new TestKkScreensTool($argv ?? []))->execute();
