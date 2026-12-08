<?php
/**
 * Создаёт пять журналов OJS и по шесть тематических разделов в каждом.
 *
 * php tools/seed-journals.php tools/journals.json --dry-run
 * php tools/seed-journals.php tools/journals.json
 * php tools/seed-journals.php tools/journals.json --retire-legacy
 */

require(dirname(__FILE__) . '/bootstrap.php');

use APP\core\Application;
use APP\facades\Repo;
use Illuminate\Support\Facades\DB;
use PKP\cliTool\CommandLineTool;
use PKP\db\DAORegistry;
use PKP\services\interfaces\EntityWriteInterface;

class SeedJournalsTool extends CommandLineTool
{
    protected string $jsonPath;
    protected bool $dryRun;
    protected bool $retireLegacy;

    public function __construct($argv = [])
    {
        parent::__construct($argv);
        $this->jsonPath = $this->argv[0] ?? (dirname(__FILE__) . '/journals.json');
        $this->dryRun = in_array('--dry-run', $this->argv, true);
        $this->retireLegacy = in_array('--retire-legacy', $this->argv, true);
    }

    public function usage()
    {
        echo "Создаёт журналы из journals.json.\n"
            . "\t{$this->scriptName} [journals.json] [--dry-run|--retire-legacy]\n";
    }

    public function execute()
    {
        if ($this->dryRun && $this->retireLegacy) {
            throw new RuntimeException('Нельзя совместить --dry-run и --retire-legacy');
        }
        $data = json_decode(file_get_contents($this->jsonPath), true, 512, JSON_THROW_ON_ERROR);
        $rows = $data['journals'] ?? [];
        if (!$rows) {
            throw new RuntimeException('В манифесте нет журналов');
        }

        $locales = ['ru', 'kk', 'en'];
        $request = Application::get()->getRequest();
        $site = $request->getSite();
        $unsupported = array_diff($locales, $site->getSupportedLocales());
        if ($unsupported) {
            throw new RuntimeException('На сайте не установлены языки: ' . implode(', ', $unsupported));
        }
        // Переключатель языков на портале идёт в порядке настройки сайта.
        $siteLocales = array_values(array_unique(array_merge($locales, $site->getSupportedLocales())));
        if ($site->getSupportedLocales() !== $siteLocales) {
            echo "  сайт: порядок языков " . implode(', ', $siteLocales) . "\n";
            if (!$this->dryRun) {
                $site->setData('supportedLocales', $siteLocales);
                DAORegistry::getDAO('SiteDAO')->updateObject($site);
            }
        }
        $dao = DAORegistry::getDAO('JournalDAO');
        $service = app()->get('context');
        $paths = $codes = $sectionCodes = [];

        // Проверяем весь манифест до первой записи в базу.
        foreach ($rows as $row) {
            $path = $row['path'] ?? '';
            $code = $row['code'] ?? '';
            if (!preg_match('/^[a-z][a-z0-9-]*$/', $path) || isset($paths[$path]) || isset($codes[$code])) {
                throw new RuntimeException("Неверный или повторный путь/код журнала: {$path} / {$code}");
            }
            $paths[$path] = true;
            $codes[$code] = true;
            if (array_keys($row['name'] ?? []) !== $locales || count($row['sections'] ?? []) < 1) {
                throw new RuntimeException("У журнала {$path} нужны названия на ru/kk/en и хотя бы один раздел");
            }
            foreach ($row['sections'] as $section) {
                $abbrev = $section['abbrev'] ?? '';
                if (!str_starts_with($abbrev, $code) || isset($sectionCodes[$abbrev]) || array_keys($section['title'] ?? []) !== $locales) {
                    throw new RuntimeException("Неверный раздел {$abbrev} в журнале {$path}");
                }
                $sectionCodes[$abbrev] = true;
            }
            $existing = $dao->getByPath($path);
            if ($existing) {
                foreach ($locales as $locale) {
                    if ($existing->getData('name', $locale) !== $row['name'][$locale]) {
                        throw new RuntimeException("Путь {$path} уже занят журналом с другим названием на {$locale}");
                    }
                }
            }
            if (!$existing) {
                $candidate = $dao->newDataObject();
                $candidate->setAllData($this->journalData($row));
                $errors = $service->validate(
                    EntityWriteInterface::VALIDATE_ACTION_ADD,
                    $candidate->_data,
                    $site->getSupportedLocales(),
                    $site->getPrimaryLocale()
                );
                if ($errors) {
                    throw new RuntimeException("Ошибки данных журнала {$path}: " . json_encode($errors, JSON_UNESCAPED_UNICODE));
                }
            }
        }
        if (count($sectionCodes) !== array_sum(array_map(fn ($r) => count($r['sections']), $rows))) {
            throw new RuntimeException('Коды разделов повторяются');
        }

        foreach ($rows as $row) {
            $journal = $dao->getByPath($row['path']);
            if ($this->dryRun) {
                echo ($journal ? 'Уже есть' : 'Будет создан') . " {$row['path']}: {$row['name']['ru']}, разделов " . count($row['sections']) . "\n";
                continue;
            }
            if (!$journal) {
                $journal = $dao->newDataObject();
                $journal->setAllData($this->journalData($row));
                $journal = $service->add($journal, $request);
                echo "Создан журнал {$row['path']} (id {$journal->getId()})\n";
            } else {
                echo "Журнал {$row['path']} уже есть (id {$journal->getId()})\n";
            }
            $this->seedSections($journal->getId(), $row);
        }

        if (!$this->dryRun) {
            $this->verifyJournals($dao, $rows, $locales);
        }
        if ($this->retireLegacy) {
            $this->retireLegacy($dao, $service, $request, $rows);
            $this->retireSeries($dao, $service, $request, $data['retiredPaths'] ?? []);
        }
        echo $this->dryRun ? "Проверка завершена, база не менялась\n" : count($rows) . " журн. и " . count($sectionCodes) . " разделов готовы\n";
    }

    protected function journalData(array $row): array
    {
        $data = [
            'name' => $row['name'],
            'urlPath' => $row['path'],
            'enabled' => true,
            'primaryLocale' => 'ru',
            'supportedLocales' => ['ru', 'kk', 'en'],
            'supportedFormLocales' => ['ru', 'kk', 'en'],
            'supportedDefaultSubmissionLocale' => 'ru',
            'supportedAddedSubmissionLocales' => ['ru', 'kk', 'en'],
            'supportedSubmissionLocales' => ['ru', 'kk', 'en'],
            'supportedSubmissionMetadataLocales' => ['ru', 'kk', 'en'],
        ];
        if (!empty($row['printIssn'])) {
            $data['printIssn'] = $row['printIssn'];
        }
        return $data;
    }

    protected function seedSections(int $contextId, array $row): void
    {
        $wanted = array_column($row['sections'], 'abbrev');
        $have = [];
        $extra = [];
        foreach (Repo::section()->getCollector()->filterByContextIds([$contextId])->getMany() as $section) {
            $abbrev = array_values((array) $section->getData('abbrev'))[0] ?? '';
            if (in_array($abbrev, $wanted, true)) {
                $have[$abbrev] = true;
            } else {
                $extra[] = $section;
            }
        }
        if (count($extra) > 1) {
            throw new RuntimeException("В журнале {$row['path']} больше одного постороннего раздела");
        }
        // ContextService создаёт один стандартный раздел «Статьи».
        if ($extra && !$extra[0]->getData('isInactive')) {
            Repo::section()->edit($extra[0], ['isInactive' => true]);
            echo "  стандартный раздел отключён\n";
        }
        foreach ($row['sections'] as $sequence => $source) {
            if (isset($have[$source['abbrev']])) {
                continue;
            }
            $abbrev = array_fill_keys(['ru', 'kk', 'en'], $source['abbrev']);
            $section = Repo::section()->newDataObject([
                'contextId' => $contextId,
                'title' => $source['title'],
                'abbrev' => $abbrev,
                'sequence' => $sequence + 1,
                'metaIndexed' => true,
                'metaReviewed' => true,
                'abstractsNotRequired' => false,
                'editorRestricted' => false,
                'hideTitle' => false,
                'hideAuthor' => false,
                'isInactive' => false,
            ]);
            Repo::section()->add($section);
            echo "  добавлен раздел {$source['abbrev']}\n";
        }
    }

    protected function verifyJournals($dao, array $rows, array $locales): void
    {
        foreach ($rows as $row) {
            $journal = $dao->getByPath($row['path']);
            if (!$journal || !$journal->getData('enabled')) {
                throw new RuntimeException("Журнал {$row['path']} отсутствует или выключен");
            }
            foreach ($locales as $locale) {
                if ($journal->getData('name', $locale) !== $row['name'][$locale]) {
                    throw new RuntimeException("Название {$row['path']} на {$locale} не совпадает с манифестом");
                }
            }
            if (array_diff($locales, $journal->getSupportedLocales())) {
                throw new RuntimeException("У журнала {$row['path']} не включены все три языка");
            }
            if ((string) $journal->getData('printIssn') !== (string) ($row['printIssn'] ?? '')) {
                throw new RuntimeException("Print ISSN журнала {$row['path']} не совпадает с манифестом");
            }
            $active = [];
            $inactive = 0;
            foreach (Repo::section()->getCollector()->filterByContextIds([$journal->getId()])->getMany() as $section) {
                if ($section->getData('isInactive')) {
                    $inactive++;
                    continue;
                }
                $abbrev = array_values((array) $section->getData('abbrev'))[0] ?? '';
                $active[] = $abbrev;
            }
            sort($active);
            $expected = array_column($row['sections'], 'abbrev');
            sort($expected);
            if ($active !== $expected || $inactive !== 1) {
                throw new RuntimeException("Разделы журнала {$row['path']} не совпадают с манифестом");
            }
            echo "Проверено {$row['path']}: 3 языка, " . count($expected) . " активных разделов, стандартный раздел скрыт\n";
        }
    }

    protected function retireLegacy($dao, $service, $request, array $rows): void
    {
        foreach ($rows as $row) {
            $journal = $dao->getByPath($row['path']);
            $active = 0;
            foreach (Repo::section()->getCollector()->filterByContextIds([$journal->getId()])->getMany() as $section) {
                if (!$section->getData('isInactive')) {
                    $active++;
                }
            }
            if ($active !== count($row['sections'])) {
                throw new RuntimeException("У журнала {$row['path']} {$active} активных разделов вместо " . count($row['sections']));
            }
        }
        $legacy = $dao->getByPath('vestnik');
        if (!$legacy || !$legacy->getData('enabled')) {
            echo "Исходный /vestnik уже скрыт или отсутствует\n";
            return;
        }
        $submissions = DB::table('submissions')->where('context_id', $legacy->getId())->count();
        $issues = DB::table('issues')->where('journal_id', $legacy->getId())->count();
        if ($submissions || $issues) {
            throw new RuntimeException("Исходный /vestnik содержит {$submissions} материалов и {$issues} выпусков; автоматическое скрытие отменено");
        }
        $service->edit($legacy, ['enabled' => false], $request);
        echo "Исходный /vestnik скрыт, его данные сохранены\n";
    }

    // Старые серии после объединения: журнал выключается, материалы и выпуски остаются в базе.
    protected function retireSeries($dao, $service, $request, array $paths): void
    {
        foreach ($paths as $path) {
            $journal = $dao->getByPath($path);
            if (!$journal || !$journal->getData('enabled')) {
                echo "Серия /{$path} уже скрыта или отсутствует\n";
                continue;
            }
            $service->edit($journal, ['enabled' => false], $request);
            echo "Серия /{$path} скрыта, её данные сохранены\n";
        }
    }
}

$tool = new SeedJournalsTool($argv ?? []);
$tool->execute();
