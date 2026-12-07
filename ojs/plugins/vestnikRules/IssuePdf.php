<?php

/**
 * @file plugins/generic/vestnikRules/IssuePdf.php
 *
 * PDF всего выпуска собирается сам.
 *
 * @class IssuePdf
 */

namespace APP\plugins\generic\vestnikRules;

use APP\core\Application;
use APP\facades\Repo;
use APP\file\IssueFileManager;
use APP\issue\Issue;
use APP\issue\IssueFile;
use APP\notification\NotificationManager;
use APP\submission\Submission;
use Illuminate\Support\Facades\DB;
use PKP\config\Config;
use PKP\context\Context;
use PKP\core\Core;
use PKP\db\DAORegistry;
use PKP\notification\Notification;
use PKP\security\Role;

class IssuePdf
{
    /** Меняется при изменении вида файла: все выпуски пересоберутся. */
    public const VERSION = 1;

    /** Настройка модуля в журнале: состояние сборки по выпускам. */
    private const SETTING = 'issuePdf';

    public function __construct(private VestnikRulesPlugin $plugin)
    {
    }

    /**
     * @param int[]|null $issueIds только эти выпуски (для проверок)
     *
     * @return array{built: string[], removed: string[], errors: string[]}
     */
    public function run(?array $issueIds = null): array
    {
        $done = ['built' => [], 'removed' => [], 'errors' => []];
        $contexts = Application::getContextDAO()->getAll(true)->toIterator();
        foreach ($contexts as $context) {
            if (!$this->plugin->getEnabled($context->getId())) {
                continue;
            }
            $issues = Repo::issue()->getCollector()
                ->filterByContextIds([$context->getId()])
                ->filterByPublished(true)
                ->getMany();
            foreach ($issues as $issue) {
                if ($issueIds !== null && !in_array($issue->getId(), $issueIds)) {
                    continue;
                }
                $label = $context->getPath() . ' ' . $issue->getIssueIdentification();
                try {
                    $result = $this->issue($context, $issue);
                    if ($result) {
                        $done[$result][] = $label;
                    }
                } catch (IssuePdfException $e) {
                    $done['errors'][] = $label . ': ' . $e->getMessage();
                } catch (\Throwable $e) {
                    $done['errors'][] = $label . ': ' . $e->getMessage();
                }
            }
        }
        return $done;
    }

    /**
     * Один выпуск. Возвращает 'built', 'removed' или null, если делать нечего.
     */
    private function issue(Context $context, Issue $issue): ?string
    {
        $contextId = $context->getId();
        $issueId = $issue->getId();
        $states = $this->states($contextId);
        $state = $states[$issueId] ?? [];

        $galleyDao = DAORegistry::getDAO('IssueGalleyDAO'); /** @var \APP\issue\IssueGalleyDAO $galleyDao */
        $galleys = $galleyDao->getByIssueId($issueId);
        $own = isset($state['galleyId'], $galleys[$state['galleyId']]) ? $galleys[$state['galleyId']] : null;

        // Файл, который загрузил человек, важнее собранного.
        if (count($galleys) > ($own ? 1 : 0)) {
            if ($own) {
                $this->deleteGalley($issue, $own);
                unset($states[$issueId]);
                $this->saveStates($contextId, $states);
                return 'removed';
            }
            return null;
        }

        $locale = $context->getPrimaryLocale();
        $sections = $this->contents($context, $issue);
        if (!$sections) {
            return null;
        }

        $fingerprint = $this->fingerprint($context, $issue, $sections);
        if ($own && ($state['fingerprint'] ?? '') === $fingerprint) {
            return null;
        }
        if (($state['failed'] ?? '') === $fingerprint) {
            return null;
        }

        try {
            $path = $this->build($context, $issue, $sections, $locale);
        } catch (IssuePdfException $e) {
            $state['failed'] = $fingerprint;
            $states[$issueId] = $state;
            $this->saveStates($contextId, $states);
            $this->notifyManagers($context, $issue, $e->article, $locale);
            throw $e;
        }

        try {
            $galleyId = $this->attach($context, $issue, $path, $own, $locale);
        } finally {
            @unlink($path);
        }

        $states[$issueId] = ['galleyId' => $galleyId, 'fingerprint' => $fingerprint];
        $this->saveStates($contextId, $states);
        return 'built';
    }

    /**
     * Содержание выпуска в порядке сайта: разделы, в них статьи.
     *
     * @return array<int, array{title: string, articles: array}>
     */
    private function contents(Context $context, Issue $issue): array
    {
        $filesDir = rtrim((string) Config::getVar('files', 'files_dir'), '/');
        $result = [];
        $count = 0;
        foreach (Repo::submission()->getInSections($issue->getId(), $context->getId()) as $section) {
            $articles = [];
            foreach ($section['articles'] as $submission) {
                if ($submission->getData('status') != Submission::STATUS_PUBLISHED) {
                    continue;
                }
                $publication = $submission->getCurrentPublication();
                $articleLocale = (string) $submission->getData('locale');
                $authors = [];
                foreach ($publication->getData('authors') ?? [] as $author) {
                    $authors[] = $author->getFullName(false, false, $articleLocale);
                }
                $articles[] = [
                    'id' => $submission->getId(),
                    'publicationId' => $publication->getId(),
                    'title' => $publication->getLocalizedFullTitle($articleLocale),
                    'authors' => implode(', ', $authors),
                    'pdf' => $this->articlePdf($publication, $filesDir),
                ];
                $count++;
            }
            if ($articles) {
                $result[] = ['title' => (string) $section['title'], 'articles' => $articles];
            }
        }
        return $count ? $result : [];
    }

    /** Первый PDF статьи (файл на сервере, не внешняя ссылка). */
    private function articlePdf($publication, string $filesDir): ?array
    {
        foreach ($publication->getData('galleys') ?? [] as $galley) {
            if ($galley->getData('urlRemote') || !$galley->getData('submissionFileId')) {
                continue;
            }
            $file = Repo::submissionFile()->get((int) $galley->getData('submissionFileId'));
            if (!$file || $file->getData('mimetype') !== 'application/pdf' || !$file->getData('path')) {
                continue;
            }
            return [
                'fileId' => (int) $file->getData('fileId'),
                'path' => $filesDir . '/' . $file->getData('path'),
            ];
        }
        return null;
    }

    private function fingerprint(Context $context, Issue $issue, array $sections): string
    {
        return sha1(json_encode([
            self::VERSION,
            $context->getLocalizedName($context->getPrimaryLocale()),
            $context->getData('printIssn'),
            $context->getData('onlineIssn'),
            $issue->getVolume(),
            $issue->getNumber(),
            $issue->getYear(),
            $issue->getData('title'),
            $sections,
        ], JSON_UNESCAPED_UNICODE));
    }

    /**
     * Сборка файла. Возвращает путь к временному PDF.
     *
     * @throws IssuePdfException если PDF статьи не читается
     */
    private function build(Context $context, Issue $issue, array $sections, string $locale): string
    {
        // Сначала узнаём, сколько страниц в каждой статье, и проверяем, что
        // файлы читаются: на этом шаге и находится «битая» статья.
        $temporary = [];
        try {
            foreach ($sections as $s => $section) {
                foreach ($section['articles'] as $a => $article) {
                    if (!$article['pdf']) {
                        continue;
                    }
                    [$source, $pages, $normalized] = $this->readable($article['pdf']['path'], $article['title']);
                    if ($normalized) {
                        $temporary[] = $normalized;
                    }
                    $sections[$s]['articles'][$a]['source'] = $source;
                    $sections[$s]['articles'][$a]['pages'] = $pages;
                }
            }

            // Сколько страниц займут титульный лист и содержание: номера
            // страниц статей идут после них.
            $probe = $this->newPdf();
            $probe->WriteHTML($this->frontMatter($context, $issue, $sections, $locale, null));
            $next = $probe->page + 1;
            $ranges = [];
            foreach ($sections as $section) {
                foreach ($section['articles'] as $article) {
                    if (!empty($article['pages'])) {
                        $ranges[$article['id']] = $next . ($article['pages'] > 1 ? '-' . ($next + $article['pages'] - 1) : '');
                        $next += $article['pages'];
                    }
                }
            }

            $pdf = $this->newPdf();
            $pdf->SetTitle($context->getLocalizedName($locale) . '. ' . $issue->getIssueIdentification([], $locale));
            $pdf->SetCreator((string) $context->getLocalizedName($locale));
            $pdf->WriteHTML($this->frontMatter($context, $issue, $sections, $locale, $ranges));

            foreach ($sections as $section) {
                foreach ($section['articles'] as $article) {
                    if (empty($article['pages'])) {
                        continue;
                    }
                    $pdf->setSourceFile($article['source']);
                    for ($i = 1; $i <= $article['pages']; $i++) {
                        $template = $pdf->importPage($i);
                        $size = $pdf->getTemplateSize($template);
                        $pdf->AddPageByArray([
                            'orientation' => $size['width'] > $size['height'] ? 'L' : 'P',
                            'sheet-size' => [$size['width'], $size['height']],
                            'margin-left' => 0, 'margin-right' => 0, 'margin-top' => 0, 'margin-bottom' => 0,
                        ]);
                        if ($i === 1) {
                            $pdf->Bookmark($article['title'], 1);
                        }
                        $pdf->useTemplate($template, 0, 0, $size['width'], $size['height']);
                    }
                }
            }

            $path = tempnam(sys_get_temp_dir(), 'vestnik-issue') . '.pdf';
            $pdf->Output($path, \Mpdf\Output\Destination::FILE);
            return $path;
        } finally {
            foreach ($temporary as $file) {
                @unlink($file);
            }
        }
    }

    /**
     * Путь к PDF, который можно вклеить, и число страниц.
     *
     * @return array{0: string, 1: int, 2: ?string} путь, страниц, временный файл
     */
    private function readable(string $path, string $title): array
    {
        if (!is_readable($path)) {
            throw new IssuePdfException('file not found', $title);
        }
        try {
            return [$path, $this->newPdf()->setSourceFile($path), null];
        } catch (\Throwable $e) {
            $normalized = tempnam(sys_get_temp_dir(), 'vestnik-norm') . '.pdf';
            $command = sprintf(
                'gs -q -dNOPAUSE -dBATCH -dSAFER -sDEVICE=pdfwrite -dCompatibilityLevel=1.4 -dPDFSETTINGS=/prepress -o %s %s 2>&1',
                escapeshellarg($normalized),
                escapeshellarg($path)
            );
            exec($command, $output, $status);
            // На мусоре Ghostscript выходит с кодом 0 и пишет пустую страницу:
            // такой файл не читается, а не «починен».
            $fatal = (bool) preg_match('/No pages will be processed|Couldn.t initialise file|Unrecoverable error/i', implode("\n", $output));
            if ($status === 0 && !$fatal && is_file($normalized) && filesize($normalized) > 0) {
                try {
                    return [$normalized, $this->newPdf()->setSourceFile($normalized), $normalized];
                } catch (\Throwable $e) {
                }
            }
            @unlink($normalized);
            throw new IssuePdfException('unreadable PDF', $title);
        }
    }

    private function newPdf(): \Mpdf\Mpdf
    {
        return new \Mpdf\Mpdf([
            'tempDir' => sys_get_temp_dir(),
            'default_font' => 'dejavusans',
            'format' => 'A4',
            'margin_left' => 20,
            'margin_right' => 20,
            'margin_top' => 20,
            'margin_bottom' => 20,
        ]);
    }

    /**
     * Титульный лист и содержание.
     */
    private function frontMatter(Context $context, Issue $issue, array $sections, string $locale, ?array $ranges): string
    {
        $e = fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        $issn = [];
        if ($context->getData('printIssn')) {
            $issn[] = 'ISSN ' . $context->getData('printIssn');
        }
        if ($context->getData('onlineIssn')) {
            $issn[] = 'e-ISSN ' . $context->getData('onlineIssn');
        }
        $issueTitle = $issue->getLocalizedTitle();

        $html = '<style>'
            . 'body { font-family: dejavusans; color: #1c315a; }'
            . '.cover { text-align: center; padding-top: 70mm; }'
            . '.cover h1 { font-size: 20pt; margin: 0 0 6mm; }'
            . '.cover .issue { font-size: 16pt; margin: 0 0 4mm; }'
            . '.cover .meta { font-size: 10pt; color: #4b5870; }'
            . 'h2 { font-size: 15pt; margin: 0 0 6mm; }'
            . 'h3 { font-size: 10.5pt; margin: 6mm 0 2mm; color: #4b5870; text-transform: uppercase; }'
            . 'table { width: 100%; border-collapse: collapse; }'
            . 'td { padding: 1.5mm 0; vertical-align: top; font-size: 10.5pt; }'
            . 'td.pages { width: 18mm; text-align: right; }'
            . '.authors { font-style: italic; color: #4b5870; font-size: 9.5pt; }'
            . '</style>'
            . ($ranges !== null ? '<bookmark content="' . $e($issue->getIssueIdentification([], $locale)) . '" level="0" />' : '')
            . '<div class="cover">'
            . '<h1>' . $e($context->getLocalizedName($locale)) . '</h1>'
            . '<p class="issue">' . $e($issue->getIssueIdentification([], $locale)) . '</p>'
            . ($issueTitle ? '<p class="meta">' . $e($issueTitle) . '</p>' : '')
            . ($issn ? '<p class="meta">' . $e(implode(' · ', $issn)) . '</p>' : '')
            . '</div>'
            . '<pagebreak />'
            . '<h2>' . $e(__('plugins.generic.vestnikRules.issuePdf.contents', [], $locale)) . '</h2>';

        foreach ($sections as $section) {
            if ($section['title'] !== '') {
                $html .= '<h3>' . $e($section['title']) . '</h3>';
            }
            $html .= '<table>';
            foreach ($section['articles'] as $article) {
                $pages = $ranges === null ? '000-000' : ($ranges[$article['id']] ?? '');
                $html .= '<tr><td>' . $e($article['title'])
                    . ($article['authors'] !== '' ? '<div class="authors">' . $e($article['authors']) . '</div>' : '')
                    . '</td><td class="pages">' . $e($pages) . '</td></tr>';
            }
            $html .= '</table>';
        }
        return $html;
    }

    /**
     * Кладёт файл в «Файлы выпуска»: новый или вместо прежнего собранного.
     *
     * @return int id галеры выпуска
     */
    private function attach(Context $context, Issue $issue, string $path, $own, string $locale): int
    {
        $fileManager = new IssueFileManager($issue->getId());
        $fileDao = DAORegistry::getDAO('IssueFileDAO'); /** @var \APP\issue\IssueFileDAO $fileDao */
        $galleyDao = DAORegistry::getDAO('IssueGalleyDAO'); /** @var \APP\issue\IssueGalleyDAO $galleyDao */

        $file = $fileDao->newDataObject();
        $file->setIssueId($issue->getId());
        $file->setDateUploaded(Core::getCurrentDate());
        $file->setDateModified(Core::getCurrentDate());
        $file->setServerFileName('');
        $file->setFileType('application/pdf');
        $file->setFileSize(filesize($path));
        $file->setOriginalFileName(sprintf('%s-%d-%s-%s.pdf', $context->getPath(), $issue->getYear(), $issue->getVolume(), $issue->getNumber()));
        $file->setContentType(IssueFile::ISSUE_FILE_PUBLIC);
        $fileDao->insertObject($file);

        $serverName = $issue->getId() . '-' . $file->getId() . '-PB.pdf';
        if (!$fileManager->copyFile($path, $fileManager->getFilesDir() . 'public/' . $serverName)) {
            $fileDao->deleteById($file->getId());
            throw new \RuntimeException('cannot write issue file');
        }
        $file->setServerFileName($serverName);
        $fileDao->updateObject($file);

        if ($own) {
            $oldFileId = $own->getFileId();
            $own->setFileId($file->getId());
            $galleyDao->updateObject($own);
            $fileManager->deleteById($oldFileId);
            return $own->getId();
        }

        $galley = $galleyDao->newDataObject();
        $galley->setIssueId($issue->getId());
        $galley->setFileId($file->getId());
        $galley->setLabel('PDF');
        $galley->setLocale($locale);
        return $galleyDao->insertObject($galley);
    }

    private function deleteGalley(Issue $issue, $galley): void
    {
        // Ядро удаляет вместе с галерой и её файл.
        $galleyDao = DAORegistry::getDAO('IssueGalleyDAO'); /** @var \APP\issue\IssueGalleyDAO $galleyDao */
        $galleyDao->deleteObject($galley);
    }

    /** Уведомление менеджерам журнала: какой файл статьи заменить. */
    private function notifyManagers(Context $context, Issue $issue, string $article, string $locale): void
    {
        $message = __('plugins.generic.vestnikRules.issuePdf.failed', [
            'issue' => $issue->getIssueIdentification([], $locale),
            'article' => $article,
        ], $locale);
        $userIds = Repo::user()->getCollector()
            ->filterByContextIds([$context->getId()])
            ->filterByRoleIds([Role::ROLE_ID_MANAGER])
            ->getIds();
        $manager = new NotificationManager();
        foreach ($userIds as $userId) {
            $manager->createTrivialNotification((int) $userId, Notification::NOTIFICATION_TYPE_ERROR, ['contents' => $message]);
        }
    }

    /**
     * Состояние сборки по выпускам журнала.
     *
     * @return array<int, array{galleyId?: int, fingerprint?: string, failed?: string}>
     */
    private function states(int $contextId): array
    {
        $value = DB::table('plugin_settings')
            ->where('plugin_name', strtolower($this->plugin->getName()))
            ->where('context_id', $contextId)
            ->where('setting_name', self::SETTING)
            ->value('setting_value');
        $states = $value ? json_decode($value, true) : [];
        return is_array($states) ? $states : [];
    }

    private function saveStates(int $contextId, array $states): void
    {
        DB::table('plugin_settings')->updateOrInsert(
            [
                'plugin_name' => strtolower($this->plugin->getName()),
                'context_id' => $contextId,
                'setting_name' => self::SETTING,
            ],
            [
                'setting_value' => json_encode($states),
                'setting_type' => 'object',
            ]
        );
    }
}

/** PDF статьи не читается: в сообщении - название статьи. */
class IssuePdfException extends \RuntimeException
{
    public function __construct(string $message, public string $article)
    {
        parent::__construct($message . ': ' . $article);
    }
}
