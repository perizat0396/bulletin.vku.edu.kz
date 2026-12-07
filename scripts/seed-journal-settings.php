<?php

/**
 * Общие настройки журналов из journals.json: выходные данные и DOI.
 *
 *   php /var/www/html/tools/seed-journal-settings.php /var/www/html/tools/journals.json
 *   php /var/www/html/tools/seed-journal-settings.php /var/www/html/tools/journals.json --dry-run
 */

require(dirname(__FILE__) . '/bootstrap.php');

use Illuminate\Support\Facades\DB;
use PKP\cliTool\CommandLineTool;
use PKP\db\DAORegistry;

class SeedJournalSettingsTool extends CommandLineTool
{
    protected string $jsonPath;
    protected bool $dryRun = false;
    protected int $changed = 0;
    protected int $skipped = 0;

    public function __construct($argv = [])
    {
        parent::__construct($argv);
        $args = array_values(array_filter($this->argv, fn ($a) => $a !== '--dry-run'));
        $this->dryRun = in_array('--dry-run', $this->argv, true);
        $this->jsonPath = $args[0] ?? (dirname(__FILE__) . '/journals.json');
    }

    public function usage()
    {
        echo "Прописывает журналам выходные данные и настройки DOI.\n"
            . "\t{$this->scriptName} [journals.json] [--dry-run]\n";
    }

    public function execute()
    {
        if (!file_exists($this->jsonPath)) {
            echo "Не найден файл данных: {$this->jsonPath}\n";
            exit(1);
        }
        $data = json_decode(file_get_contents($this->jsonPath), true);
        if (!$data) {
            echo "Не удалось разобрать {$this->jsonPath}\n";
            exit(1);
        }

        $dao = DAORegistry::getDAO('JournalDAO');

        $this->seedIdentity($data, $dao);
        $this->seedPlugins($data, $dao);
        $this->seedPluginSettings($data, $dao);
        $this->seedDoi($data, $dao);
        $this->seedAuthorRoleTitle($data, $dao);

        echo $this->dryRun
            ? "\nПроверка завершена, база не менялась. Изменений будет: {$this->changed}\n"
            : "\nГотово. Изменено: {$this->changed}, уже было: {$this->skipped}\n";

        if (!$this->dryRun && $this->changed) {
            echo "Сбросьте кэш настроек: rm -rf /var/www/html/cache/opcache/*\n";
        }
    }

    /**
     * Выходные данные: страна, издатель, аббревиатура.
     */
    protected function seedIdentity(array $data, $dao): void
    {
        $common = $data['common'] ?? [];

        foreach ($data['journals'] ?? [] as $row) {
            $journal = $dao->getByPath($row['path']);
            if (!$journal) {
                echo "  {$row['path']}: журнал не найден, пропуск\n";
                continue;
            }

            $dirty = false;

            // publisherNames используется только при генерации страниц: OJS
            // хранит название издателя одним значением для всех языков.
            foreach ($common as $name => $value) {
                if ($name === 'publisherNames') {
                    continue;
                }
                $dirty = $this->apply($journal, $row['path'], $name, (string) $value, null) || $dirty;
            }

            foreach ($row['acronym'] ?? [] as $locale => $value) {
                $dirty = $this->apply($journal, $row['path'], 'acronym', $value, $locale) || $dirty;
            }

            if ($dirty && !$this->dryRun) {
                $dao->updateObject($journal);
            }
        }
    }

    /**
     * Префикс DOI и агентство регистрации.
     */
    protected function seedDoi(array $data, $dao): void
    {
        $prefix = $data['doi']['prefix'] ?? null;
        $agency = $data['doi']['registrationAgency'] ?? null;
        if (!$prefix && !$agency) {
            return;
        }

        foreach ($data['journals'] ?? [] as $row) {
            $journal = $dao->getByPath($row['path']);
            if (!$journal) {
                continue;
            }

            $dirty = false;
            if ($prefix) {
                $dirty = $this->apply($journal, $row['path'], 'doiPrefix', $prefix, null) || $dirty;
            }
            if ($agency) {
                $this->enablePlugin($row['path'], $journal->getId(), $agency);
                $dirty = $this->apply($journal, $row['path'], 'registrationAgency', $agency, null) || $dirty;
            }

            if ($dirty && !$this->dryRun) {
                $dao->updateObject($journal);
            }
        }
    }

    /**
     * Модули из общего списка: включаются в каждом журнале.
     */
    protected function seedPlugins(array $data, $dao): void
    {
        foreach ($data['plugins'] ?? [] as $plugin) {
            foreach ($data['journals'] ?? [] as $row) {
                $journal = $dao->getByPath($row['path']);
                if ($journal) {
                    $this->enablePlugin($row['path'], $journal->getId(), $plugin);
                }
            }
        }
    }

    /**
     * Настройки модулей, общие для всех журналов.
     */
    protected function seedPluginSettings(array $data, $dao): void
    {
        foreach ($data['pluginSettings'] ?? [] as $plugin => $settings) {
            foreach ($data['journals'] ?? [] as $row) {
                $journal = $dao->getByPath($row['path']);
                if (!$journal) {
                    continue;
                }
                foreach ($settings as $name => $value) {
                    $current = DB::table('plugin_settings')
                        ->where('plugin_name', $plugin)
                        ->where('context_id', $journal->getId())
                        ->where('setting_name', $name)
                        ->value('setting_value');
                    if ((string) $current === (string) $value) {
                        $this->skipped++;
                        continue;
                    }
                    $this->changed++;
                    if ($this->dryRun) {
                        echo "  {$row['path']}: {$plugin}.{$name} = {$value}" . PHP_EOL;
                        continue;
                    }
                    DB::table('plugin_settings')->updateOrInsert(
                        ['plugin_name' => $plugin, 'context_id' => $journal->getId(), 'setting_name' => $name],
                        ['setting_value' => (string) $value, 'setting_type' => 'string']
                    );
                    echo "  {$row['path']}: {$plugin}.{$name} = {$value}" . PHP_EOL;
                }
            }
        }
    }

    /**
     * Роль «Автор» без подписи в списках авторов.
     */
    protected function seedAuthorRoleTitle(array $data, $dao): void
    {
        foreach ($data['journals'] ?? [] as $row) {
            $journal = $dao->getByPath($row['path']);
            if (!$journal) {
                continue;
            }
            $groupIds = DB::table('user_groups as g')
                ->join('user_group_settings as s', 's.user_group_id', '=', 'g.user_group_id')
                ->where('g.context_id', $journal->getId())
                ->where('g.role_id', \PKP\security\Role::ROLE_ID_AUTHOR)
                ->where('s.setting_name', 'abbrev')
                ->where('s.locale', 'en')
                ->where('s.setting_value', 'AU')
                ->pluck('g.user_group_id');
            $shown = DB::table('user_groups')->whereIn('user_group_id', $groupIds)->where('show_title', 1)->count();
            if (!$shown) {
                echo "  {$row['path']}: роль «Автор» уже без подписи\n";
                $this->skipped++;
                continue;
            }
            $this->changed++;
            if ($this->dryRun) {
                echo "  {$row['path']}: у роли «Автор» будет убрана подпись\n";
                continue;
            }
            DB::table('user_groups')->whereIn('user_group_id', $groupIds)->update(['show_title' => 0]);
            echo "  {$row['path']}: у роли «Автор» убрана подпись\n";
        }
    }

    /**
     * Включение модуля в конкретном журнале.
     */
    protected function enablePlugin(string $path, int $contextId, string $plugin): void
    {
        $enabled = DB::table('plugin_settings')
            ->where('plugin_name', $plugin)
            ->where('context_id', $contextId)
            ->where('setting_name', 'enabled')
            ->value('setting_value');

        if ($enabled) {
            echo "  {$path}: модуль {$plugin} уже включён\n";
            $this->skipped++;
            return;
        }

        $this->changed++;
        if ($this->dryRun) {
            echo "  {$path}: модуль {$plugin} будет включён\n";
            return;
        }

        DB::table('plugin_settings')->updateOrInsert(
            ['plugin_name' => $plugin, 'context_id' => $contextId, 'setting_name' => 'enabled'],
            ['setting_value' => '1', 'setting_type' => 'bool']
        );
        echo "  {$path}: модуль {$plugin} включён\n";
    }

    /**
     * Одно значение настройки журнала. Возвращает true, если объект изменён
     * и журнал нужно сохранить.
     */
    protected function apply($journal, string $path, string $name, string $value, ?string $locale): bool
    {
        $current = $locale === null
            ? $journal->getData($name)
            : $journal->getData($name, $locale);

        $label = $name . ($locale ? " [{$locale}]" : '');

        // Числовые настройки возвращаются из базы int, а в JSON лежат строкой:
        // без приведения скрипт считал бы их изменившимися при каждом запуске.
        if ($current !== null && $current !== '' && (string) $current === $value) {
            echo "  {$path}: {$label} уже задано\n";
            $this->skipped++;
            return false;
        }

        $this->changed++;

        if ($this->dryRun) {
            echo "  {$path}: {$label} = {$value}"
                . ($current ? " (сейчас {$current})" : ' (сейчас пусто)') . "\n";
            return false;
        }

        if ($locale === null) {
            $journal->setData($name, $value);
        } else {
            $journal->setData($name, $value, $locale);
        }
        echo "  {$path}: {$label} = {$value}\n";
        return true;
    }
}

$tool = new SeedJournalSettingsTool($argv ?? []);
$tool->execute();
