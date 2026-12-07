<?php
/**
 * Заливает тексты страниц из ТЗ: «О журнале», руководство для авторов, адрес
 * редакции, и статические страницы (порядок рецензирования, публикационная
 * этика, регистрационные данные).
 *
 *   php /var/www/html/tools/seed-pages.php /var/www/html/tools/pages.json
 */

require(dirname(__FILE__) . '/bootstrap.php');

use APP\plugins\generic\staticPages\classes\StaticPagesDAO;
use PKP\cliTool\CommandLineTool;
use PKP\db\DAORegistry;
use PKP\plugins\PluginRegistry;

class SeedPagesTool extends CommandLineTool
{
    protected string $jsonPath;

    public function __construct($argv = [])
    {
        parent::__construct($argv);
        $this->jsonPath = $this->argv[0] ?? (dirname(__FILE__) . '/pages.json');
    }

    public function usage()
    {
        echo "Заливает тексты страниц из ТЗ.\n\t{$this->scriptName} [путь к pages.json]\n";
    }

    public function execute()
    {
        $data = json_decode(file_get_contents($this->jsonPath), true);
        if (!$data) {
            echo "Не разобрался JSON\n";
            exit(1);
        }

        $journalDao = DAORegistry::getDAO('JournalDAO');
        $journal = $journalDao->getByPath($data['journalPath']);
        if (!$journal) {
            echo "Журнал «{$data['journalPath']}» не найден\n";
            exit(1);
        }
        $contextId = $journal->getId();

        // --- локализованные тексты и общие контактные поля журнала ---
        foreach ($data['context'] as $key => $value) {
            $journal->setData($key, $value);
            echo is_array($value)
                ? "  {$key}: записано на " . count($value) . " языках\n"
                : "  {$key}: записано\n";
        }
        $journalDao->updateObject($journal);

        // --- модуль статических страниц ---
        PluginRegistry::loadCategory('generic', true, $contextId);
        $plugin = PluginRegistry::getPlugin('generic', 'staticpagesplugin');
        if (!$plugin) {
            echo "Модуль «Статические страницы» не найден\n";
            exit(1);
        }
        if (!$plugin->getEnabled($contextId)) {
            // В CLI текущий контекст не равен обрабатываемому журналу.
            // setEnabled() взял бы его ID из запроса и включил модуль не там.
            $plugin->updateSetting($contextId, 'enabled', true, 'bool');
            echo "  модуль «Статические страницы» включён\n";
        } else {
            echo "  модуль «Статические страницы» уже включён\n";
        }

        // DAORegistry::getDAO() бросает исключение на незарегистрированном имени,
        // а модуль регистрирует DAO только если был включён на момент загрузки.
        $dao = new StaticPagesDAO();
        DAORegistry::registerDAO('StaticPagesDAO', $dao);

        foreach ($data['staticPages'] as $row) {
            $page = $dao->getByPath($contextId, $row['path']);
            $isNew = !$page;
            if ($isNew) {
                $page = $dao->newDataObject();
                $page->setContextId($contextId);
                $page->setPath($row['path']);
            }
            foreach ($row['title'] as $locale => $title) {
                $page->setTitle($title, $locale);
            }
            foreach ($row['content'] as $locale => $content) {
                $page->setContent($content, $locale);
            }
            if ($isNew) {
                $id = $dao->insertObject($page);
                echo "  страница /{$row['path']} создана (id {$id}) - {$row['title']['ru']}\n";
            } else {
                $dao->updateObject($page);
                echo "  страница /{$row['path']} обновлена - {$row['title']['ru']}\n";
            }
        }

        // Убранные страницы: адреса «Цели и тематика» и «Проверка
        // оригинальности» переадресуют на «О журнале» и «Редакционную
        // политику», «Инструкция для рецензента» - на «Порядок
        // рецензирования», «Как подать статью» - на «Авторам»
        // (VestnikThemePlugin::redirectRetiredPages), сами страницы не нужны.
        foreach (['aims-and-scope', 'originality-check', 'reviewer-instructions', 'how-to-submit'] as $retiredPath) {
            $retired = $dao->getByPath($contextId, $retiredPath);
            if ($retired) {
                $dao->deleteObject($retired);
                echo "  страница /{$retiredPath} удалена\n";
            }
        }

        echo "\nГотово\n";
    }
}

$tool = new SeedPagesTool($argv ?? []);
$tool->execute();
