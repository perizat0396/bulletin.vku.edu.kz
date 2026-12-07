<?php
/**
 * Заводит тестовых пользователей по ролям и привязывает секретарей к разделам
 * их серий.
 *
 *   php /var/www/html/tools/seed-users.php /var/www/html/tools/users.json
 */

require(dirname(__FILE__) . '/bootstrap.php');

use APP\core\Application;
use APP\facades\Repo;
use Illuminate\Support\Facades\DB;
use PKP\cliTool\CommandLineTool;
use PKP\core\Core;
use PKP\db\DAORegistry;
use PKP\security\Validation;

class SeedUsersTool extends CommandLineTool
{
    protected string $jsonPath;

    public function __construct($argv = [])
    {
        parent::__construct($argv);
        $this->jsonPath = $this->argv[0] ?? (dirname(__FILE__) . '/users.json');
    }

    public function usage()
    {
        echo "Создаёт тестовых пользователей журнала.\n\t{$this->scriptName} [путь к users.json]\n";
    }

    /** id группы пользователей по английскому названию */
    protected function groupId(int $contextId, string $englishName): int
    {
        $id = DB::table('user_group_settings as s')
            ->join('user_groups as g', 'g.user_group_id', '=', 's.user_group_id')
            ->where('g.context_id', $contextId)
            ->where('s.setting_name', 'name')
            ->where('s.locale', 'en')
            ->where('s.setting_value', $englishName)
            ->value('g.user_group_id');
        if (!$id) {
            echo "Не найдена группа «{$englishName}»\n";
            exit(1);
        }
        return (int) $id;
    }

    /** разделы серии по префиксу аббревиатуры (TFM1..TFM6) */
    protected function sectionIdsBySeries(int $contextId, array $codes): array
    {
        $ids = [];
        foreach (Repo::section()->getCollector()->filterByContextIds([$contextId])->getMany() as $section) {
            foreach ((array) $section->getData('abbrev') as $abbrev) {
                foreach ($codes as $code) {
                    if (preg_match('/^' . preg_quote($code, '/') . '\d+$/u', (string) $abbrev)) {
                        $ids[$section->getId()] = true;
                    }
                }
            }
        }
        return array_keys($ids);
    }

    public function execute()
    {
        if (!file_exists($this->jsonPath)) {
            echo "Не найден файл данных: {$this->jsonPath}\n";
            exit(1);
        }
        $data = json_decode(file_get_contents($this->jsonPath), true);

        $journal = DAORegistry::getDAO('JournalDAO')->getByPath($data['journalPath']);
        if (!$journal) {
            echo "Журнал «{$data['journalPath']}» не найден\n";
            exit(1);
        }
        $contextId = $journal->getId();

        // Пароль не хранится в репозитории: берём из переменной окружения.
        // Запуск:  SEED_USER_PASSWORD='...' php tools/seed-users.php ...
        $password = getenv('SEED_USER_PASSWORD');
        if (!$password) {
            echo "Не задана переменная окружения SEED_USER_PASSWORD - пароль для новых пользователей неизвестен.
";
            exit(1);
        }
        $primaryLocale = $journal->getPrimaryLocale();
        $subEditorsDao = DAORegistry::getDAO('SubEditorsDAO');

        $created = $existing = $bindings = 0;

        foreach ($data['users'] as $row) {
            $user = Repo::user()->getByUsername($row['username'], true);
            if ($user) {
                echo "  {$row['username']}: уже есть (id {$user->getId()})\n";
                $existing++;
            } else {
                $user = Repo::user()->newDataObject();
                $user->setUsername($row['username']);
                $user->setGivenName($row['given'], $primaryLocale);
                $user->setFamilyName($row['family'], $primaryLocale);
                $user->setEmail($row['email']);
                $user->setCountry('KZ');
                $user->setPassword(Validation::encryptCredentials($row['username'], $password));
                $user->setDateRegistered(Core::getCurrentDate());
                $user->setMustChangePassword(false);
                $user->setInlineHelp(true);
                $userId = Repo::user()->add($user);
                $user = Repo::user()->get($userId);
                echo "  {$row['username']}: создан (id {$userId}) - {$row['role']}\n";
                $created++;
            }

            $groupId = $this->groupId($contextId, $row['group']);
            $alreadyInGroup = DB::table('user_user_groups')
                ->where('user_id', $user->getId())
                ->where('user_group_id', $groupId)
                ->exists();
            if (!$alreadyInGroup) {
                Repo::userGroup()->assignUserToGroup($user->getId(), $groupId);
                echo "      роль «{$row['group']}» назначена\n";
            }

            if (!empty($row['sections'])) {
                $sectionIds = $this->sectionIdsBySeries($contextId, $row['sections']);
                foreach ($sectionIds as $sectionId) {
                    // SubEditorsDAO::editorExists() в 3.5.0.6 сломан: обращается к несуществующей
                    // колонке section_id и путает assoc_id с assoc_type. Проверяем сами.
                    $bound = DB::table('subeditor_submission_group')
                        ->where('context_id', $contextId)
                        ->where('assoc_id', $sectionId)
                        ->where('assoc_type', Application::ASSOC_TYPE_SECTION)
                        ->where('user_id', $user->getId())
                        ->exists();
                    if (!$bound) {
                        $subEditorsDao->insertEditor($contextId, $sectionId, $user->getId(), Application::ASSOC_TYPE_SECTION, $groupId);
                        $bindings++;
                    }
                }
                echo '      привязан к разделам серий ' . implode(', ', $row['sections'])
                    . ' - ' . count($sectionIds) . " шт.\n";
            }
        }

        echo "\nИтого: создано {$created}, уже было {$existing}, новых привязок к разделам {$bindings}\n";
    }
}

$tool = new SeedUsersTool($argv ?? []);
$tool->execute();
