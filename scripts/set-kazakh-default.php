<?php
/**
 * Казахский - основной язык портала и всех серий и первый в списке языков.
 * Было: основной ru, порядок ["ru","kk","en"].
 *   php tools/set-kazakh-default.php
 */
require(dirname(__FILE__) . '/bootstrap.php');

use Illuminate\Support\Facades\DB;

$order = json_encode(['kk', 'ru', 'en']);

DB::table('site')->update(['primary_locale' => 'kk', 'supported_locales' => $order]);
echo "site: kk, {$order}\n";

$n = DB::table('journals')->update(['primary_locale' => 'kk']);
echo "journals: primary kk ({$n})\n";

$n = DB::table('journal_settings')
    ->whereIn('setting_name', ['supportedLocales', 'supportedFormLocales', 'supportedSubmissionLocales'])
    ->update(['setting_value' => $order]);
echo "journal_settings: {$n} rows -> {$order}\n";
