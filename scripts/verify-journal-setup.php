<?php
/** Verify the five independent journals after seeding; read-only. */
require(dirname(__FILE__) . '/bootstrap.php');

use APP\core\Application;
use APP\facades\Repo;
use APP\plugins\generic\staticPages\classes\StaticPagesDAO;
use Illuminate\Support\Facades\DB;
use PKP\cliTool\CommandLineTool;
use PKP\db\DAORegistry;
use PKP\navigationMenu\NavigationMenuItem;

class VerifyJournalSetupTool extends CommandLineTool
{
    public function execute()
    {
        $rows = json_decode(file_get_contents(dirname(__FILE__) . '/journals.json'), true, 512, JSON_THROW_ON_ERROR)['journals'];
        $journalDao = DAORegistry::getDAO('JournalDAO');
        $genreDao = DAORegistry::getDAO('GenreDAO');
        $formDao = DAORegistry::getDAO('ReviewFormDAO');
        $pageDao = new StaticPagesDAO();
        foreach ($rows as $row) {
            $path = $row['path'];
            $journal = $journalDao->getByPath($path);
            if (!$journal || !$journal->getData('enabled')) {
                throw new RuntimeException("Missing journal {$path}");
            }
            $id = $journal->getId();
            if ($journal->getData('contactEmail') !== $row['contactEmail'] || !$journal->getData('contactName')) {
                throw new RuntimeException("Missing editorial contact in {$path}");
            }
            foreach (['ru', 'kk', 'en'] as $locale) {
                foreach (['description', 'about', 'authorGuidelines', 'privacyStatement', 'submissionChecklist', 'reviewGuidelines', 'authorInformation', 'readerInformation', 'librarianInformation'] as $key) {
                    if (!$journal->getData($key, $locale)) {
                        throw new RuntimeException("Missing {$path}/{$locale}/{$key}");
                    }
                }
                foreach (['authorInformation', 'readerInformation', 'librarianInformation'] as $key) {
                    if (str_contains($journal->getData($key, $locale), 'localhost')) {
                        throw new RuntimeException("Localhost link in {$path}/{$locale}/{$key}");
                    }
                }
            }
            foreach (['defaultReviewMode' => 2, 'numWeeksPerReview' => 4, 'numWeeksPerResponse' => 2, 'numReviewsPerSubmission' => 2] as $key => $value) {
                if ((int) $journal->getData($key) !== $value) {
                    throw new RuntimeException("Wrong {$path}/{$key}");
                }
            }
            if ($journal->getData('themePluginPath') !== 'vestnik') {
                throw new RuntimeException("Wrong theme in {$path}");
            }
            if (!$journal->getData('enableEnrollmentMasthead')
                || $journal->getData('enableEnrollmentMastheadReviewers') === null
                || $journal->getData('enableEnrollmentMastheadReviewers')) {
                throw new RuntimeException("Wrong editorial masthead visibility in {$path}");
            }
            if (!DB::table('plugin_settings')->where('context_id', $id)->where('plugin_name', 'vestnikthemeplugin')
                ->where('setting_name', 'enabled')->where('setting_value', '1')->exists()) {
                throw new RuntimeException("Theme not enabled in {$path}");
            }
            $forms = $formDao->getByAssocId(Application::getContextAssocType(), $id)->toArray();
            if (count($forms) !== 1 || !$forms[0]->getActive()) {
                throw new RuntimeException("Wrong review forms for {$path}");
            }
            $formId = $forms[0]->getId();
            $activeSections = 0;
            foreach (Repo::section()->getCollector()->filterByContextIds([$id])->getMany() as $section) {
                if ($section->getData('isInactive')) {
                    continue;
                }
                $activeSections++;
                if ((int) $section->getData('reviewFormId') !== $formId) {
                    throw new RuntimeException("Unassigned review form in {$path}");
                }
            }
            if ($activeSections !== 6) {
                throw new RuntimeException("Wrong section count in {$path}");
            }
            foreach (['PDFVERSION', 'SUPERVISORREC', 'PLAGIARISMREPORT', 'ANONYMOUSVERSION'] as $key) {
                if (!$genreDao->getByKey($key, $id)) {
                    throw new RuntimeException("Missing genre {$path}/{$key}");
                }
            }
            // «Цели и тематика» и «Проверка оригинальности» удалены: их адреса
            // переадресуют на «О журнале» и «Редакционную политику».
            foreach (['aims-and-scope', 'originality-check', 'reviewer-instructions', 'how-to-submit'] as $retiredPath) {
                if ($pageDao->getByPath($id, $retiredPath)) {
                    throw new RuntimeException("Retired page remains in {$path}/{$retiredPath}");
                }
            }
            $policyPaths = [
                'publication-details', 'editorial-policy', 'peer-review',
                'publication-ethics',
                'open-access',
            ];
            foreach ($policyPaths as $pagePath) {
                $page = $pageDao->getByPath($id, $pagePath);
                if (!$page || !$page->getContent('ru') || !$page->getContent('kk') || !$page->getContent('en')) {
                    throw new RuntimeException("Missing page {$path}/{$pagePath}");
                }
            }
            if ($pageDao->getByPath($id, 'registration-data')) {
                throw new RuntimeException("Unverified registration data published in {$path}");
            }
            $roles = DB::table('user_groups')->where('context_id', $id)->distinct()->pluck('role_id')->all();
            if (count($roles) < 5) {
                throw new RuntimeException("Missing standard roles in {$path}");
            }
            // У «Порядка рецензирования» своего пункта нет: на него ведёт
            // «Рецензентам».
            $menuPaths = array_diff($policyPaths, ['peer-review']);
            $links = DB::table('navigation_menu_items')->where('context_id', $id)
                ->whereIn('path', array_map(fn ($path) => 'vestnik-' . $path, $menuPaths))->count();
            if ($links !== count($menuPaths)) {
                throw new RuntimeException("Missing policy links in {$path}");
            }
            // Группы меню и ссылки, которые не являются страницами политик.
            $groupLinks = DB::table('navigation_menu_items')->where('context_id', $id)
                ->whereIn('path', [
                    'vestnik-group-editorial', 'vestnik-group-information', 'vestnik-information-information',
                    'vestnik-group-reviewers', 'vestnik-information-readers', 'vestnik-information-librarians',
                ])->count();
            if ($groupLinks !== 6) {
                throw new RuntimeException("Missing menu groups or links in {$path}");
            }
            // Пункты прежних версий меню удалены seed-navigation.php.
            $retiredLinks = DB::table('navigation_menu_items')->where('context_id', $id)
                ->whereIn('path', [
                    'vestnik-aims-and-scope',
                    'vestnik-policies', 'vestnik-readers', 'vestnik-information-reviewers',
                    'vestnik-originality-check', 'vestnik-reviewer-instructions',
                    'vestnik-information-authors', 'vestnik-how-to-submit', 'vestnik-peer-review', 'vestnik-become-reviewer',
                ])->count();
            if ($retiredLinks !== 0) {
                throw new RuntimeException("Retired menu items remain in {$path}");
            }
            $menuDao = DAORegistry::getDAO('NavigationMenuDAO');
            $itemDao = DAORegistry::getDAO('NavigationMenuItemDAO');
            $assignmentDao = DAORegistry::getDAO('NavigationMenuItemAssignmentDAO');
            $menus = $menuDao->getByArea($id, 'primary')->toArray();
            if (count($menus) !== 1) {
                throw new RuntimeException("Wrong primary menu count in {$path}");
            }
            $assignments = $assignmentDao->getByMenuId($menus[0]->getId())->toArray();
            $roots = [];
            $children = [];
            foreach ($assignments as $assignment) {
                $item = $itemDao->getById($assignment->getMenuItemId());
                $key = $item->getType() === NavigationMenuItem::NMI_TYPE_REMOTE_URL ? $item->getPath() : $item->getType();
                if ($assignment->getParentId() === null) {
                    $roots[$assignment->getSequence()] = [$key, $item->getId()];
                } else {
                    $children[$assignment->getParentId()][] = $key;
                }
            }
            ksort($roots);
            // Шесть пунктов по структуре ТЗ: «О журнале» (5 подпунктов),
            // «Редакция» (3), «Информация» (4: авторам, рецензентам, читателям,
            // библиотекарям), «Текущий выпуск», «Архив», «Объявления».
            $expectedRoots = [
                'NMI_TYPE_ABOUT', 'vestnik-group-editorial', 'vestnik-group-information',
                'NMI_TYPE_CURRENT', 'NMI_TYPE_ARCHIVES', 'NMI_TYPE_ANNOUNCEMENTS',
            ];
            if (array_keys($roots) !== range(0, 5) || array_column($roots, 0) !== $expectedRoots) {
                throw new RuntimeException("Wrong primary navigation order in {$path}");
            }
            foreach ([0 => 5, 1 => 3, 2 => 4, 3 => 0, 4 => 0, 5 => 0] as $rootIndex => $count) {
                if (count($children[$roots[$rootIndex][1]] ?? []) !== $count) {
                    throw new RuntimeException("Wrong submenu size in {$path} at {$rootIndex}");
                }
            }
            echo "{$path}: 6 sections, form {$formId}, " . count($policyPaths) . " policy pages, theme and 6-item menu, " . count($roles) . " role types OK\n";
        }
        $site = DAORegistry::getDAO('SiteDAO')->getSite();
        if ($site->getData('themePluginPath') !== 'vestnik' || !$site->getData('title', 'ru')) {
            throw new RuntimeException('Site portal title or theme missing');
        }
        // Рецензенты - только по заявке (seed-registration.php): записаться самому нельзя.
        $selfReviewer = DB::table('user_groups')->where('role_id', 4096)->where('permit_self_registration', 1)->count();
        if ($selfReviewer !== 0) {
            throw new RuntimeException("Reviewer self-registration is on in {$selfReviewer} groups");
        }
        echo "Five journals verified\n";
    }
}

$tool = new VerifyJournalSetupTool($argv ?? []);
$tool->execute();
