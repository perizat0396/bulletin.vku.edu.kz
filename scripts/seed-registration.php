<?php
/**
 * Настройки регистрации на уровне всего сайта (портал и пять серий).
 *
 *   php tools/seed-registration.php [--dry-run]
 */
require(dirname(__FILE__) . '/bootstrap.php');

use APP\plugins\generic\vestnikRules\ReviewerApplications;
use Illuminate\Support\Facades\DB;
use PKP\cliTool\CommandLineTool;
use PKP\db\DAORegistry;
use PKP\security\Role;

class SeedRegistrationTool extends CommandLineTool
{
    public const MIN_PASSWORD_LENGTH = 10;

    public function execute()
    {
        $dryRun = in_array('--dry-run', $this->argv, true);
        $siteDao = DAORegistry::getDAO('SiteDAO');
        $site = $siteDao->getSite();
        $journal = DAORegistry::getDAO('JournalDAO')->getByPath('tfm');
        if (!$journal || !$journal->getData('supportEmail') || !$journal->getData('supportName')) {
            throw new RuntimeException('Series tfm or its support email is missing');
        }

        $changes = [];
        if ((int) $site->getData('minPasswordLength') !== self::MIN_PASSWORD_LENGTH) {
            $site->setData('minPasswordLength', self::MIN_PASSWORD_LENGTH);
            $changes[] = 'minimum password length ' . self::MIN_PASSWORD_LENGTH;
        }
        foreach ($site->getSupportedLocales() as $locale) {
            if ($site->getData('contactEmail', $locale) !== $journal->getData('supportEmail')) {
                $site->setData('contactEmail', $journal->getData('supportEmail'), $locale);
                $changes[] = "portal sender address [{$locale}]";
            }
            $name = $journal->getData('supportName');
            if ($site->getData('contactName', $locale) !== $name) {
                $site->setData('contactName', $name, $locale);
                $changes[] = "portal sender name [{$locale}]";
            }
        }
        $pluginEnabled = (bool) DB::table('plugin_settings')
            ->where('plugin_name', 'vestnikrulesplugin')
            ->whereNull('context_id')
            ->where('setting_name', 'enabled')
            ->value('setting_value');
        if (!$pluginEnabled) {
            $changes[] = 'vestnikRules on the portal';
        }
        // Группы «Рецензент», куда пока можно записаться самому.
        $selfReviewerGroups = DB::table('user_groups')
            ->where('role_id', Role::ROLE_ID_REVIEWER)
            ->where('permit_self_registration', 1)
            ->pluck('user_group_id');
        if ($selfReviewerGroups->isNotEmpty()) {
            $changes[] = 'reviewer self-registration off in ' . $selfReviewerGroups->count() . ' groups';
        }
        $tableMissing = !DB::getSchemaBuilder()->hasTable(ReviewerApplications::TABLE);
        if ($tableMissing) {
            $changes[] = 'reviewer applications table';
        }

        if (!$changes) {
            echo "Registration settings already in place\n";
            return;
        }
        echo ($dryRun ? 'Would change: ' : 'Changed: ') . implode(', ', $changes) . "\n";
        if ($dryRun) {
            return;
        }
        $siteDao->updateObject($site);
        if ($selfReviewerGroups->isNotEmpty()) {
            DB::table('user_groups')->whereIn('user_group_id', $selfReviewerGroups)->update(['permit_self_registration' => 0]);
        }
        if ($tableMissing) {
            ReviewerApplications::ensureTable();
        }
        if (!$pluginEnabled) {
            DB::table('plugin_settings')->updateOrInsert(
                // Настройки уровня сайта в OJS 3.5 - с пустым context_id.
                ['plugin_name' => 'vestnikrulesplugin', 'context_id' => null, 'setting_name' => 'enabled'],
                ['setting_value' => '1', 'setting_type' => 'bool']
            );
        }
    }
}

(new SeedRegistrationTool($argv ?? []))->execute();
