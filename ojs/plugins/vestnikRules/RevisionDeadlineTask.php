<?php

/**
 * @file plugins/generic/vestnikRules/RevisionDeadlineTask.php
 *
 * Плановая задача: напоминания и отклонения по сроку исправлений
 * (RevisionDeadlines).
 *
 * @class RevisionDeadlineTask
 */

namespace APP\plugins\generic\vestnikRules;

use DateTimeImmutable;
use PKP\plugins\PluginRegistry;
use PKP\scheduledTask\ScheduledTask;
use PKP\scheduledTask\ScheduledTaskHelper;

class RevisionDeadlineTask extends ScheduledTask
{
    public function getName(): string
    {
        return 'Vestnik: revision deadlines';
    }

    protected function executeActions(): bool
    {
        $plugin = PluginRegistry::getPlugin('generic', 'vestnikrulesplugin');
        if (!$plugin instanceof VestnikRulesPlugin) {
            return true;
        }
        $done = (new RevisionDeadlines($plugin))->run(new DateTimeImmutable());
        if ($done['reminded'] || $done['declined']) {
            $this->addExecutionLogEntry(sprintf(
                'Reminded: %s; declined: %s',
                implode(', ', $done['reminded']) ?: '-',
                implode(', ', $done['declined']) ?: '-'
            ), ScheduledTaskHelper::SCHEDULED_TASK_MESSAGE_TYPE_NOTICE);
        }
        foreach ($done['errors'] as $error) {
            $this->addExecutionLogEntry($error, ScheduledTaskHelper::SCHEDULED_TASK_MESSAGE_TYPE_ERROR);
        }
        return !$done['errors'];
    }
}
