<?php

/**
 * Local check of the automatic issue PDF (vestnikRules, IssuePdf).
 */

require(dirname(__FILE__) . '/bootstrap.php');

use APP\core\Application;
use APP\facades\Repo;
use APP\file\IssueFileManager;
use APP\issue\IssueFile;
use APP\plugins\generic\vestnikRules\IssuePdf;
use APP\submission\Submission;
use Illuminate\Support\Facades\DB;
use PKP\cliTool\CommandLineTool;
use PKP\config\Config;
use PKP\core\Core;
use PKP\db\DAORegistry;
use PKP\notification\Notification;
use PKP\plugins\PluginRegistry;

class TestIssuePdfTool extends CommandLineTool
{
    private int $failures = 0;

    private function check(bool $ok, string $message): void
    {
        echo ($ok ? '  ok   ' : '  FAIL ') . $message . "\n";
        if (!$ok) {
            $this->failures++;
        }
    }

    private function state(int $contextId, int $issueId): array
    {
        $value = DB::table('plugin_settings')
            ->where('plugin_name', 'vestnikrulesplugin')
            ->where('context_id', $contextId)
            ->where('setting_name', 'issuePdf')
            ->value('setting_value');
        return (json_decode((string) $value, true) ?: [])[$issueId] ?? [];
    }

    private function galleys(int $issueId): array
    {
        return DAORegistry::getDAO('IssueGalleyDAO')->getByIssueId($issueId);
    }

    /** Published articles of the issue that have a PDF, with publication seq. */
    private function pdfArticles(int $issueId, int $contextId): array
    {
        $rows = [];
        foreach (Repo::submission()->getInSections($issueId, $contextId) as $section) {
            foreach ($section['articles'] as $submission) {
                if ($submission->getData('status') != Submission::STATUS_PUBLISHED) {
                    continue;
                }
                $publication = $submission->getCurrentPublication();
                foreach ($publication->getData('galleys') ?? [] as $galley) {
                    $file = $galley->getData('submissionFileId') ? Repo::submissionFile()->get((int) $galley->getData('submissionFileId')) : null;
                    if ($file && $file->getData('mimetype') === 'application/pdf') {
                        $rows[] = [
                            'publicationId' => $publication->getId(),
                            'seq' => (float) $publication->getData('seq'),
                            'fileId' => (int) $file->getData('fileId'),
                            'title' => $publication->getLocalizedFullTitle($submission->getData('locale')),
                        ];
                        break;
                    }
                }
            }
        }
        return $rows;
    }

    public function execute()
    {
        $issueId = (int) ($this->argv[0] ?? 0);
        $context = DAORegistry::getDAO('JournalDAO')->getByPath('tfm');
        if (!$issueId) {
            foreach (Repo::issue()->getCollector()->filterByContextIds([$context->getId()])->filterByPublished(true)->getMany() as $candidate) {
                if (count($this->pdfArticles($candidate->getId(), $context->getId())) >= 2) {
                    $issueId = $candidate->getId();
                    break;
                }
            }
        }
        $issue = $issueId ? Repo::issue()->get($issueId) : null;
        if (!$issue) {
            echo "No published issue with two PDF articles\n";
            exit(1);
        }
        $context = Application::getContextDAO()->getById($issue->getJournalId());
        $contextId = $context->getId();
        PluginRegistry::loadCategory('generic', true, $contextId);
        $plugin = PluginRegistry::getPlugin('generic', 'vestnikrulesplugin');
        $builder = new IssuePdf($plugin);
        $run = fn () => $builder->run([$issueId]);
        $articles = $this->pdfArticles($issueId, $contextId);
        echo "Issue {$issueId}: " . $issue->getIssueIdentification() . ', PDF articles: ' . count($articles) . "\n";

        // 1. Build (or keep the current file if it is already up to date).
        $run();
        $state = $this->state($contextId, $issueId);
        $galleys = $this->galleys($issueId);
        $galleyId = $state['galleyId'] ?? 0;
        $this->check($galleyId && isset($galleys[$galleyId]) && count($galleys) === 1, 'issue has one built PDF galley');
        $fileId = $galleyId ? $galleys[$galleyId]->getFileId() : 0;

        // 2. Nothing changed.
        $done = $run();
        $this->check(!$done['built'] && !$done['removed'] && !$done['errors'], 'second run does nothing');

        // 3. Article order changed: the first article moves to the end.
        [$first, $second] = $articles;
        $last = max(array_column($articles, 'seq')) + 10;
        DB::table('publications')->where('publication_id', $first['publicationId'])->update(['seq' => $last]);
        try {
            $done = $run();
            $galleys = $this->galleys($issueId);
            $this->check((bool) $done['built'], 'reordered articles: rebuilt');
            $this->check(isset($galleys[$galleyId]) && $galleys[$galleyId]->getFileId() !== $fileId, 'same galley, new file');
        } finally {
            DB::table('publications')->where('publication_id', $first['publicationId'])->update(['seq' => $first['seq']]);
        }
        $done = $run();
        $this->check((bool) $done['built'], 'order restored: rebuilt again');

        // 4. Editor uploads an own file.
        $own = $this->uploadOwnFile($issueId);
        try {
            $done = $run();
            $galleys = $this->galleys($issueId);
            $this->check((bool) $done['removed'] && count($galleys) === 1 && isset($galleys[$own]), 'own file: built PDF removed, own file kept');
            $done = $run();
            $this->check(!$done['built'] && !$done['removed'], 'own file: issue left alone');
        } finally {
            $ownGalley = DAORegistry::getDAO('IssueGalleyDAO')->getById($own);
            if ($ownGalley) {
                DAORegistry::getDAO('IssueGalleyDAO')->deleteObject($ownGalley);
            }
        }
        $done = $run();
        $state = $this->state($contextId, $issueId);
        $galleyId = $state['galleyId'] ?? 0;
        $this->check((bool) $done['built'] && isset($this->galleys($issueId)[$galleyId]), 'own file deleted: PDF built again');
        $fileId = $this->galleys($issueId)[$galleyId]->getFileId();

        // 5. Unreadable article PDF.
        $filesDir = rtrim((string) Config::getVar('files', 'files_dir'), '/');
        $path = DB::table('files')->where('file_id', $first['fileId'])->value('path');
        $broken = dirname($path) . '/broken-' . uniqid() . '.pdf';
        file_put_contents($filesDir . '/' . $broken, "%PDF-1.4\nthis is not a pdf\n");
        $startedAt = Core::getCurrentDate();
        DB::table('files')->where('file_id', $first['fileId'])->update(['path' => $broken]);
        try {
            $done = $run();
            $galleys = $this->galleys($issueId);
            $this->check((bool) $done['errors'] && str_contains(implode(' ', $done['errors']), $first['title']), 'broken PDF: error names the article');
            $this->check(isset($galleys[$galleyId]) && $galleys[$galleyId]->getFileId() === $fileId, 'broken PDF: previous issue file kept');
            $notices = DB::table('notifications as n')
                ->join('notification_settings as s', 's.notification_id', '=', 'n.notification_id')
                ->where('n.type', Notification::NOTIFICATION_TYPE_ERROR)
                ->where('n.date_created', '>=', $startedAt)
                ->where('s.setting_name', 'contents')
                ->where('s.setting_value', 'like', '%' . $first['title'] . '%')
                ->pluck('n.notification_id');
            $this->check($notices->count() > 0, 'broken PDF: managers notified (' . $notices->count() . ')');
            $done = $run();
            $this->check(!$done['errors'] && !$done['built'], 'broken PDF: not retried every minute');
        } finally {
            DB::table('files')->where('file_id', $first['fileId'])->update(['path' => $path]);
            @unlink($filesDir . '/' . $broken);
            if (isset($notices)) {
                DB::table('notification_settings')->whereIn('notification_id', $notices)->delete();
                DB::table('notifications')->whereIn('notification_id', $notices)->delete();
            }
        }
        $done = $run();
        $this->check(!$done['errors'] && $this->galleys($issueId)[$galleyId]->getFileId() === $fileId, 'file repaired: current issue PDF still valid');

        echo $this->failures ? "FAILED: {$this->failures}\n" : "All checks passed\n";
        exit($this->failures ? 1 : 0);
    }

    /** A manual «Файлы выпуска» upload, as the issue galley form does it. */
    private function uploadOwnFile(int $issueId): int
    {
        $temp = tempnam(sys_get_temp_dir(), 'own') . '.pdf';
        $pdf = new \Mpdf\Mpdf(['tempDir' => sys_get_temp_dir()]);
        $pdf->WriteHTML('<p>Own issue file</p>');
        $pdf->Output($temp, \Mpdf\Output\Destination::FILE);

        $manager = new IssueFileManager($issueId);
        $fileDao = DAORegistry::getDAO('IssueFileDAO');
        $file = $fileDao->newDataObject();
        $file->setIssueId($issueId);
        $file->setDateUploaded(Core::getCurrentDate());
        $file->setDateModified(Core::getCurrentDate());
        $file->setServerFileName('');
        $file->setFileType('application/pdf');
        $file->setFileSize(filesize($temp));
        $file->setOriginalFileName('own.pdf');
        $file->setContentType(IssueFile::ISSUE_FILE_PUBLIC);
        $fileDao->insertObject($file);
        $name = $issueId . '-' . $file->getId() . '-PB.pdf';
        $manager->copyFile($temp, $manager->getFilesDir() . 'public/' . $name);
        $file->setServerFileName($name);
        $fileDao->updateObject($file);
        unlink($temp);

        $galleyDao = DAORegistry::getDAO('IssueGalleyDAO');
        $galley = $galleyDao->newDataObject();
        $galley->setIssueId($issueId);
        $galley->setFileId($file->getId());
        $galley->setLabel('PDF (own)');
        $galley->setLocale('ru');
        return $galleyDao->insertObject($galley);
    }
}

(new TestIssuePdfTool($argv ?? []))->execute();
