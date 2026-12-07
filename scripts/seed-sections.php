<?php
/**
 * Заводит разделы (Sections) и серии (Categories) журнала из sections.json.
 *
 *   php /var/www/html/tools/seed-sections.php /var/www/html/tools/sections.json
 */

require(dirname(__FILE__) . '/bootstrap.php');

use APP\facades\Repo;
use PKP\cliTool\CommandLineTool;
use PKP\db\DAORegistry;

class SeedSectionsTool extends CommandLineTool
{
    protected string $jsonPath;

    public function __construct($argv = [])
    {
        parent::__construct($argv);
        $this->jsonPath = $this->argv[0] ?? (dirname(__FILE__) . '/sections.json');
    }

    public function usage()
    {
        echo "Создаёт разделы и серии журнала из JSON.\n"
            . "\t{$this->scriptName} [путь к sections.json]\n";
    }

    public function execute()
    {
        if (!file_exists($this->jsonPath)) {
            echo "Не найден файл данных: {$this->jsonPath}\n";
            exit(1);
        }
        $data = json_decode(file_get_contents($this->jsonPath), true);
        if (!$data) {
            echo "Не разобрался JSON: {$this->jsonPath}\n";
            exit(1);
        }

        $journalDao = DAORegistry::getDAO('JournalDAO');
        $journal = $journalDao->getByPath($data['journalPath']);
        if (!$journal) {
            echo "Журнал с путём «{$data['journalPath']}» не найден\n";
            exit(1);
        }
        $contextId = $journal->getId();
        echo "Журнал: {$journal->getLocalizedName()} (id {$contextId})\n";

        // --- существующие, чтобы не плодить дубли ---
        $haveSections = [];
        foreach (Repo::section()->getCollector()->filterByContextIds([$contextId])->getMany() as $s) {
            foreach ((array) $s->getData('abbrev') as $ab) {
                $haveSections[$ab] = true;
            }
        }
        $haveCategories = [];
        foreach (Repo::category()->getCollector()->filterByContextIds([$contextId])->getMany() as $c) {
            $haveCategories[$c->getPath()] = true;
        }

        $seqSection = 0;
        $seqSeries = 0;
        $addedSections = $addedSeries = $skipped = 0;

        foreach ($data['series'] as $series) {
            $seqSeries++;
            if (isset($haveCategories[$series['path']])) {
                echo "  серия {$series['code']}: уже есть, пропуск\n";
            } else {
                $category = Repo::category()->newDataObject([
                    'contextId' => $contextId,
                    'parentId' => null,
                    'path' => $series['path'],
                    'title' => $series['title'],
                    'sequence' => $seqSeries,
                ]);
                $categoryId = Repo::category()->add($category);
                $addedSeries++;
                echo "  серия {$series['code']} создана (id {$categoryId})\n";
            }

            foreach ($series['sections'] as $sec) {
                $seqSection++;
                if (isset($haveSections[$sec['abbrev']])) {
                    $skipped++;
                    echo "    {$sec['abbrev']}: уже есть, пропуск\n";
                    continue;
                }
                $title = [];
                $abbrev = [];
                foreach ($sec['title'] as $locale => $value) {
                    $title[$locale] = $series['code'] . ' - ' . $value;
                    $abbrev[$locale] = $sec['abbrev'];
                }
                $section = Repo::section()->newDataObject([
                    'contextId' => $contextId,
                    'title' => $title,
                    'abbrev' => $abbrev,
                    'sequence' => $seqSection,
                    'metaIndexed' => true,
                    'metaReviewed' => true,
                    'abstractsNotRequired' => false,
                    'editorRestricted' => false,
                    'hideTitle' => false,
                    'hideAuthor' => false,
                    'isInactive' => false,
                ]);
                $sectionId = Repo::section()->add($section);
                $addedSections++;
                echo "    {$sec['abbrev']} создан (id {$sectionId})\n";
            }
        }

        echo "\nИтого: серий создано {$addedSeries}, разделов создано {$addedSections}, пропущено {$skipped}\n";
    }
}

$tool = new SeedSectionsTool($argv ?? []);
$tool->execute();
