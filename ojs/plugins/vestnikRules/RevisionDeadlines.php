<?php

/**
 * @file plugins/generic/vestnikRules/RevisionDeadlines.php
 *
 * Срок на исправления: «На каждом этапе авторам предоставляется 5 рабочих дней
 * для внесения исправлений. При несоблюдении срока материал отклоняется»
 * (требования к статьям).
 *
 * @class RevisionDeadlines
 */

namespace APP\plugins\generic\vestnikRules;

use APP\core\Application;
use APP\facades\Repo;
use APP\submission\Submission;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use PKP\core\Core;
use PKP\decision\Decision;
use PKP\security\Role;
use PKP\stageAssignment\StageAssignment;
use PKP\submission\reviewRound\ReviewRound;
use PKP\submissionFile\SubmissionFile;

class RevisionDeadlines
{
    /** Рабочих дней на исправления. */
    public const WORKING_DAYS = 5;

    /**
     * Нерабочие праздники Казахстана с постоянной датой (месяц-день).
     */
    public const HOLIDAYS = [
        '01-01', '01-02', '01-07', '03-08', '03-21', '03-22', '03-23',
        '05-01', '05-07', '05-09', '07-06', '08-30', '10-25', '12-16',
    ];

    /** Дополнительные нерабочие дни конкретного года, ГГГГ-ММ-ДД. */
    public const EXTRA_HOLIDAYS = [
        '2026-05-27', // Курбан айт
    ];

    public const KIND_ORIGINALITY = 'originality';
    public const KIND_REVISIONS = 'revisions';

    /** @var array<int, array<string, true>> нерабочие будни по годам */
    private static array $daysOff = [];

    public function __construct(private VestnikRulesPlugin $plugin)
    {
    }

    public static function isWorkingDay(DateTimeImmutable $day): bool
    {
        if ((int) $day->format('N') > 5) {
            return false;
        }
        $year = (int) $day->format('Y');
        self::$daysOff[$year] ??= self::daysOff($year);
        return !isset(self::$daysOff[$year][$day->format('Y-m-d')]);
    }

    /**
     * Нерабочие будни года: праздники, перенесённые с выходных праздники и
     * дополнительные дни.
     *
     * @return array<string, true>
     */
    private static function daysOff(int $year): array
    {
        $off = [];
        foreach (self::EXTRA_HOLIDAYS as $date) {
            $off[$date] = true;
        }
        // Праздники идут подряд группами (21-23 марта). Сколько дней группы
        // выпало на выходные, столько будних дней после неё нерабочие.
        $moved = 0;
        foreach (self::HOLIDAYS as $monthDay) {
            $day = new DateTimeImmutable("{$year}-{$monthDay}");
            if ((int) $day->format('N') <= 5) {
                $off[$day->format('Y-m-d')] = true;
            } else {
                $moved++;
            }
            $groupEnds = !in_array($day->modify('+1 day')->format('m-d'), self::HOLIDAYS, true);
            for ($next = $day; $groupEnds && $moved > 0;) {
                $next = $next->modify('+1 day');
                if ((int) $next->format('N') <= 5 && !isset($off[$next->format('Y-m-d')])) {
                    $off[$next->format('Y-m-d')] = true;
                    $moved--;
                }
            }
        }
        return $off;
    }

    /**
     * Последний день срока: пятый рабочий день после дня начала.
     * День начала не считается, весь последний день автору доступен.
     */
    public static function deadline(DateTimeImmutable $start): DateTimeImmutable
    {
        $day = $start->setTime(0, 0);
        for ($count = 0; $count < self::WORKING_DAYS;) {
            $day = $day->modify('+1 day');
            if (self::isWorkingDay($day)) {
                $count++;
            }
        }
        return $day;
    }

    /**
     * Материалы журнала, по которым сейчас идёт срок.
     *
     * @return array<int, array{submission: Submission, kind: string, start: DateTimeImmutable, deadline: DateTimeImmutable, roundId: ?int}>
     */
    public function running(int $contextId): array
    {
        $result = [];
        $submissions = Repo::submission()->getCollector()
            ->filterByContextIds([$contextId])
            ->filterByStatus([Submission::STATUS_QUEUED])
            ->filterByStageIds([WORKFLOW_STAGE_ID_SUBMISSION, WORKFLOW_STAGE_ID_EXTERNAL_REVIEW])
            ->getMany();
        foreach ($submissions as $submission) {
            if ($submission->getData('submissionProgress')) {
                continue;
            }
            $item = (int) $submission->getData('stageId') === WORKFLOW_STAGE_ID_SUBMISSION
                ? $this->originalityDeadline($submission)
                : $this->revisionsDeadline($submission);
            if ($item) {
                $result[$submission->getId()] = $item + ['submission' => $submission];
            }
        }
        return $result;
    }

    /** Проверка не пройдена, автор ещё не ответил. */
    private function originalityDeadline(Submission $submission): ?array
    {
        if ($submission->getData(VestnikRulesPlugin::ORIGINALITY_STATUS) !== VestnikRulesPlugin::STATUS_FAILED
                || !$submission->getData(VestnikRulesPlugin::ORIGINALITY_DATE)) {
            return null;
        }
        $start = new DateTimeImmutable($submission->getData(VestnikRulesPlugin::ORIGINALITY_DATE));
        $answered = DB::table('notes as n')
            ->join('queries as q', 'q.query_id', '=', 'n.assoc_id')
            ->where('n.assoc_type', Application::ASSOC_TYPE_QUERY)
            ->where('q.assoc_type', Application::ASSOC_TYPE_SUBMISSION)
            ->where('q.assoc_id', $submission->getId())
            ->whereIn('n.user_id', $this->authorIds($submission))
            ->where('n.date_created', '>', $start->format('Y-m-d H:i:s'))
            ->exists();
        if ($answered) {
            return null;
        }
        return ['kind' => self::KIND_ORIGINALITY, 'start' => $start, 'deadline' => self::deadline($start), 'roundId' => null];
    }

    /** Запрошены исправления по итогам рецензирования, новой версии нет. */
    private function revisionsDeadline(Submission $submission): ?array
    {
        $round = DB::table('review_rounds')
            ->where('submission_id', $submission->getId())
            ->where('stage_id', WORKFLOW_STAGE_ID_EXTERNAL_REVIEW)
            ->orderByDesc('round')
            ->first();
        if (!$round || !in_array((int) $round->status, [
            ReviewRound::REVIEW_ROUND_STATUS_REVISIONS_REQUESTED,
            ReviewRound::REVIEW_ROUND_STATUS_RESUBMIT_FOR_REVIEW,
        ], true)) {
            return null;
        }
        $decided = DB::table('edit_decisions')
            ->where('review_round_id', $round->review_round_id)
            ->whereIn('decision', [Decision::PENDING_REVISIONS, Decision::RESUBMIT])
            ->max('date_decided');
        if (!$decided) {
            return null;
        }
        // Статус раунда OJS пересчитывает не всегда сразу: смотрим и на сами файлы.
        $uploaded = DB::table('review_round_files as r')
            ->join('submission_files as f', 'f.submission_file_id', '=', 'r.submission_file_id')
            ->where('r.review_round_id', $round->review_round_id)
            ->where('f.file_stage', SubmissionFile::SUBMISSION_FILE_REVIEW_REVISION)
            ->where('f.created_at', '>', $decided)
            ->exists();
        if ($uploaded) {
            return null;
        }
        $start = new DateTimeImmutable($decided);
        return ['kind' => self::KIND_REVISIONS, 'start' => $start, 'deadline' => self::deadline($start), 'roundId' => (int) $round->review_round_id];
    }

    /**
     * Напоминания и отклонения на момент $now. Журналы и материалы можно
     * ограничить: так проверка на временных данных не трогает настоящие.
     *
     * @return array{reminded: int[], declined: int[], errors: string[]}
     */
    public function run(DateTimeImmutable $now, ?array $contextIds = null, ?array $submissionIds = null): array
    {
        $done = ['reminded' => [], 'declined' => [], 'errors' => []];
        $today = $now->setTime(0, 0);
        $contexts = Application::getContextDAO()->getAll(true)->toArray();
        foreach ($contexts as $context) {
            if ($contextIds !== null && !in_array((int) $context->getId(), $contextIds, true)) {
                continue;
            }
            if (!$this->plugin->getEnabled((int) $context->getId())) {
                continue;
            }
            foreach ($this->running((int) $context->getId()) as $id => $item) {
                if ($submissionIds !== null && !in_array($id, $submissionIds, true)) {
                    continue;
                }
                try {
                    if ($today > $item['deadline']) {
                        $this->decline($item);
                        $done['declined'][] = $id;
                    } elseif ($today == $item['deadline'] && $this->remind($item)) {
                        $done['reminded'][] = $id;
                    }
                } catch (\Throwable $error) {
                    $done['errors'][] = "#{$id}: " . $error->getMessage();
                }
            }
        }
        return $done;
    }

    /** Напоминание в последний день, один раз на каждый срок. */
    private function remind(array $item): bool
    {
        $submission = $item['submission'];
        $mark = $item['kind'] . ' ' . $item['start']->format('Y-m-d H:i:s');
        if ($submission->getData(VestnikRulesPlugin::DEADLINE_REMINDED) === $mark) {
            return false;
        }
        $editor = $this->decidingEditor($submission);
        if (!$editor) {
            throw new \RuntimeException('no editor assigned');
        }
        Repo::submission()->edit($submission, [VestnikRulesPlugin::DEADLINE_REMINDED => $mark]);
        $this->plugin->notifyAuthors(
            $submission,
            'deadline.remind.' . $item['kind'],
            ['deadline' => $item['deadline']->format('d.m.Y'), 'days' => self::WORKING_DAYS],
            '',
            $editor
        );
        return true;
    }

    /** Отклонение по истечении срока: решение OJS от имени редактора. */
    private function decline(array $item): void
    {
        $submission = $item['submission'];
        $editor = $this->decidingEditor($submission);
        if (!$editor) {
            throw new \RuntimeException('no editor assigned');
        }
        $code = $item['kind'] === self::KIND_ORIGINALITY ? Decision::INITIAL_DECLINE : Decision::DECLINE;
        $props = [
            'decision' => $code,
            'submissionId' => $submission->getId(),
            'editorId' => $editor->getId(),
            'stageId' => (int) $submission->getData('stageId'),
            'dateDecided' => Core::getCurrentDate(),
        ];
        if ($item['roundId']) {
            $props['reviewRoundId'] = $item['roundId'];
        }
        $context = Application::getContextDAO()->getById((int) $submission->getData('contextId'));
        $errors = Repo::decision()->validate($props, Repo::decision()->getDecisionType($code), $submission, $context);
        if ($errors) {
            throw new \RuntimeException(json_encode($errors, JSON_UNESCAPED_UNICODE));
        }
        Repo::decision()->add(Repo::decision()->newDataObject($props));
        $this->plugin->notifyAuthors(
            Repo::submission()->get($submission->getId()),
            'deadline.declined.' . $item['kind'],
            ['deadline' => $item['deadline']->format('d.m.Y'), 'days' => self::WORKING_DAYS],
            '',
            $editor
        );
    }

    /** Редактор, который принимает решения по материалу: назначенный, иначе любой главный редактор журнала. */
    private function decidingEditor(Submission $submission): ?\PKP\user\User
    {
        $userId = StageAssignment::withSubmissionIds([$submission->getId()])
            ->withStageIds([(int) $submission->getData('stageId')])
            ->withRoleIds([Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR])
            ->withRecommendOnly(false)
            ->orderBy('stage_assignment_id')
            ->value('user_id');
        if (!$userId) {
            $userId = DB::table('user_user_groups as u')
                ->join('user_groups as g', 'g.user_group_id', '=', 'u.user_group_id')
                ->where('g.context_id', $submission->getData('contextId'))
                ->where('g.role_id', Role::ROLE_ID_MANAGER)
                ->orderBy('u.user_id')
                ->value('u.user_id');
        }
        return $userId ? Repo::user()->get((int) $userId) : null;
    }

    /** @return int[] */
    private function authorIds(Submission $submission): array
    {
        return StageAssignment::withSubmissionIds([$submission->getId()])
            ->withRoleIds([Role::ROLE_ID_AUTHOR])
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
