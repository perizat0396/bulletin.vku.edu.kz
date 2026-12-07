<?php
/**
 * Помощник scripts/test-registration.py: состояние тестовой учётной записи и
 * очистка после прогона.
 *
 *   php tools/test-registration-state.php state ADDRESS@registration.test
 *   php tools/test-registration-state.php cleanup
 *   php tools/test-registration-state.php orcid-dummy on|off
 *   php tools/test-registration-state.php login-clear USERNAME
 */
require(dirname(__FILE__) . '/bootstrap.php');

use APP\facades\Repo;
use Illuminate\Support\Facades\DB;
use PKP\cliTool\CommandLineTool;

class TestRegistrationStateTool extends CommandLineTool
{
    public const DOMAIN = '@registration.test';

    public function execute()
    {
        $command = $this->argv[0] ?? '';
        if ($command === 'state') {
            $email = (string) ($this->argv[1] ?? '');
            if (!str_ends_with(strtolower($email), self::DOMAIN)) {
                throw new RuntimeException('Only test addresses');
            }
            $user = Repo::user()->getByEmail($email, true);
            $state = ['exists' => (bool) $user];
            if ($user) {
                $roles = DB::table('user_user_groups as uug')
                    ->join('user_groups as ug', 'ug.user_group_id', '=', 'uug.user_group_id')
                    ->join('journals as j', 'j.journal_id', '=', 'ug.context_id')
                    ->where('uug.user_id', $user->getId())
                    ->select('j.path', 'ug.role_id')
                    ->get();
                $byJournal = [];
                foreach ($roles as $row) {
                    $byJournal[$row->path][] = (int) $row->role_id;
                }
                $state += [
                    'disabled' => (bool) $user->getDisabled(),
                    'validated' => (bool) $user->getDateValidated(),
                    'city' => $user->getData('vestnikCity'),
                    'degree' => $user->getData('vestnikAcademicDegree'),
                    'bcrypt' => str_starts_with((string) $user->getPassword(), '$2y$'),
                    'orcid' => $user->getOrcid(),
                    'orcidVerified' => $user->hasVerifiedOrcid(),
                    // Заявки в рецензенты: серия => статус.
                    'applications' => DB::getSchemaBuilder()->hasTable('vestnik_reviewer_applications')
                        ? DB::table('vestnik_reviewer_applications as a')
                            ->join('journals as j', 'j.journal_id', '=', 'a.context_id')
                            ->where('a.user_id', $user->getId())
                            ->pluck('a.status', 'j.path')->all()
                        : [],
                    'roles' => $byJournal,
                ];
            }
            echo json_encode($state, JSON_UNESCAPED_UNICODE) . "\n";
            return;
        }
        if ($command === 'cleanup') {
            $ids = DB::table('users')->where('email', 'like', '%' . self::DOMAIN)->pluck('user_id');
            foreach ($ids as $id) {
                $user = Repo::user()->get((int) $id, true);
                if ($user) {
                    Repo::user()->delete($user);
                }
            }
            echo 'Removed test users: ' . count($ids) . "\n";
            return;
        }
        if ($command === 'orcid-dummy') {
            $this->orcidDummy(($this->argv[1] ?? '') === 'on');
            return;
        }
        if ($command === 'login-clear') {
            // Снять блокировку входа тестовой учётной записи и её адресов.
            $username = (string) ($this->argv[1] ?? '');
            $user = Repo::user()->getByUsername($username, true);
            if (!$user || !str_ends_with(strtolower($user->getEmail()), self::DOMAIN)) {
                throw new RuntimeException('Only test users');
            }
            \APP\plugins\generic\vestnikRules\LoginThrottle::clear($username);
            echo json_encode(['cleared' => $username]) . "\n";
            return;
        }
        throw new RuntimeException('Usage: state ADDRESS | cleanup | orcid-dummy on|off | login-clear USERNAME');
    }

    private const ORCID_KEYS = ['orcidEnabled', 'orcidApiType', 'orcidClientId', 'orcidClientSecret'];
    private const ORCID_BACKUP = '/tmp/vestnik-orcid-settings.json';

    private function orcidDummy(bool $on): void
    {
        $siteDao = \PKP\db\DAORegistry::getDAO('SiteDAO');
        $site = $siteDao->getSite();
        if ($on) {
            if (!file_exists(self::ORCID_BACKUP)) {
                $backup = [];
                foreach (self::ORCID_KEYS as $key) {
                    $backup[$key] = $site->getData($key);
                }
                file_put_contents(self::ORCID_BACKUP, json_encode($backup));
            }
            $site->setData('orcidEnabled', true);
            $site->setData('orcidApiType', 'publicSandbox');
            $site->setData('orcidClientId', 'APP-VESTNIKTEST0000');
            $site->setData('orcidClientSecret', 'not-a-real-secret');
            $siteDao->updateObject($site);
            echo "ORCID dummy sandbox keys on\n";
            return;
        }
        if (!file_exists(self::ORCID_BACKUP)) {
            echo "Nothing to restore\n";
            return;
        }
        foreach (json_decode(file_get_contents(self::ORCID_BACKUP), true) as $key => $value) {
            $site->setData($key, $value);
        }
        $siteDao->updateObject($site);
        unlink(self::ORCID_BACKUP);
        echo "ORCID settings restored\n";
    }
}

(new TestRegistrationStateTool($argv ?? []))->execute();
