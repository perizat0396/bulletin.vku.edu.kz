<?php

/**
 * @file plugins/generic/vestnikRules/IssuePdfTask.php
 *
 * Плановая задача: PDF всего выпуска (IssuePdf).
 *
 * @class IssuePdfTask
 */

namespace APP\plugins\generic\vestnikRules;

use PKP\plugins\PluginRegistry;
use PKP\scheduledTask\ScheduledTask;
use PKP\scheduledTask\ScheduledTaskHelper;

class IssuePdfTask extends ScheduledTask
{
    public function getName(): string
    {
        return 'Vestnik: issue PDF';
    }

    protected function executeActions(): bool
    {
        $plugin = PluginRegistry::getPlugin('generic', 'vestnikrulesplugin');
        if (!$plugin instanceof VestnikRulesPlugin) {
            return true;
        }
        $done = (new IssuePdf($plugin))->run();
        if ($done['built'] || $done['removed']) {
            $this->addExecutionLogEntry(sprintf(
                'Built: %s; removed: %s',
                implode(', ', $done['built']) ?: '-',
                implode(', ', $done['removed']) ?: '-'
            ), ScheduledTaskHelper::SCHEDULED_TASK_MESSAGE_TYPE_NOTICE);
        }
        foreach ($done['errors'] as $error) {
            $this->addExecutionLogEntry($error, ScheduledTaskHelper::SCHEDULED_TASK_MESSAGE_TYPE_ERROR);
        }
        return !$done['errors'];
    }
}
