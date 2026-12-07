<?php
/**
 * Удаляет тестовые данные перед сдачей: статьи, выпуски и тестовых
 * пользователей.
 *
 *   php /var/www/html/tools/cleanup-test-data.php tfm
 */

require(dirname(__FILE__) . '/bootstrap.php');

use APP\core\Application;
use APP\core\PageRouter;
use APP\facades\Repo;
use PKP\cliTool\CommandLineTool;
use PKP\context\Context;
use PKP\core\PKPRequest;
use PKP\db\DAORegistry;

class CliContextRouter extends PageRouter
{
    public $cliContext;

    public function getContext(PKPRequest $request, bool $forceReload = false): ?Context
    {
        return $this->cliContext;
    }
}

class CleanupTestDataTool extends CommandLineTool
{
    /** Учётные записи прежнего общего журнала. */
    private array $legacyUsers = [
        'chief', 'specialist', 'sec_tfm', 'sec_pp',
        'reviewer1', 'reviewer2', 'reviewer3', 'author1',
    ];

    public function usage()
    {
        echo "Удаляет тестовые статьи, выпуски и пользователей.\n"
            . "\t{$this->scriptName} <путь журнала> [demo-issue.json]\n";
    }

    /**
     * Имена демонстрационных учёток берём из того же файла, по которому они
     * создавались: список в коде устаревает молча.
     */
    private function testUsers(): array
    {
        $jsonPath = $this->argv[1] ?? (dirname(__FILE__) . '/demo-issue.json');
        $names = $this->legacyUsers;
        if (is_file($jsonPath)) {
            $data = json_decode(file_get_contents($jsonPath), true);
            foreach ($data['users'] ?? [] as $row) {
                $names[] = $row['username'];
            }
        }
        return array_unique($names);
    }

    public function execute()
    {
        $journalPath = $this->argv[0] ?? 'vestnik';
        $journal = DAORegistry::getDAO('JournalDAO')->getByPath($journalPath);
        if (!$journal) {
            echo "Журнал «{$journalPath}» не найден\n";
            exit(1);
        }
        $contextId = $journal->getId();

        $request = Application::get()->getRequest();
        $router = new CliContextRouter();
        $router->cliContext = $journal;
        $router->setApplication(Application::get());
        $request->setRouter($router);

        $a = \PKP\announcement\Announcement::where('assoc_type', Application::ASSOC_TYPE_JOURNAL)
            ->where('assoc_id', $contextId)
            ->get();
        foreach ($a as $announcement) {
            $announcement->delete();
        }
        echo 'объявлений удалено: ' . $a->count() . "\n";

        $n = 0;
        foreach (Repo::submission()->getCollector()->filterByContextIds([$contextId])->getMany() as $submission) {
            Repo::submission()->delete($submission);
            echo "  удалена статья {$submission->getId()}\n";
            $n++;
        }
        echo "статей удалено: {$n}\n";

        $i = 0;
        foreach (Repo::issue()->getCollector()->filterByContextIds([$contextId])->getMany() as $issue) {
            echo "  удалён выпуск: " . $issue->getIssueIdentification() . "\n";
            Repo::issue()->delete($issue);
            $i++;
        }
        echo "выпусков удалено: {$i}\n";

        $u = 0;
        foreach ($this->testUsers() as $username) {
            $user = Repo::user()->getByUsername($username, true);
            if (!$user) {
                continue;
            }
            Repo::user()->delete($user);
            echo "  удалён пользователь {$username}\n";
            $u++;
        }
        echo "пользователей удалено: {$u}\n";

        echo "\nГотово. Журнал, разделы, серии, форма рецензии и тексты страниц сохранены.\n";
    }
}

$tool = new CleanupTestDataTool($argv ?? []);
$tool->execute();
