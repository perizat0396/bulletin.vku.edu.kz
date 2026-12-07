<?php
/** Configure the five public journal menus and activate the shared theme.
 *  php tools/seed-navigation.php [tools/journals.json] [--dry-run]
 */
require(dirname(__FILE__) . '/bootstrap.php');

use APP\core\Application;
use PKP\cliTool\CommandLineTool;
use PKP\config\Config;
use PKP\db\DAORegistry;
use PKP\navigationMenu\NavigationMenuItem;
use PKP\plugins\PluginRegistry;

class SeedNavigationTool extends CommandLineTool
{
    public function execute()
    {
        $jsonPath = $this->argv[0] ?? dirname(__FILE__) . '/journals.json';
        $dryRun = in_array('--dry-run', $this->argv, true);
        $rows = json_decode(file_get_contents($jsonPath), true, 512, JSON_THROW_ON_ERROR)['journals'];
        if (count($rows) !== 5 || !is_dir(dirname(__FILE__) . '/../plugins/themes/vestnik')) {
            throw new RuntimeException('Expected five journals and the vestnik theme');
        }
        $journalDao = DAORegistry::getDAO('JournalDAO');
        $menuDao = DAORegistry::getDAO('NavigationMenuDAO');
        $itemDao = DAORegistry::getDAO('NavigationMenuItemDAO');
        $assignmentDao = DAORegistry::getDAO('NavigationMenuItemAssignmentDAO');
        $basePath = rtrim(parse_url(Config::getVar('general', 'base_url'), PHP_URL_PATH) ?: '', '/');
        $prepared = [];

        // Validate every journal before changing the first one.
        foreach ($rows as $row) {
            $path = $row['path'];
            $journal = $journalDao->getByPath($path);
            $menus = $journal ? $menuDao->getByArea($journal->getId(), 'primary')->toArray() : [];
            if (!$journal || count($menus) !== 1) {
                throw new RuntimeException("Missing journal or primary menu: {$path}");
            }
            $assignments = $assignmentDao->getByMenuId($menus[0]->getId())->toArray();
            $byType = [];
            foreach ($assignments as $assignment) {
                if ($assignment->getParentId() !== null) {
                    continue;
                }
                $item = $itemDao->getById($assignment->getMenuItemId());
                $byType[$item->getType()] = $assignment;
            }
            foreach ($assignments as $assignment) {
                $item = $itemDao->getById($assignment->getMenuItemId());
                if (in_array($item->getType(), [NavigationMenuItem::NMI_TYPE_CONTACT, NavigationMenuItem::NMI_TYPE_PRIVACY], true)) {
                    $byType[$item->getType()] = $assignment;
                }
            }
            foreach (['NMI_TYPE_CURRENT', 'NMI_TYPE_ARCHIVES', 'NMI_TYPE_ABOUT', 'NMI_TYPE_ANNOUNCEMENTS', 'NMI_TYPE_CONTACT', 'NMI_TYPE_PRIVACY'] as $type) {
                if (!isset($byType[$type])) {
                    throw new RuntimeException("Missing default {$type} item in {$path}");
                }
            }
            $submission = null;
            foreach ($assignments as $assignment) {
                $item = $itemDao->getById($assignment->getMenuItemId());
                if ($item->getType() === NavigationMenuItem::NMI_TYPE_SUBMISSIONS) {
                    $submission = $assignment;
                    break;
                }
            }
            $mastheadItems = $itemDao->getByType(NavigationMenuItem::NMI_TYPE_MASTHEAD, $journal->getId())->toArray();
            if (count($mastheadItems) !== 1) {
                throw new RuntimeException("Expected one native masthead item in {$path}");
            }
            $prepared[] = [$row, $journal, $menus[0], $byType, $submission, $mastheadItems[0]];
        }

        foreach ($prepared as [$row, $journal, $menu, $byType, $submission, $mastheadItem]) {
            $path = $row['path'];
            if ($dryRun) {
                echo "{$path}: theme, masthead, journal and information menus\n";
                continue;
            }
            if ($journal->getData('themePluginPath') !== 'vestnik') {
                $journal->setData('themePluginPath', 'vestnik');
                $journalDao->updateObject($journal);
            }
            PluginRegistry::loadCategory('themes', false, $journal->getId());
            $theme = PluginRegistry::getPlugin('themes', 'vestnikthemeplugin');
            if (!$theme) {
                throw new RuntimeException('Vestnik theme plugin is not registered');
            }
            if (!$theme->getEnabled($journal->getId())) {
                $theme->updateSetting($journal->getId(), 'enabled', true, 'bool');
            }
            foreach ([
                // Подписи как на остальном сайте: в OJS - «Current» и
                // «Ағымдағы басылым».
                'NMI_TYPE_CURRENT' => ['ru' => 'Текущий выпуск', 'kk' => 'Ағымдағы шығарылым', 'en' => 'Current Issue'],
                'NMI_TYPE_ARCHIVES' => ['ru' => 'Архив', 'kk' => 'Мұрағат', 'en' => 'Archive'],
                'NMI_TYPE_ABOUT' => ['ru' => 'О журнале', 'kk' => 'Журнал туралы', 'en' => 'About the Journal'],
            ] as $type => $titles) {
                $item = $itemDao->getById($byType[$type]->getMenuItemId());
                $dirty = (bool) $item->getTitleLocaleKey();
                if ($dirty) {
                    $item->setTitleLocaleKey('');
                }
                foreach ($titles as $locale => $title) {
                    if ($item->getTitle($locale) !== $title) {
                        $item->setTitle($title, $locale);
                        $dirty = true;
                    }
                }
                if ($dirty) {
                    $itemDao->updateObject($item);
                }
            }
            // Меню по структуре ТЗ («О нас», «Редакция», «Авторам», «О
            // рецензировании», «Архив»), сведённой к шести пунктам: О журнале ▾
            // · Редакция ▾ · Информация ▾ · Текущий выпуск · Архив · Объявления
            // «Информация» - страницы для авторов, рецензентов, читателей и
            // библиотекарей.
            $aboutId = $byType['NMI_TYPE_ABOUT']->getMenuItemId();

            // Поставить существующую привязку пункта к меню на место.
            $place = function ($assignment, ?int $parentId, int $sequence) use ($assignmentDao): void {
                if ($assignment->getParentId() !== $parentId || $assignment->getSequence() !== $sequence) {
                    $assignment->setParentId($parentId);
                    $assignment->setSequence($sequence);
                    $assignmentDao->updateObject($assignment);
                }
            };
            // Ссылка на страницу журнала: один и тот же пункт при повторных
            // запусках (метка в path), адрес - на языке пункта.
            $upsertLink = function (string $marker, array $titles, string $target, ?int $parentId, int $sequence) use ($itemDao, $assignmentDao, $journal, $menu, $basePath, $path, $place): int {
                $item = null;
                foreach ($itemDao->getByContextId($journal->getId())->toArray() as $candidate) {
                    if ($candidate->getType() === NavigationMenuItem::NMI_TYPE_REMOTE_URL && $candidate->getPath() === $marker) {
                        $item = $candidate;
                        break;
                    }
                }
                $isNew = !$item;
                if ($isNew) {
                    $item = $itemDao->newDataObject();
                    $item->setContextId($journal->getId());
                    $item->setType(NavigationMenuItem::NMI_TYPE_REMOTE_URL);
                    $item->setPath($marker);
                }
                foreach ($titles as $locale => $title) {
                    $item->setTitle($title, $locale);
                    $item->setRemoteUrl("{$basePath}/{$path}/{$locale}/{$target}", $locale);
                }
                $isNew ? $itemDao->insertObject($item) : $itemDao->updateObject($item);
                $assignment = null;
                foreach ($assignmentDao->getByMenuId($menu->getId())->toArray() as $candidate) {
                    if ($candidate->getMenuItemId() === $item->getId()) {
                        $assignment = $candidate;
                        break;
                    }
                }
                if (!$assignment) {
                    $assignment = $assignmentDao->newDataObject();
                    $assignment->setMenuId($menu->getId());
                    $assignment->setMenuItemId($item->getId());
                    $assignment->setParentId($parentId);
                    $assignment->setSequence($sequence);
                    $assignmentDao->insertObject($assignment);
                } else {
                    $place($assignment, $parentId, $sequence);
                }
                return $item->getId();
            };
            // Удалить прежний пункт меню целиком: он больше нигде не нужен, а
            // без места в меню только засоряет список пунктов в настройках OJS.
            $remove = function (string $marker) use ($itemDao, $assignmentDao, $journal): void {
                foreach ($itemDao->getByContextId($journal->getId())->toArray() as $candidate) {
                    if ($candidate->getType() !== NavigationMenuItem::NMI_TYPE_REMOTE_URL || $candidate->getPath() !== $marker) {
                        continue;
                    }
                    $assignmentDao->deleteByMenuItemId($candidate->getId());
                    $itemDao->deleteObject($candidate);
                }
            };
            // Подпись стандартного пункта OJS на трёх языках вместо ключа перевода.
            $retitle = function ($item, array $titles) use ($itemDao): void {
                $dirty = (bool) $item->getTitleLocaleKey();
                if ($dirty) {
                    $item->setTitleLocaleKey('');
                }
                foreach ($titles as $locale => $title) {
                    if ($item->getTitle($locale) !== $title) {
                        $item->setTitle($title, $locale);
                        $dirty = true;
                    }
                }
                if ($dirty) {
                    $itemDao->updateObject($item);
                }
            };

            // Верхний уровень: шесть пунктов.
            $place($byType['NMI_TYPE_ABOUT'], null, 0);
            $editorialId = $upsertLink('vestnik-group-editorial', ['ru' => 'Редакция', 'kk' => 'Редакция', 'en' => 'Editorial'], 'about/editorialMasthead', null, 1);
            $informationId = $upsertLink('vestnik-group-information', ['ru' => 'Информация', 'kk' => 'Ақпарат', 'en' => 'Information'], 'about/submissions', null, 2);
            $place($byType['NMI_TYPE_CURRENT'], null, 3);
            $place($byType['NMI_TYPE_ARCHIVES'], null, 4);
            $place($byType['NMI_TYPE_ANNOUNCEMENTS'], null, 5);

            // «Информация»: «Авторам» и «Рецензентам» - по одной полной
            // странице, «Читателям» и «Библиотекарям» - страницы OJS.
            $upsertLink('vestnik-information-information', ['ru' => 'Авторам', 'kk' => 'Авторларға', 'en' => 'For Authors'], 'about/submissions', $informationId, 0);
            $upsertLink('vestnik-group-reviewers', ['ru' => 'Рецензентам', 'kk' => 'Рецензенттерге', 'en' => 'For Reviewers'], 'peer-review', $informationId, 1);
            $upsertLink('vestnik-information-readers', ['ru' => 'Читателям', 'kk' => 'Оқырмандарға', 'en' => 'For Readers'], 'information/readers', $informationId, 2);
            $upsertLink('vestnik-information-librarians', ['ru' => 'Библиотекарям', 'kk' => 'Кітапханашыларға', 'en' => 'For Librarians'], 'information/librarians', $informationId, 3);

            // «О журнале»: сам журнал, выходные данные, открытый доступ,
            // конфиденциальность, контакты (в ТЗ - «О нас» и «Регистрационные
            // данные»).
            $aboutChild = null;
            foreach ($assignmentDao->getByMenuId($menu->getId())->toArray() as $candidate) {
                if ($candidate->getParentId() !== null && $itemDao->getById($candidate->getMenuItemId())->getType() === NavigationMenuItem::NMI_TYPE_ABOUT) {
                    $aboutChild = $candidate;
                    break;
                }
            }
            if (!$aboutChild) {
                throw new RuntimeException("Missing About item inside the About group in {$path}");
            }
            $place($aboutChild, $aboutId, 0);
            $upsertLink('vestnik-publication-details', ['ru' => 'Выходные данные', 'kk' => 'Шығу деректері', 'en' => 'Publication Details'], 'publication-details', $aboutId, 1);
            $upsertLink('vestnik-open-access', ['ru' => 'Открытый доступ', 'kk' => 'Ашық қолжетімділік', 'en' => 'Open Access'], 'open-access', $aboutId, 2);
            $place($byType[NavigationMenuItem::NMI_TYPE_PRIVACY], $aboutId, 3);
            $place($byType[NavigationMenuItem::NMI_TYPE_CONTACT], $aboutId, 4);

            // «Редакция»: редколлегия и политики (в ТЗ - «Редакция» и
            // «Публикационная этика»).
            $retitle($mastheadItem, ['ru' => 'Редакционная коллегия', 'kk' => 'Редакциялық алқа', 'en' => 'Editorial Board']);
            $mastheadAssignment = null;
            foreach ($assignmentDao->getByMenuId($menu->getId())->toArray() as $candidate) {
                if ($candidate->getMenuItemId() === $mastheadItem->getId()) {
                    $mastheadAssignment = $candidate;
                    break;
                }
            }
            if (!$mastheadAssignment) {
                $mastheadAssignment = $assignmentDao->newDataObject();
                $mastheadAssignment->setMenuId($menu->getId());
                $mastheadAssignment->setMenuItemId($mastheadItem->getId());
                $mastheadAssignment->setParentId($editorialId);
                $mastheadAssignment->setSequence(0);
                $assignmentDao->insertObject($mastheadAssignment);
            } else {
                $place($mastheadAssignment, $editorialId, 0);
            }
            $upsertLink('vestnik-editorial-policy', ['ru' => 'Редакционная политика', 'kk' => 'Редакциялық саясат', 'en' => 'Editorial Policy'], 'editorial-policy', $editorialId, 1);
            $upsertLink('vestnik-publication-ethics', ['ru' => 'Публикационная этика', 'kk' => 'Жарияланым этикасы', 'en' => 'Publication Ethics'], 'publication-ethics', $editorialId, 2);

            // Стандартный пункт OJS «Отправка материалов» в меню больше не нужен:
            // на ту же страницу ведёт «Авторам».
            if ($submission) {
                $assignmentDao->deleteObject($submission);
            }

            // Прежние пункты: «Цели и тематика», «Проверка оригинальности» и
            // «Инструкция для рецензента» (адреса переадресуют на «О журнале»,
            // «Редакционную политику» и «Порядок рецензирования»), подпункты
            // «Авторам» и «Рецензентам» (теперь это одна страница каждая) и
            // группы старых версий меню.
            foreach (['vestnik-aims-and-scope', 'vestnik-policies', 'vestnik-readers', 'vestnik-information-reviewers', 'vestnik-originality-check', 'vestnik-reviewer-instructions',
                'vestnik-information-authors', 'vestnik-how-to-submit', 'vestnik-peer-review', 'vestnik-become-reviewer'] as $marker) {
                $remove($marker);
            }
            echo "{$path}: navigation and theme ready\n";
        }
        if (!$dryRun) {
            $siteDao = DAORegistry::getDAO('SiteDAO');
            $site = $siteDao->getSite();
            $siteChanged = false;
            foreach ([
                'ru' => ['Научные журналы ВКУ имени С. Аманжолова', 'Портал научных журналов Восточно-Казахстанского университета имени Сарсена Аманжолова. Выберите направление для просмотра выпусков и подачи статьи.'],
                'kk' => ['С. Аманжолов атындағы ШҚУ ғылыми журналдары', 'Сәрсен Аманжолов атындағы Шығыс Қазақстан университетінің ғылыми журналдар порталы. Шығарылымдарды көру және мақала жіберу үшін бағытты таңдаңыз.'],
                'en' => ['Research journals of S. Amanzholov EKU', 'Research journal portal of Sarsen Amanzholov East Kazakhstan University. Choose a field to browse issues and submit an article.'],
            ] as $locale => [$title, $about]) {
                $aboutHtml = '<p>' . htmlspecialchars($about, ENT_QUOTES, 'UTF-8') . '</p>';
                if ($site->getData('title', $locale) !== $title || $site->getData('about', $locale) !== $aboutHtml) {
                    $siteChanged = true;
                }
                $site->setData('title', $title, $locale);
                $site->setData('about', $aboutHtml, $locale);
            }
            $siteChanged = $siteChanged || $site->getData('themePluginPath') !== 'vestnik';
            $site->setData('themePluginPath', 'vestnik');
            if ($siteChanged) {
                $siteDao->updateObject($site);
            }
            if (!$theme->getEnabled(Application::SITE_CONTEXT_ID)) {
                $theme->updateSetting(Application::SITE_CONTEXT_ID, 'enabled', true, 'bool');
            }
            echo "Site portal title and theme ready\n";
        }
        echo $dryRun ? "Dry run complete\n" : "Five menus updated\n";
    }
}

(new SeedNavigationTool($argv ?? []))->execute();
