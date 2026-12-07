<?php

/**
 * Демонстрационный выпуск: учётные записи редакции, статьи с PDF и публикация.
 */

require(dirname(__FILE__) . '/bootstrap.php');
require(dirname(__FILE__) . '/editorial-roles.php');

use APP\core\Application;
use APP\core\PageRouter;
use APP\facades\Repo;
use APP\issue\Issue;
use Illuminate\Support\Facades\DB;
use PKP\cliTool\CommandLineTool;
use PKP\context\Context;
use PKP\core\Core;
use PKP\core\PKPRequest;
use PKP\db\DAORegistry;
use PKP\security\Validation;
use PKP\submission\PKPSubmission;
use PKP\submissionFile\SubmissionFile;

/**
 * В CLI у запроса нет журнала, а слой уведомлений и файлов спрашивает его
 * у роутера. Подставляем роутер, который знает наш журнал.
 */
class DemoIssueRouter extends PageRouter
{
    public ?Context $cliContext = null;

    public function getContext(PKPRequest $request, bool $forceReload = false): ?Context
    {
        return $this->cliContext;
    }
}

class SeedDemoIssueTool extends CommandLineTool
{
    protected string $jsonPath;
    protected $journal;
    protected int $contextId;
    protected array $sectionIds = [];

    public function __construct($argv = [])
    {
        parent::__construct($argv);
        $this->jsonPath = $this->argv[0] ?? (dirname(__FILE__) . '/demo-issue.json');
    }

    public function usage()
    {
        echo "Создаёт демонстрационный выпуск со статьями и учётными записями.\n"
            . "\t{$this->scriptName} [demo-issue.json]\n";
    }

    public function execute()
    {
        $data = json_decode(file_get_contents($this->jsonPath), true, 512, JSON_THROW_ON_ERROR);

        $this->journal = DAORegistry::getDAO('JournalDAO')->getByPath($data['journalPath']);
        if (!$this->journal) {
            throw new RuntimeException("Журнал {$data['journalPath']} не найден");
        }
        $this->contextId = $this->journal->getId();

        $request = Application::get()->getRequest();
        $router = new DemoIssueRouter();
        $router->setApplication(Application::get());
        $router->cliContext = $this->journal;
        $request->setRouter($router);

        foreach (Repo::section()->getCollector()->filterByContextIds([$this->contextId])->getMany() as $section) {
            foreach ((array) $section->getData('abbrev') as $abbrev) {
                $this->sectionIds[$abbrev] = $section->getId();
            }
        }

        $users = $this->seedUsers($data['users']);
        $this->seedAnnouncements($data['announcements'] ?? []);

        $published = 0;
        $drafts = 0;

        foreach ($data['issues'] as $issueRow) {
            $issue = $this->seedIssue($issueRow);

            foreach ($issueRow['articles'] as $row) {
                $this->seedArticle($row, $users, $issue);
                $published++;
            }

            // Выпуск публикуется раньше статей: в неопубликованном выпуске
            // статья остаётся недоступной публично и без даты публикации.
            $issue = Repo::issue()->get($issue->getId());
            if (!$issue->getData('published')) {
                Repo::issue()->edit($issue, [
                    'published' => true,
                    'datePublished' => $issueRow['datePublished'] ?? date('Y-m-d H:i:s'),
                ]);
                $issue = Repo::issue()->get($issue->getId());
                if (!empty($issueRow['current'])) {
                    Repo::issue()->updateCurrent($this->contextId, $issue);
                }
                echo "  выпуск опубликован\n";
            }

            foreach ($issueRow['articles'] as $row) {
                $submission = $this->findSubmission($row['title']['ru']);
                if (!$submission) {
                    continue;
                }
                $publication = $submission->getCurrentPublication();
                // Дата статьи - дата выпуска.
                $issueDate = substr((string) $issue->getData('datePublished'), 0, 10);
                if ($publication->getData('status') != PKPSubmission::STATUS_PUBLISHED) {
                    if ($issueDate) {
                        Repo::publication()->edit($publication, ['datePublished' => $issueDate]);
                        $publication = Repo::publication()->get($publication->getId());
                    }
                    Repo::publication()->publish($publication);
                    echo "  опубликовано: {$row['title']['ru']}\n";
                } elseif ($issueDate && substr((string) $publication->getData('datePublished'), 0, 10) !== $issueDate) {
                    Repo::publication()->edit($publication, ['datePublished' => $issueDate]);
                    echo "  дата статьи = дата выпуска ({$issueDate}): {$row['title']['ru']}\n";
                }
            }

        }

        // Материал на рецензировании: в рабочем столе редактора должно быть
        // видно текущее производство.
        foreach ($data['drafts'] ?? [] as $row) {
            $this->seedArticle($row, $users, null);
            $this->attachManuscript($row, $users['demo_author']['id']);
            $drafts++;
        }

        echo "\nГотово. Выпусков: " . count($data['issues'])
            . ", статей: {$published}, на рецензировании: {$drafts}\n";
    }

    /** Учётные записи редакции и авторов. Пароль берётся из переменной окружения. */
    protected function seedUsers(array $rows): array
    {
        $password = getenv('SEED_USER_PASSWORD');
        if (!$password) {
            throw new RuntimeException('Не задана переменная окружения SEED_USER_PASSWORD');
        }

        $roles = new EditorialRoles();
        $ids = [];
        foreach ($rows as $row) {
            $user = Repo::user()->getByUsername($row['username'], true);
            if (!$user) {
                $user = Repo::user()->newDataObject();
                $user->setUsername($row['username']);
                $user->setGivenName($row['given'], 'ru');
                $user->setFamilyName($row['family'], 'ru');
                $user->setEmail($row['email']);
                $user->setCountry('KZ');
                $user->setPassword(Validation::encryptCredentials($row['username'], $password));
                $user->setDateRegistered(Core::getCurrentDate());
                $user->setMustChangePassword(false);
                $userId = Repo::user()->add($user);
                $user = Repo::user()->get($userId);
                echo "  {$row['username']}: создан - {$row['role']}\n";
            }
            [, , $groupId] = $prepared = $roles->prepare([
                'username' => $row['username'],
                'journalPath' => $this->journal->getPath(),
                'group' => $row['group'],
                'sections' => $row['sections'] ?? [],
            ]);
            $roles->apply($prepared);
            $ids[$row['username']] = ['id' => $user->getId(), 'groupId' => $groupId];
        }
        return $ids;
    }

    /**
     * Объявления редакции. В OJS 3.5 это Eloquent-модель, а не репозиторий,
     * поэтому запись создаётся через Announcement::create().
     */
    protected function seedAnnouncements(array $rows): void
    {
        foreach ($rows as $row) {
            $exists = DB::table('announcement_settings as s')
                ->join('announcements as a', 'a.announcement_id', '=', 's.announcement_id')
                ->where('a.assoc_type', Application::ASSOC_TYPE_JOURNAL)
                ->where('a.assoc_id', $this->contextId)
                ->where('s.setting_name', 'title')
                ->where('s.setting_value', $row['title']['ru'])
                ->exists();
            if ($exists) {
                echo "  объявление уже есть: {$row['title']['ru']}\n";
                continue;
            }

            \PKP\announcement\Announcement::create([
                'assocType' => Application::ASSOC_TYPE_JOURNAL,
                'assocId' => $this->contextId,
                'title' => $row['title'],
                'descriptionShort' => $row['descriptionShort'],
                'description' => $row['description'],
            ]);
            echo "  объявление создано: {$row['title']['ru']}\n";
        }
    }

    /** Выпуск с названием и пояснением о демонстрационном характере. */
    protected function seedIssue(array $row): Issue
    {
        foreach (Repo::issue()->getCollector()->filterByContextIds([$this->contextId])->getMany() as $existing) {
            if ($existing->getVolume() == $row['volume']
                && $existing->getNumber() == $row['number']
                && $existing->getYear() == $row['year']) {
                echo "Выпуск уже есть (id {$existing->getId()})\n";
                return $existing;
            }
        }

        $issue = Repo::issue()->newDataObject();
        $issue->setJournalId($this->contextId);
        $issue->setVolume($row['volume']);
        $issue->setNumber($row['number']);
        $issue->setYear($row['year']);
        $issue->setShowVolume(true);
        $issue->setShowNumber(true);
        $issue->setShowYear(true);
        $issue->setShowTitle(true);
        $issue->setPublished(false);
        $issue->setAccessStatus(Issue::ISSUE_ACCESS_OPEN);
        foreach ($row['title'] as $locale => $value) {
            $issue->setTitle($value, $locale);
        }
        foreach ($row['description'] as $locale => $value) {
            $issue->setDescription($value, $locale);
        }
        $issueId = Repo::issue()->add($issue);
        echo "Выпуск создан: том {$row['volume']}, № {$row['number']} ({$row['year']}), id {$issueId}\n";
        return Repo::issue()->get($issueId);
    }

    /** Материал с авторами, ключевыми словами и, для публикуемых, PDF-галерой. */
    protected function seedArticle(array $row, array $users, ?Issue $issue): string
    {
        $state = empty($row['publish']) ? 'draft' : 'published';
        if ($this->findSubmission($row['title']['ru'])) {
            echo "  уже есть: {$row['title']['ru']}\n";
            return $state;
        }

        $sectionId = $this->sectionIds[$row['section']] ?? null;
        if (!$sectionId) {
            throw new RuntimeException("Раздел {$row['section']} не найден");
        }

        $author = $users['demo_author'];
        $submission = Repo::submission()->newDataObject([
            'contextId' => $this->contextId,
            'submitterId' => $author['id'],
            'stageId' => WORKFLOW_STAGE_ID_SUBMISSION,
            'submissionProgress' => 1,
            'locale' => $row['locale'],
        ]);
        $publication = Repo::publication()->newDataObject([
            'sectionId' => $sectionId,
            'title' => $row['title'],
            'abstract' => $row['abstract'],
        ]);
        $submissionId = Repo::submission()->add($submission, $publication, $this->journal);
        $submission = Repo::submission()->get($submissionId);
        $publication = $submission->getCurrentPublication();

        $authorIds = [];
        foreach (array_values($row['authors']) as $seq => $person) {
            $contributor = Repo::author()->newDataObject([
                'publicationId' => $publication->getId(),
                'givenName' => $person['given'],
                'familyName' => $person['family'],
                'email' => $person['email'],
                'country' => 'KZ',
                'userGroupId' => $author['groupId'],
                'includeInBrowse' => true,
                'seq' => $seq,
            ]);
            $contributorId = Repo::author()->add($contributor);
            $authorIds[] = $contributorId;

            $affiliation = Repo::affiliation()->newDataObject([
                'authorId' => $contributorId,
                'name' => $person['affiliation'],
            ]);
            Repo::affiliation()->add($affiliation);
        }

        $edits = [
            'primaryContactId' => $authorIds[0],
            'keywords' => $row['keywords'],
        ];
        if (!empty($row['pages'])) {
            $edits['pages'] = $row['pages'];
        }
        if (!empty($row['publish']) && $issue) {
            $edits['issueId'] = $issue->getId();
        }
        Repo::publication()->edit($publication, $edits);

        Repo::stageAssignment()->build($submissionId, $author['groupId'], $author['id'], false, true);

        // Письма перехватывает Mailpit, наружу ничего не уходит.
        Repo::submission()->submit($submission, $this->journal);
        echo "  подан: {$row['title']['ru']}\n";

        if (empty($row['publish'])) {
            return 'draft';
        }

        $submission = Repo::submission()->get($submissionId);
        Repo::submission()->edit($submission, ['stageId' => WORKFLOW_STAGE_ID_PRODUCTION]);
        $this->attachPdfGalley($submissionId, $publication->getId(), $row, $author['id']);

        return 'published';
    }

    /** PDF собирается на лету: в репозитории не место двоичным заглушкам. */
    protected function attachPdfGalley(int $submissionId, int $publicationId, array $row, int $uploaderId): void
    {
        $locale = $row['locale'];
        $authors = [];
        foreach ($row['authors'] as $person) {
            $authors[] = ($person['given'][$locale] ?? reset($person['given'])) . ' '
                . ($person['family'][$locale] ?? reset($person['family']));
        }

        $html = '<h2>' . htmlspecialchars($row['title'][$locale]) . '</h2>'
            . '<p><i>' . htmlspecialchars(implode(', ', $authors)) . '</i></p>'
            . $row['abstract'][$locale]
            . '<p><small>Демонстрационный материал. Создан для проверки работы портала.</small></p>';

        $mpdf = new \Mpdf\Mpdf(['tempDir' => sys_get_temp_dir(), 'default_font' => 'dejavusans']);
        $mpdf->SetTitle($row['title'][$locale]);
        $mpdf->WriteHTML($html);
        $tempPath = tempnam(sys_get_temp_dir(), 'demo') . '.pdf';
        $mpdf->Output($tempPath, \Mpdf\Output\Destination::FILE);

        $fileService = app(\PKP\services\PKPFileService::class);
        $target = sprintf('journals/%d/articles/%d/%s.pdf', $this->contextId, $submissionId, uniqid());
        $fileId = $fileService->add($tempPath, $target);

        $galley = Repo::galley()->newDataObject([
            'publicationId' => $publicationId,
            'label' => 'PDF',
            'locale' => $locale,
            'seq' => 0,
            'isApproved' => true,
        ]);
        $galleyId = Repo::galley()->add($galley);

        $genreId = DAORegistry::getDAO('GenreDAO')->getByKey('SUBMISSION', $this->contextId)->getId();
        $names = [];
        foreach ($row['title'] as $titleLocale => $value) {
            $names[$titleLocale] = mb_substr($value, 0, 60) . '.pdf';
        }
        $submissionFile = Repo::submissionFile()->newDataObject([
            'fileId' => $fileId,
            'submissionId' => $submissionId,
            'fileStage' => SubmissionFile::SUBMISSION_FILE_PROOF,
            'genreId' => $genreId,
            'uploaderUserId' => $uploaderId,
            'name' => $names,
            'assocType' => Application::ASSOC_TYPE_REPRESENTATION,
            'assocId' => $galleyId,
        ]);
        $submissionFileId = Repo::submissionFile()->add($submissionFile);

        $galley = Repo::galley()->get($galleyId);
        Repo::galley()->edit($galley, ['submissionFileId' => $submissionFileId]);
        echo "      PDF-галера добавлена\n";
    }

    /**
     * Рукопись для материала в работе.
     */
    protected function attachManuscript(array $row, int $uploaderId): void
    {
        $submission = $this->findSubmission($row['title']['ru']);
        if (!$submission) {
            return;
        }
        $submissionId = $submission->getId();
        if (DB::table('submission_files')->where('submission_id', $submissionId)->exists()) {
            echo "      рукопись уже приложена" . PHP_EOL;
            return;
        }

        $locale = $row['locale'];
        $html = '<h2>' . htmlspecialchars($row['title'][$locale]) . '</h2>'
            . $row['abstract'][$locale]
            . '<p><small>Демонстрационная рукопись. Создана для проверки работы портала.</small></p>';
        $mpdf = new \Mpdf\Mpdf(['tempDir' => sys_get_temp_dir(), 'default_font' => 'dejavusans']);
        $mpdf->WriteHTML($html);
        $tempPath = tempnam(sys_get_temp_dir(), 'demo') . '.pdf';
        $mpdf->Output($tempPath, \Mpdf\Output\Destination::FILE);

        $fileService = app(\PKP\services\PKPFileService::class);
        $genreId = DAORegistry::getDAO('GenreDAO')->getByKey('SUBMISSION', $this->contextId)->getId();
        $names = [];
        foreach (array_keys($row['title']) as $titleLocale) {
            $names[$titleLocale] = 'manuscript.pdf';
        }

        $add = function (int $stage) use ($fileService, $tempPath, $submissionId, $genreId, $uploaderId, $names): int {
            $target = sprintf('journals/%d/articles/%d/%s.pdf', $this->contextId, $submissionId, uniqid());
            copy($tempPath, $tempPath . '.copy');
            $fileId = $fileService->add($tempPath . '.copy', $target);
            return Repo::submissionFile()->add(Repo::submissionFile()->newDataObject([
                'fileId' => $fileId,
                'submissionId' => $submissionId,
                'fileStage' => $stage,
                'genreId' => $genreId,
                'uploaderUserId' => $uploaderId,
                'name' => $names,
            ]));
        };

        $add(SubmissionFile::SUBMISSION_FILE_SUBMISSION);
        echo "      рукопись приложена" . PHP_EOL;

        $round = DB::table('review_rounds')
            ->where('submission_id', $submissionId)
            ->orderByDesc('round')
            ->first();
        if ($round) {
            $reviewFileId = $add(SubmissionFile::SUBMISSION_FILE_REVIEW_FILE);
            DB::table('review_round_files')->insert([
                'submission_id' => $submissionId,
                'review_round_id' => $round->review_round_id,
                'stage_id' => $round->stage_id,
                'submission_file_id' => $reviewFileId,
            ]);
            echo "      файл добавлен в раунд рецензирования" . PHP_EOL;
        }
        @unlink($tempPath);
    }

    /** Поиск материала по русскому названию: повторный запуск не плодит копии. */
    protected function findSubmission(string $title)
    {
        $publicationId = DB::table('publication_settings as ps')
            ->join('publications as p', 'p.publication_id', '=', 'ps.publication_id')
            ->join('submissions as s', 's.submission_id', '=', 'p.submission_id')
            ->where('s.context_id', $this->contextId)
            ->where('ps.setting_name', 'title')
            ->where('ps.setting_value', $title)
            ->value('p.submission_id');

        return $publicationId ? Repo::submission()->get((int) $publicationId) : null;
    }
}

$tool = new SeedDemoIssueTool($argv ?? []);
$tool->execute();
