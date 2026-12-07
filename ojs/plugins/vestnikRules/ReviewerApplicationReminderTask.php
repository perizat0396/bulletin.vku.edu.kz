<?php

/**
 * @file plugins/generic/vestnikRules/ReviewerApplicationReminderTask.php
 *
 * Напоминание редакции серии о заявках в рецензенты, которые ждут решения
 * дольше 7 дней: одно письмо на серию, не чаще раза в 7 дней (отметка
 * reminded_at у заявок).
 *
 * @class ReviewerApplicationReminderTask
 */

namespace APP\plugins\generic\vestnikRules;

use PKP\core\Core;
use PKP\facades\Locale;
use PKP\scheduledTask\ScheduledTask;

class ReviewerApplicationReminderTask extends ScheduledTask
{
    public const WAIT_DAYS = 7;

    public function getName(): string
    {
        return 'Vestnik reviewer application reminders';
    }

    protected function executeActions(): bool
    {
        $border = date('Y-m-d H:i:s', time() - self::WAIT_DAYS * 86400);
        $due = ReviewerApplications::table()
            ->where('status', ReviewerApplications::PENDING)
            ->where('created_at', '<', $border)
            ->where(fn ($query) => $query->whereNull('reminded_at')->orWhere('reminded_at', '<', $border))
            ->orderBy('application_id')
            ->get()
            ->groupBy('context_id');
        foreach ($due as $applications) {
            SendReviewerApplicationMail::dispatch('reminder', (int) $applications->first()->application_id, Locale::getLocale());
            ReviewerApplications::table()
                ->whereIn('application_id', $applications->pluck('application_id'))
                ->update(['reminded_at' => Core::getCurrentDate()]);
        }
        return true;
    }
}
