<?php
/**
 * Пароль при принятии приглашения на роль - по тем же правилам, что при
 * регистрации (модуль vestnikRules, PasswordRules::checkInvitation).
 *
 *   docker cp scripts/test-invitation-password.php vestnik_ojs_app:/var/www/html/tools/
 *   docker exec vestnik_ojs_app php /var/www/html/tools/test-invitation-password.php [tfm]
 */
require(dirname(__FILE__) . '/bootstrap.php');

use APP\facades\Repo;
use Illuminate\Support\Facades\DB;
use PKP\cliTool\CommandLineTool;
use PKP\db\DAORegistry;
use PKP\invitation\invitations\userRoleAssignment\UserRoleAssignmentInvite;
use PKP\security\Role;

class TestInvitationPasswordTool extends CommandLineTool
{
    private array $results = [];

    private function check(string $label, bool $ok, string $detail = ''): void
    {
        $this->results[] = $ok;
        echo ($ok ? 'OK   ' : 'FAIL ') . $label . ($ok || $detail === '' ? '' : " - {$detail}") . "\n";
    }

    /** @return array{0:int,1:string} */
    private function refine(string $path, int $id, string $key, string $username, string $password): array
    {
        $curl = curl_init("http://localhost/{$path}/api/v1/invitations/{$id}/key/{$key}/refine");
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => 'PUT',
            CURLOPT_POSTFIELDS => json_encode(['invitationData' => ['username' => $username, 'password' => $password]]),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_TIMEOUT => 30,
        ]);
        $body = (string) curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        return [$status, $body];
    }

    public function execute()
    {
        $path = $this->argv[0] ?? 'tfm';
        $journal = DAORegistry::getDAO('JournalDAO')->getByPath($path);
        $token = bin2hex(random_bytes(3));
        $email = "invqa_{$token}@vestnik.test";
        $username = "invqa_{$token}";
        $group = Repo::userGroup()->getByRoleIds([Role::ROLE_ID_REVIEWER], $journal->getId(), true)->first();
        $inviter = Repo::user()->getByUsername('admin', true);

        $invitation = new UserRoleAssignmentInvite();
        $invitation->initialize(null, $journal->getId(), $email, $inviter?->getId());
        $invitation->getPayload()->userGroupsToAdd = [[
            'userGroupId' => (int) $group->id, 'dateStart' => date('Y-m-d'), 'dateEnd' => null, 'masthead' => false,
        ]];
        $invitation->getPayload()->givenName = ['ru' => 'Проверка'];
        $invitation->getPayload()->familyName = ['ru' => 'Приглашения'];
        $invitation->updatePayload();
        $invitation->invite();
        $id = (int) $invitation->getId();
        $key = (string) $invitation->getKey();
        echo "Temporary invitation {$id} for {$email}\n";

        try {
            $this->require($id > 0 && $key !== '', 'Invitation was not created');
            foreach ([
                'пароль длиннее 32 символов - отказ' => [str_repeat('Kx7-', 9), 'не длиннее 32'],
                'частый пароль - отказ' => ['1234567890', 'частых'],
                'пароль из одного символа - отказ' => ['aaaaaaaaaaaa', 'повторяющегося'],
                'пароль = имя пользователя - отказ' => [$username, 'совпадает с именем'],
            ] as $label => [$password, $marker]) {
                [$status, $body] = $this->refine($path, $id, $key, $username, $password);
                $this->check($label, $status === 422 && str_contains($body, $marker), "HTTP {$status}: " . mb_substr($body, 0, 160));
            }
            [$status, $body] = $this->refine($path, $id, $key, $username, 'Vestnik-' . bin2hex(random_bytes(4)) . 'Q7');
            $this->check('нормальный пароль принимается', $status === 200, "HTTP {$status}: " . mb_substr($body, 0, 160));
        } finally {
            DB::table('invitations')->where('invitation_id', $id)->delete();
            $curl = curl_init('http://mail:8025/api/v1/search?query=' . rawurlencode('to:"' . $email . '"'));
            curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
            $ids = array_column(json_decode((string) curl_exec($curl), true)['messages'] ?? [], 'ID');
            curl_close($curl);
            if ($ids) {
                $curl = curl_init('http://mail:8025/api/v1/messages');
                curl_setopt_array($curl, [CURLOPT_CUSTOMREQUEST => 'DELETE', CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_POSTFIELDS => json_encode(['IDs' => $ids]), CURLOPT_HTTPHEADER => ['Content-Type: application/json']]);
                curl_exec($curl);
                curl_close($curl);
            }
            echo "Temporary invitation {$id} and its email removed\n";
        }
        $passed = count(array_filter($this->results));
        echo "{$passed} of " . count($this->results) . " checks passed\n";
        exit($passed === count($this->results) && $this->results ? 0 : 1);
    }

    private function require(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }
}

(new TestInvitationPasswordTool($argv ?? []))->execute();
