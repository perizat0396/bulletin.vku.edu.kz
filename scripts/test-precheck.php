<?php
/**
 * Local check of the article precheck (vestnikRules: Precheck, PrecheckClient, PrecheckJob).
 *
 *     python scripts/run-php-test.py test-precheck.php tfm
 *
 * Needs an installed OJS with the journal seeded (see README). The checker container is replaced by a stub.
 */
require(dirname(__FILE__) . '/bootstrap.php');
require(dirname(__FILE__) . '/editorial-roles.php');
require(dirname(__FILE__) . '/workflow-fixtures.php');

use APP\core\Application;
use APP\core\PageRouter;
use APP\facades\Repo;
use APP\plugins\generic\vestnikRules\CheckerApi;
use APP\plugins\generic\vestnikRules\Precheck;
use APP\plugins\generic\vestnikRules\PrecheckClient;
use APP\plugins\generic\vestnikRules\PrecheckJob;
use APP\plugins\generic\vestnikRules\PrecheckUnavailable;
use APP\plugins\generic\vestnikRules\VestnikRulesPlugin;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\DB;
use PKP\cliTool\CommandLineTool;
use PKP\config\Config;
use PKP\context\Context;
use PKP\core\PKPRequest;
use PKP\db\DAORegistry;
use PKP\plugins\PluginRegistry;
use PKP\submissionFile\SubmissionFile;

class PrecheckCheckRouter extends PageRouter
{
    public ?Context $cliContext = null;

    public function getContext(PKPRequest $request, bool $forceReload = false): ?Context
    {
        return $this->cliContext;
    }
}

class StubApi implements CheckerApi
{
    public array $submitted = [];
    public int $fetchCalls = 0;

    /** @param array[] $fetchQueue ответы fetch по очереди */
    public function __construct(public bool $down = false, public array $fetchQueue = [])
    {
    }

    public function submit(string $filePath, array $meta): string
    {
        if ($this->down) {
            throw new PrecheckUnavailable('down');
        }
        $this->submitted[] = ['path' => $filePath, 'meta' => $meta];
        return 'chk-1';
    }

    public function fetch(string $checkId): array
    {
        $this->fetchCalls++;
        if ($this->down) {
            throw new PrecheckUnavailable('down');
        }
        return array_shift($this->fetchQueue) ?? ['state' => 'running', 'report' => null];
    }
}

class TestPrecheckTool extends CommandLineTool
{
    use WorkflowFixtures;

    private PrecheckCheckRouter $router;
    private ?string $pdfPath = null;
    private ?string $docxPath = null;
    private array $userIds = [];
    private EditorialRoles $roles;

    private const SECRET = 'precheck-test-secret-value';

    // ---- A. HTTP client without OJS data -------------------------------------------------

    private function testClient(): void
    {
        $history = [];
        $mock = new MockHandler([new Response(202, [], json_encode(['id' => 'abc'])), new Response(200, [], json_encode(['state' => 'done', 'report' => ['verdict' => 'ready']]))]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        $client = new PrecheckClient(new Client(['handler' => $stack]), 'http://checker:8000', self::SECRET);
        $file = tempnam(sys_get_temp_dir(), 'pc-');
        file_put_contents($file, 'docx');
        $id = $client->submit($file, ['section' => 'S', 'locale' => 'ru', 'redact_terms' => ['Иванов']]);
        $this->require($id === 'abc', 'submit must return the checker id');
        $request = $history[0]['request'];
        $this->require($request->getHeaderLine('X-Checker-Secret') === self::SECRET, 'secret header missing');
        $this->require(str_contains((string) $request->getBody(), 'Иванов'), 'meta was not sent');
        $answer = $client->fetch('abc');
        $this->require($answer['state'] === 'done' && $answer['report']['verdict'] === 'ready', 'fetch must return state and report');
        unlink($file);

        $down = new PrecheckClient(new Client(['handler' => HandlerStack::create(new MockHandler([new ConnectException('no', new Request('POST', 'x'))]))]), 'http://checker:8000', self::SECRET);
        $this->expectUnavailable(fn () => $down->fetch('x'), 'connect error');
        $bad = new PrecheckClient(new Client(['handler' => HandlerStack::create(new MockHandler([new Response(500)]))]), 'http://checker:8000', self::SECRET);
        $this->expectUnavailable(fn () => $bad->fetch('x'), 'HTTP 500');
        echo "client: ok\n";
    }

    private function expectUnavailable(callable $call, string $what): void
    {
        try {
            $call();
        } catch (PrecheckUnavailable $e) {
            return;
        }
        throw new RuntimeException("PrecheckUnavailable expected for {$what}");
    }

    // ---- B/C. With a real submission ------------------------------------------------------

    private function submissionWithAuthors(\PKP\context\Context $journal, array $author, int $submitterId, string $title, bool $withDocx): int
    {
        $sectionId = Repo::section()->getCollector()->filterByContextIds([$journal->getId()])->getMany()
            ->first(fn ($section) => !$section->getData('isInactive'))->getId();
        $submissionId = Repo::submission()->add(
            Repo::submission()->newDataObject([
                'contextId' => $journal->getId(), 'submitterId' => $submitterId, 'stageId' => WORKFLOW_STAGE_ID_SUBMISSION,
                'submissionProgress' => 0, 'locale' => 'kk',
            ]),
            Repo::publication()->newDataObject([
                'sectionId' => $sectionId, 'title' => ['kk' => $title], 'abstract' => ['kk' => '<p>Local test.</p>'],
                'keywords' => ['kk' => ['temporary']],
            ]),
            $journal
        );
        $publication = Repo::submission()->get($submissionId)->getCurrentPublication();
        foreach ([['Иванов', 'Иван', 'ivanov@example.test'], ['Петрова', 'Анна', 'petrova@example.test']] as $seq => [$family, $given, $email]) {
            Repo::author()->add(Repo::author()->newDataObject([
                'publicationId' => $publication->getId(), 'givenName' => ['kk' => $given, 'ru' => $given], 'familyName' => ['kk' => $family, 'ru' => $family],
                'email' => $email, 'country' => 'KZ', 'userGroupId' => $author[2], 'includeInBrowse' => true, 'seq' => $seq,
            ]));
        }
        Repo::stageAssignment()->build($submissionId, $author[2], $submitterId, false, true);
        if ($withDocx) {
            $this->addDocx($submissionId, $submitterId);
        }
        return $submissionId;
    }

    private function addDocx(int $submissionId, int $userId): int
    {
        $contextId = $this->router->cliContext->getId();
        $target = sprintf('journals/%d/articles/%d/precheck-%s.docx', $contextId, $submissionId, bin2hex(random_bytes(4)));
        $fileId = app(\PKP\services\PKPFileService::class)->add($this->docxPath, $target);
        return Repo::submissionFile()->add(Repo::submissionFile()->newDataObject([
            'fileId' => $fileId, 'submissionId' => $submissionId, 'fileStage' => SubmissionFile::SUBMISSION_FILE_SUBMISSION,
            'genreId' => DAORegistry::getDAO('GenreDAO')->getByKey('SUBMISSION', $contextId)->getId(),
            'uploaderUserId' => $userId, 'name' => ['kk' => 'precheck.docx'],
        ]));
    }

    private function state(int $id): array
    {
        $s = Repo::submission()->get($id);
        return [$s->getData(VestnikRulesPlugin::PRECHECK_STATE), Precheck::report($s), $s];
    }

    private function checkJournal(string $path, string $token): void
    {
        $journal = DAORegistry::getDAO('JournalDAO')->getByPath($path);
        $this->require($journal && $journal->getData('enabled'), "Journal {$path} is unavailable");
        $this->router->cliContext = $journal;
        PluginRegistry::loadCategory('generic', true, $journal->getId());
        $plugin = PluginRegistry::getPlugin('generic', 'vestnikrulesplugin');
        $this->require((bool) $plugin, "vestnikRules is not enabled in {$path}");
        $precheck = new Precheck($plugin);

        $name = "prechkqa_author_{$path}_{$token}";
        $userId = $this->createUser($name, bin2hex(random_bytes(16)), 'PrecheckAuthor' . $token);
        $author = $this->assignRole($name, $path, 'Author');

        // B. Meta contains every author name, in every language, and the e-mail.
        $withDocx = $this->submissionWithAuthors($journal, $author, $userId, "Precheck docx {$token}", true);
        $submission = Repo::submission()->get($withDocx);
        $meta = Precheck::buildMeta($submission);
        foreach (['Иванов Иван', 'Иванов', 'Иван', 'Петрова Анна', 'ivanov@example.test'] as $needle) {
            $this->require(in_array($needle, $meta['redact_terms'], true), "redact_terms lacks '{$needle}'");
        }
        $this->require($meta['locale'] === 'kk', 'locale must be the submission language');

        // C1. enqueue -> queued + a queued job.
        $before = DB::table('jobs')->where('payload', 'like', '%PrecheckJob%')->count();
        $precheck->enqueue($submission);
        [$state] = $this->state($withDocx);
        $this->require($state === Precheck::STATE_QUEUED, 'enqueue must set queued');
        $this->require(DB::table('jobs')->where('payload', 'like', '%PrecheckJob%')->count() === $before + 1, 'enqueue must create a job');

        // C2. start -> running; poll running -> still running; poll done -> report stored with rules_version.
        $stub = new StubApi(false, [
            ['state' => 'running', 'report' => null],
            ['state' => 'done', 'report' => ['rules_version' => '2026-12-07.2', 'verdict' => 'ready', 'complete' => true, 'findings' => [], 'references' => []]],
        ]);
        Precheck::useApi(fn () => $stub);
        (new PrecheckJob($withDocx))->handle();
        [$state] = $this->state($withDocx);
        $this->require($state === Precheck::STATE_RUNNING && count($stub->submitted) === 1, 'start must submit once and set running');
        (new PrecheckJob($withDocx))->handle();
        [$state] = $this->state($withDocx);
        $this->require($state === Precheck::STATE_RUNNING, 'a running answer must keep running');
        (new PrecheckJob($withDocx))->handle();
        [$state, $report, $submission] = $this->state($withDocx);
        $this->require($state === Precheck::STATE_DONE && $report['rules_version'] === '2026-12-07.2', 'done report must be stored with rules_version');

        // C3. The secret never reaches submission data.
        $this->require(!str_contains(json_encode($submission->getAllData()), self::SECRET), 'secret leaked into submission data');

        // C4. No DOCX -> human report, checker not called.
        $noDocx = $this->submissionWithAuthors($journal, $author, $userId, "Precheck nodocx {$token}", false);
        $stub = new StubApi();
        Precheck::useApi(fn () => $stub);
        $precheck->enqueue(Repo::submission()->get($noDocx));
        (new PrecheckJob($noDocx))->handle();
        [$state, $report] = $this->state($noDocx);
        $this->require($state === Precheck::STATE_DONE && $report['verdict'] === 'human' && $report['reason'] === 'no_docx', 'no DOCX must give a human report');
        $this->require($stub->submitted === [], 'checker must not be called without DOCX');

        // C5. Checker down -> unavailable, submission untouched.
        $stub = new StubApi(true);
        Precheck::useApi(fn () => $stub);
        $precheck->enqueue(Repo::submission()->get($withDocx));
        (new PrecheckJob($withDocx))->handle();
        [$state, , $submission] = $this->state($withDocx);
        $this->require($state === Precheck::STATE_UNAVAILABLE, 'down checker must give unavailable');
        $this->require((int) $submission->getData('stageId') === WORKFLOW_STAGE_ID_SUBMISSION && !$submission->getData('submissionProgress'), 'submission must stay as it was');

        // C6. Give up after the limit.
        $stub = new StubApi();
        Precheck::useApi(fn () => $stub);
        $precheck->enqueue(Repo::submission()->get($withDocx));
        (new PrecheckJob($withDocx))->handle();
        Repo::submission()->edit(Repo::submission()->get($withDocx), [VestnikRulesPlugin::PRECHECK_STARTED => (string) (time() - Precheck::GIVE_UP_SECONDS - 5)]);
        (new PrecheckJob($withDocx))->handle();
        [$state] = $this->state($withDocx);
        $this->require($state === Precheck::STATE_FAILED, 'waiting too long must give failed');

        // C7. A new DOCX version of a submitted article re-triggers the check.
        $stub = new StubApi();
        Precheck::useApi(fn () => $stub);
        $newId = $this->addDocx($withDocx, $userId);
        [$state] = $this->state($withDocx);
        $this->require($state === Precheck::STATE_QUEUED, 'new file version must re-queue the check');
        $this->require($newId > 0, 'new file was not created');
        echo "{$path}: ok\n";
    }

    public function execute()
    {
        $path = $this->argv[0] ?? 'tfm';
        $this->roles = new EditorialRoles();
        $this->router = new PrecheckCheckRouter();
        $this->router->setApplication(Application::get());
        Application::get()->getRequest()->setRouter($this->router);
        $token = bin2hex(random_bytes(3));
        $this->pdfPath = tempnam(sys_get_temp_dir(), 'pc-');
        $this->docxPath = tempnam(sys_get_temp_dir(), 'pc-') . '.docx';
        file_put_contents($this->docxPath, 'PK-test-docx-bytes');
        file_put_contents($this->pdfPath, '%PDF-1.4 test');
        $failure = null;
        try {
            $this->testClient();
            $this->checkJournal($path, $token);
        } catch (Throwable $error) {
            $failure = $error;
            fwrite(STDERR, 'Scenario failed: ' . $error->getMessage() . PHP_EOL);
        } finally {
            Precheck::useApi(null);
            $this->cleanup($token);
            @unlink($this->pdfPath);
            @unlink($this->docxPath);
        }
        if ($failure) {
            throw $failure;
        }
    }

    private function cleanup(string $token): void
    {
        $users = DB::table('users')->where('username', 'like', 'prechkqa\_%')->get()
            ->filter(fn ($user) => str_ends_with($user->username, '_' . $token));
        $authorIds = $users->pluck('user_id')->all();
        foreach (DB::table('stage_assignments')->whereIn('user_id', $authorIds)->distinct()->pluck('submission_id') as $id) {
            if ($submission = Repo::submission()->get($id)) {
                $this->router->cliContext = DAORegistry::getDAO('JournalDAO')->getById($submission->getData('contextId'));
                Repo::submission()->delete($submission);
            }
        }
        DB::table('jobs')->where('payload', 'like', '%PrecheckJob%')->delete();
        foreach ($authorIds as $id) {
            if ($user = Repo::user()->get($id)) {
                Repo::user()->delete($user);
            }
        }
        echo "Temporary precheck data for {$token} removed\n";
    }
}

(new TestPrecheckTool($argv ?? []))->execute();
