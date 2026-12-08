<?php
/**
 * Подаёт тестовую статью от тестового автора, чтобы посмотреть автопроверку в работе.
 *
 *     docker cp scripts/create-test-submission.php scripts/editorial-roles.php vestnik_ojs_app:/var/www/html/tools/
 *     docker cp testdata/statya-test.docx vestnik_ojs_app:/tmp/statya.docx
 *     docker exec vestnik_ojs_app php /var/www/html/tools/create-test-submission.php nt /tmp/statya.docx
 *
 * Автор testauthor (testauthor@vestnik.test) создаётся один раз со случайным паролем,
 * пароль владелец задаёт сам через «Забыли пароль?». Статья сразу считается поданной,
 * файл DOCX ставит автопроверку в очередь (её выполняет контейнер vestnik_ojs_jobs).
 * Удалить тестовые данные: scripts/cleanup-test-data.php.
 */
require(dirname(__FILE__) . '/bootstrap.php');
require(dirname(__FILE__) . '/editorial-roles.php');

use APP\core\Application;
use APP\core\PageRouter;
use APP\facades\Repo;
use APP\plugins\generic\vestnikRules\Precheck;
use APP\plugins\generic\vestnikRules\VestnikRulesPlugin;
use PKP\context\Context;
use PKP\core\Core;
use PKP\core\PKPRequest;
use PKP\db\DAORegistry;
use PKP\plugins\PluginRegistry;
use PKP\security\Validation;
use PKP\submission\PKPSubmission;
use PKP\submissionFile\SubmissionFile;

class TestSubmissionRouter extends PageRouter
{
    public ?Context $cliContext = null;

    public function getContext(PKPRequest $request, bool $forceReload = false): ?Context
    {
        return $this->cliContext;
    }
}

[$script, $path, $docx] = array_pad($argv, 3, null);
if (!$path || !$docx || !is_file($docx)) {
    fwrite(STDERR, "Usage: php create-test-submission.php JOURNAL_PATH FILE.docx\n");
    exit(1);
}
$journal = DAORegistry::getDAO('JournalDAO')->getByPath($path);
if (!$journal) {
    fwrite(STDERR, "No journal {$path}\n");
    exit(1);
}
$router = new TestSubmissionRouter();
$router->setApplication(Application::get());
$router->cliContext = $journal;
Application::get()->getRequest()->setRouter($router);
PluginRegistry::loadCategory('generic', true, $journal->getId());

// Автор: один на все запуски.
$username = 'testauthor';
$user = Repo::user()->getByUsername($username, true);
if (!$user) {
    $user = Repo::user()->newDataObject();
    $user->setUsername($username);
    foreach (['kk', 'ru', 'en'] as $locale) {
        $user->setGivenName('Тест', $locale);
        $user->setFamilyName('Тестов', $locale);
    }
    $user->setEmail('testauthor@vestnik.test');
    $user->setCountry('KZ');
    $user->setPassword(Validation::encryptCredentials($username, bin2hex(random_bytes(24))));
    $user->setDateRegistered(Core::getCurrentDate());
    $user->setMustChangePassword(true);
    Repo::user()->add($user);
    $user = Repo::user()->getByUsername($username, true);
    echo "Created author {$username}\n";
}
$roles = new EditorialRoles();
$author = $roles->prepare(['username' => $username, 'journalPath' => $path, 'group' => 'Author']);
$roles->apply($author);

$section = Repo::section()->getCollector()->filterByContextIds([$journal->getId()])->getMany()
    ->first(fn ($section) => !$section->getData('isInactive'));
$now = Core::getCurrentDate();
$submissionId = Repo::submission()->add(
    Repo::submission()->newDataObject([
        'contextId' => $journal->getId(), 'submitterId' => $user->getId(), 'stageId' => WORKFLOW_STAGE_ID_SUBMISSION,
        'submissionProgress' => '', 'locale' => 'ru', 'status' => PKPSubmission::STATUS_QUEUED,
        'dateSubmitted' => $now, 'dateLastActivity' => $now,
    ]),
    Repo::publication()->newDataObject([
        'sectionId' => $section->getId(),
        'title' => ['ru' => 'Тестовая статья для проверки рабочего потока'],
        'abstract' => ['ru' => '<p>Статья создана для сквозной проверки процесса подачи, рецензирования и публикации в системе OJS.</p>'],
        'keywords' => ['ru' => ['тест', 'рабочий поток', 'OJS', 'рецензирование', 'публикация', 'проверка']],
    ]),
    $journal
);
$publication = Repo::submission()->get($submissionId)->getCurrentPublication();
Repo::author()->add(Repo::author()->newDataObject([
    'publicationId' => $publication->getId(), 'givenName' => ['ru' => 'Т.'], 'familyName' => ['ru' => 'Тестов'],
    'email' => 'author1@vestnik.test', 'country' => 'KZ', 'userGroupId' => $author[2], 'includeInBrowse' => true, 'seq' => 0,
]));
Repo::stageAssignment()->build($submissionId, $author[2], $user->getId(), false, true);

// Файл статьи: при добавлении к поданной статье плагин сам ставит автопроверку в очередь.
$target = sprintf('journals/%d/articles/%d/%s.docx', $journal->getId(), $submissionId, bin2hex(random_bytes(6)));
$fileId = app(\PKP\services\PKPFileService::class)->add($docx, $target);
Repo::submissionFile()->add(Repo::submissionFile()->newDataObject([
    'fileId' => $fileId, 'submissionId' => $submissionId, 'fileStage' => SubmissionFile::SUBMISSION_FILE_SUBMISSION,
    'genreId' => DAORegistry::getDAO('GenreDAO')->getByKey('SUBMISSION', $journal->getId())->getId(),
    'uploaderUserId' => $user->getId(), 'name' => ['ru' => basename($docx)],
]));

$state = Repo::submission()->get($submissionId)->getData(VestnikRulesPlugin::PRECHECK_STATE);
if ($state !== Precheck::STATE_QUEUED) {
    $plugin = PluginRegistry::getPlugin('generic', 'vestnikrulesplugin');
    (new Precheck($plugin))->enqueue(Repo::submission()->get($submissionId));
    $state = Repo::submission()->get($submissionId)->getData(VestnikRulesPlugin::PRECHECK_STATE);
}
echo "Submission {$submissionId} in {$path}, precheck: {$state}\n";
