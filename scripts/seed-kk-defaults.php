<?php
/**
 * Казахские тексты, которые OJS при установке записал в базу как ##ключ##: в
 * казахском переводе OJS 3.5.0-6 этих строк нет, и вместо текста в базу легли
 * сами ключи.
 *
 *   docker cp scripts/seed-kk-defaults.php vestnik_ojs_app:/var/www/html/tools/
 *   docker exec vestnik_ojs_app php /var/www/html/tools/seed-kk-defaults.php
 */
require(dirname(__FILE__) . '/bootstrap.php');

use Gettext\Loader\PoLoader;
use Illuminate\Support\Facades\DB;
use PKP\cliTool\CommandLineTool;

class SeedKkDefaultsTool extends CommandLineTool
{
    private const OVERRIDES = '/var/www/html/plugins/generic/vestnikRules/locale-overrides/kk/overrides.po';

    /** Настройка журнала => ключ перевода. */
    private const HELP = [
        'beginSubmissionHelp' => 'default.submission.step.beforeYouBegin',
        'contributorsHelp' => 'default.submission.step.contributors',
        'detailsHelp' => 'default.submission.step.details',
        'forTheEditorsHelp' => 'default.submission.step.forTheEditors',
        'reviewHelp' => 'default.submission.step.review',
        'reviewerSuggestionsHelp' => 'default.submission.step.reviewerSuggestions',
        'uploadFilesHelp' => 'default.submission.step.uploadFiles',
    ];

    public function execute()
    {
        $kk = [];
        foreach ((new PoLoader())->loadFile(self::OVERRIDES) as $translation) {
            $kk[$translation->getOriginal()] = $translation->getTranslation();
        }

        $changed = 0;
        $rows = DB::table('journal_settings')->where('locale', 'kk')
            ->whereIn('setting_name', array_keys(self::HELP))
            ->where('setting_value', 'like', '%##%')->get();
        foreach ($rows as $row) {
            $text = $kk[self::HELP[$row->setting_name]] ?? null;
            if (!$text) {
                throw new RuntimeException('No Kazakh text for ' . self::HELP[$row->setting_name]);
            }
            $name = DB::table('journal_settings')->where('journal_id', $row->journal_id)
                ->where('setting_name', 'name')->where('locale', 'kk')->value('setting_value');
            // Ссылка на правила подачи - та же, что в русской подсказке серии.
            $ru = (string) DB::table('journal_settings')->where('journal_id', $row->journal_id)
                ->where('setting_name', $row->setting_name)->where('locale', 'ru')->value('setting_value');
            $guidelines = preg_match('/href="([^"]+)"/', $ru, $match) ? $match[1] : '';
            $value = str_replace(['{$contextName}', '{$submissionGuidelinesUrl}'], [(string) $name, $guidelines], $text);
            DB::table('journal_settings')->where('journal_id', $row->journal_id)
                ->where('setting_name', $row->setting_name)->where('locale', 'kk')
                ->update(['setting_value' => $value]);
            $changed++;
        }

        $groups = DB::table('user_group_settings')->where('locale', 'kk')->where('setting_value', 'like', '##%##')->get();
        foreach ($groups as $row) {
            $key = trim($row->setting_value, '#');
            $text = $kk[$key] ?? null;
            if (!$text) {
                throw new RuntimeException("No Kazakh text for {$key}");
            }
            DB::table('user_group_settings')->where('user_group_id', $row->user_group_id)
                ->where('setting_name', $row->setting_name)->where('locale', 'kk')
                ->update(['setting_value' => $text]);
            $changed++;
        }

        $left = DB::table('journal_settings')->where('locale', 'kk')->where('setting_value', 'like', '%##%')->count()
            + DB::table('user_group_settings')->where('locale', 'kk')->where('setting_value', 'like', '##%')->count();
        echo "Kazakh defaults fixed: {$changed}, left with ##: {$left}\n";
        if ($left) {
            exit(1);
        }
    }
}

(new SeedKkDefaultsTool($argv ?? []))->execute();
