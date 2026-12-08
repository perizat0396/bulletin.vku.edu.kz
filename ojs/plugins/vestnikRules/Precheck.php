<?php

/**
 * @file plugins/generic/vestnikRules/Precheck.php
 *
 * Автопроверка статьи: запуск после подачи и при новой версии файла, сбор
 * сведений для контейнера checker, хранение отчёта в настройках материала.
 * Автору ничего не уходит: отчёт видит только редакция.
 */

namespace APP\plugins\generic\vestnikRules;

use APP\facades\Repo;
use APP\submission\Submission;
use Illuminate\Support\Facades\Event;
use PKP\config\Config;
use PKP\core\Core;
use PKP\observers\events\SubmissionSubmitted;
use PKP\plugins\Hook;
use PKP\submissionFile\SubmissionFile;

class Precheck
{
    public const STATE_QUEUED = 'queued';
    public const STATE_RUNNING = 'running';
    public const STATE_DONE = 'done';
    public const STATE_FAILED = 'failed';
    public const STATE_UNAVAILABLE = 'unavailable';

    /** Пауза между опросами контейнера и предел ожидания, секунды. */
    public const POLL_SECONDS = 10;
    public const GIVE_UP_SECONDS = 240;

    private const DOCX_MIME = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    private static ?\Closure $apiFactory = null;

    public function __construct(private VestnikRulesPlugin $plugin)
    {
    }

    /** Подмена клиента в тестах; null возвращает настоящий. */
    public static function useApi(?\Closure $factory): void
    {
        self::$apiFactory = $factory;
    }

    public static function api(): CheckerApi
    {
        return self::$apiFactory ? (self::$apiFactory)() : new PrecheckClient();
    }

    public function register(): void
    {
        Event::listen(SubmissionSubmitted::class, function (SubmissionSubmitted $event): void {
            $this->enqueue($event->submission);
        });
        Hook::add('SubmissionFile::add', $this->onFileAdded(...));
    }

    /** Новый файл основной подачи уже поданной статьи: проверить заново. */
    public function onFileAdded(string $hookName, array $args): bool
    {
        /** @var SubmissionFile $file */
        $file = $args[0];
        if ((int) $file->getData('fileStage') !== SubmissionFile::SUBMISSION_FILE_SUBMISSION) {
            return Hook::CONTINUE;
        }
        $submission = Repo::submission()->get((int) $file->getData('submissionId'));
        if ($submission && !$submission->getData('submissionProgress')) {
            $this->enqueue($submission);
        }
        return Hook::CONTINUE;
    }

    public function enqueue(Submission $submission): void
    {
        if (!$this->plugin->getEnabled((int) $submission->getData('contextId'))) {
            return;
        }
        Repo::submission()->edit($submission, [
            VestnikRulesPlugin::PRECHECK_STATE => self::STATE_QUEUED,
            VestnikRulesPlugin::PRECHECK_CHECK_ID => null,
            VestnikRulesPlugin::PRECHECK_STARTED => null,
            VestnikRulesPlugin::PRECHECK_DATE => Core::getCurrentDate(),
        ]);
        PrecheckJob::dispatch((int) $submission->getId());
    }

    /** Сохранённый отчёт или null. */
    public static function report(Submission $submission): ?array
    {
        $json = $submission->getData(VestnikRulesPlugin::PRECHECK_REPORT);
        $report = $json ? json_decode((string) $json, true) : null;
        return is_array($report) ? $report : null;
    }

    /**
     * Сведения для checker: раздел, язык подачи и всё, что надо вырезать из
     * текста (имена авторов во всех языках и формах, аффилиации, e-mail).
     *
     * @return array{section: string, locale: string, redact_terms: string[]}
     */
    public static function buildMeta(Submission $submission): array
    {
        $publication = $submission->getCurrentPublication();
        $locale = (string) $submission->getData('locale');
        $terms = [];
        foreach ($publication?->getData('authors') ?? [] as $author) {
            $given = (array) ($author->getData('givenName') ?? []);
            $family = (array) ($author->getData('familyName') ?? []);
            foreach (array_unique(array_merge(array_keys($given), array_keys($family))) as $l) {
                $g = trim((string) ($given[$l] ?? ''));
                $f = trim((string) ($family[$l] ?? ''));
                array_push($terms, trim("$f $g"), trim("$g $f"), $f, $g);
            }
            $affiliation = $author->getData('affiliation');
            foreach ((array) $affiliation as $text) {
                $terms[] = trim((string) $text);
            }
            $terms[] = trim((string) $author->getEmail());
        }
        $section = $publication ? Repo::section()->get((int) $publication->getData('sectionId'))?->getLocalizedTitle() : null;
        return [
            'section' => (string) $section,
            'locale' => in_array($locale, ['ru', 'kk', 'en'], true) ? $locale : 'ru',
            'redact_terms' => array_values(array_unique(array_filter($terms, fn ($t) => mb_strlen($t) >= 2))),
        ];
    }

    /** Последний DOCX основной подачи: абсолютный путь или null. */
    public static function findDocx(Submission $submission): ?string
    {
        $file = Repo::submissionFile()->getCollector()
            ->filterBySubmissionIds([$submission->getId()])
            ->filterByFileStages([SubmissionFile::SUBMISSION_FILE_SUBMISSION])
            ->getMany()
            ->filter(fn ($f) => $f->getData('mimetype') === self::DOCX_MIME
                || str_ends_with(strtolower((string) $f->getData('path')), '.docx'))
            ->sortByDesc(fn ($f) => $f->getData('createdAt'))
            ->first();
        if (!$file || !$file->getData('path')) {
            return null;
        }
        $path = rtrim((string) Config::getVar('files', 'files_dir'), '/') . '/' . $file->getData('path');
        return is_readable($path) ? $path : null;
    }

    /**
     * Вердикт по замечаниям, которые редактор не скрыл: те же пороги, что у
     * сервиса проверки (критичное или три замечания - доработка). Если редактор
     * скрыл лишнее, статья может стать готовой к антиплагиату.
     */
    public static function effectiveVerdict(Submission $submission): string
    {
        $report = self::report($submission);
        if (!$report) {
            return '';
        }
        $dismissed = json_decode((string) $submission->getData(VestnikRulesPlugin::PRECHECK_DISMISSED), true) ?: [];
        $critical = 0;
        $warnings = 0;
        foreach ($report['findings'] ?? [] as $finding) {
            if (isset($dismissed[PrecheckHandler::findingKey($finding)])) {
                continue;
            }
            $critical += ($finding['level'] ?? '') === 'critical' ? 1 : 0;
            $warnings += ($finding['level'] ?? '') === 'warning' ? 1 : 0;
        }
        if ($critical || $warnings >= 3) {
            return 'rework';
        }
        return !empty($report['complete']) ? 'ready' : 'human';
    }

    /** Отчёт «нужен взгляд человека», когда проверять нечего (нет DOCX). */
    public static function humanReport(string $reason): array
    {
        return [
            'rules_version' => null,
            'verdict' => 'human',
            'complete' => false,
            'findings' => [],
            'references' => [],
            'feedback_draft' => null,
            'feedback_locale' => 'ru',
            'reason' => $reason,
        ];
    }
}
