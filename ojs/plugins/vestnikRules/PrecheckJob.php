<?php

/**
 * @file plugins/generic/vestnikRules/PrecheckJob.php
 *
 * Фоновое задание автопроверки в две фазы, чтобы укладываться во время задания
 * очереди (--timeout=120): первое выполнение отправляет файл, следующие
 * короткие опросы возвращаются в очередь с паузой, пока отчёт не будет готов.
 */

namespace APP\plugins\generic\vestnikRules;

use APP\facades\Repo;
use PKP\core\Core;
use PKP\jobs\BaseJob;

class PrecheckJob extends BaseJob
{
    public $tries = 1;

    public function __construct(public int $submissionId)
    {
        parent::__construct();
    }

    public function handle(): void
    {
        $submission = Repo::submission()->get($this->submissionId);
        if (!$submission) {
            return;
        }
        $state = $submission->getData(VestnikRulesPlugin::PRECHECK_STATE);
        if (in_array($state, [Precheck::STATE_DONE, Precheck::STATE_FAILED, Precheck::STATE_UNAVAILABLE], true)) {
            return; // повторное задание для уже завершённой проверки
        }
        $checkId = (string) $submission->getData(VestnikRulesPlugin::PRECHECK_CHECK_ID);
        $checkId === '' ? $this->start($submission) : $this->poll($submission, $checkId);
    }

    private function start($submission): void
    {
        $path = Precheck::findDocx($submission);
        if ($path === null) {
            $this->store($submission, Precheck::STATE_DONE, Precheck::humanReport('no_docx'));
            return;
        }
        try {
            $id = Precheck::api()->submit($path, Precheck::buildMeta($submission));
        } catch (PrecheckUnavailable $e) {
            $this->setState($submission, Precheck::STATE_UNAVAILABLE);
            return;
        }
        Repo::submission()->edit($submission, [
            VestnikRulesPlugin::PRECHECK_STATE => Precheck::STATE_RUNNING,
            VestnikRulesPlugin::PRECHECK_CHECK_ID => $id,
            VestnikRulesPlugin::PRECHECK_STARTED => (string) time(),
        ]);
        static::dispatch($this->submissionId)->delay(Precheck::POLL_SECONDS);
    }

    private function poll($submission, string $checkId): void
    {
        try {
            $answer = Precheck::api()->fetch($checkId);
        } catch (PrecheckUnavailable $e) {
            $this->setState($submission, Precheck::STATE_UNAVAILABLE);
            return;
        }
        if ($answer['state'] === 'done' && is_array($answer['report'])) {
            $this->store($submission, Precheck::STATE_DONE, $answer['report']);
            return;
        }
        $waited = time() - (int) $submission->getData(VestnikRulesPlugin::PRECHECK_STARTED);
        if ($answer['state'] === 'failed' || $waited > Precheck::GIVE_UP_SECONDS) {
            $this->setState($submission, Precheck::STATE_FAILED);
            return;
        }
        static::dispatch($this->submissionId)->delay(Precheck::POLL_SECONDS);
    }

    private function store($submission, string $state, array $report): void
    {
        Repo::submission()->edit($submission, [
            VestnikRulesPlugin::PRECHECK_REPORT => json_encode($report, JSON_UNESCAPED_UNICODE),
            VestnikRulesPlugin::PRECHECK_STATE => $state,
            VestnikRulesPlugin::PRECHECK_DATE => Core::getCurrentDate(),
        ]);
    }

    private function setState($submission, string $state): void
    {
        Repo::submission()->edit($submission, [
            VestnikRulesPlugin::PRECHECK_STATE => $state,
            VestnikRulesPlugin::PRECHECK_DATE => Core::getCurrentDate(),
        ]);
    }
}
