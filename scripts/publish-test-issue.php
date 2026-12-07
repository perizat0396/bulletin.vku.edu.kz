<?php
/**
 * Тестовый прогон: создаёт выпуск «Том 1, № 1 (2026)», ставит в него статью и
 * публикует.
 *
 *   php /var/www/html/tools/publish-test-issue.php tfm 1
 */

require(dirname(__FILE__) . '/bootstrap.php');

use APP\facades\Repo;
use APP\core\Application;
use APP\core\PageRouter;
use PKP\cliTool\CommandLineTool;
use PKP\context\Context;
use PKP\core\PKPRequest;
use PKP\db\DAORegistry;

class PublishTestIssueRouter extends PageRouter
{
    public ?Context $cliContext = null;

    public function getContext(PKPRequest $request, bool $forceReload = false): ?Context
    {
        return $this->cliContext;
    }
}

class PublishTestIssueTool extends CommandLineTool
{
    public function usage()
    {
        echo "Создаёт выпуск и публикует в нём статью.\n\t{$this->scriptName} <путь журнала> <id материала>\n";
    }

    public function execute()
    {
        $journalPath = $this->argv[0] ?? 'vestnik';
        $submissionId = (int) ($this->argv[1] ?? 1);

        $journal = DAORegistry::getDAO('JournalDAO')->getByPath($journalPath);
        if (!$journal) {
            throw new RuntimeException("Журнал {$journalPath} не найден");
        }
        $contextId = $journal->getId();
        $router = new PublishTestIssueRouter();
        $router->setApplication(Application::get());
        $router->cliContext = $journal;
        Application::get()->getRequest()->setRouter($router);

        // --- выпуск ---
        $issue = null;
        foreach (Repo::issue()->getCollector()->filterByContextIds([$contextId])->getMany() as $i) {
            if ($i->getVolume() == 1 && $i->getNumber() == '1' && $i->getYear() == 2026) {
                $issue = $i;
            }
        }
        if ($issue) {
            echo "Выпуск уже есть (id {$issue->getId()})\n";
        } else {
            $issue = Repo::issue()->newDataObject();
            $issue->setJournalId($contextId);
            $issue->setVolume(1);
            $issue->setNumber('1');
            $issue->setYear(2026);
            $issue->setShowVolume(true);
            $issue->setShowNumber(true);
            $issue->setShowYear(true);
            $issue->setShowTitle(false);
            $issue->setPublished(false);
            $issue->setAccessStatus(\APP\issue\Issue::ISSUE_ACCESS_OPEN);
            $issueId = Repo::issue()->add($issue);
            $issue = Repo::issue()->get($issueId);
            echo "Выпуск создан: Том 1, № 1 (2026), id {$issueId}\n";
        }

        // --- статья в выпуск ---
        $submission = Repo::submission()->get($submissionId);
        if (!$submission) {
            echo "Материал {$submissionId} не найден\n";
            exit(1);
        }
        $publication = $submission->getCurrentPublication();
        Repo::publication()->edit($publication, ['issueId' => $issue->getId()]);
        $publication = Repo::publication()->get($publication->getId());
        echo "Статья помещена в выпуск\n";

        // --- сначала публикуем выпуск --- updateCurrent() только назначает
        // текущий выпуск и не меняет published.
        $issue = Repo::issue()->get($issue->getId());
        if (!$issue->getData('published')) {
            Repo::issue()->edit($issue, [
                'published' => true,
                'datePublished' => date('Y-m-d H:i:s'),
            ]);
            $issue = Repo::issue()->get($issue->getId());
            Repo::issue()->updateCurrent($contextId, $issue);
            echo "Выпуск опубликован и назначен текущим
";
        } else {
            echo "Выпуск уже опубликован
";
        }

        // --- затем публикуем статью ---
        $publication = Repo::publication()->get($publication->getId());
        if ($publication->getData('status') != \PKP\submission\PKPSubmission::STATUS_PUBLISHED) {
            Repo::publication()->publish($publication);
            $publication = Repo::publication()->get($publication->getId());
            echo "Статья опубликована, дата: " . ($publication->getData('datePublished') ?: 'не проставлена') . "
";
        } else {
            echo "Статья уже опубликована
";
        }

        echo "\nГотово\n";
    }
}

$tool = new PublishTestIssueTool($argv ?? []);
$tool->execute();
