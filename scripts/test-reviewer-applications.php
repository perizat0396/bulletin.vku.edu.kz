<?php
/**
 * Проверка заявок в рецензенты (модуль vestnikRules, ReviewerApplications) на
 * временных пользователях, по HTTP, как браузер.
 */
require(dirname(__FILE__) . '/bootstrap.php');
require(dirname(__FILE__) . '/editorial-roles.php');
require(dirname(__FILE__) . '/workflow-fixtures.php');

use APP\core\Application;
use APP\facades\Repo;
use APP\plugins\generic\vestnikRules\ReviewerApplicationReminderTask;
use APP\plugins\generic\vestnikRules\ReviewerApplications;
use Illuminate\Support\Facades\DB;
use PKP\cliTool\CommandLineTool;
use PKP\config\Config;
use PKP\db\DAORegistry;
use PKP\plugins\PluginRegistry;
use PKP\security\Role;

class TestReviewerApplicationsTool extends CommandLineTool
{
    use WorkflowFixtures;

    private const BASE = 'http://localhost';
    private const MAILPIT = 'http://mail:8025';

    private array $userIds = [];
    private EditorialRoles $roles;

    private function name(string $role, string $token): string
    {
        return "revapp_{$role}_{$token}";
    }

    private function csrf(string $html): string
    {
        $this->require(preg_match('/name="csrfToken" value="([^"]+)"/', $html, $match) === 1, 'No CSRF token');
        return $match[1];
    }

    private function application(int $userId, int $contextId): ?object
    {
        return ReviewerApplications::table()->where('user_id', $userId)->where('context_id', $contextId)
            ->orderByDesc('application_id')->first();
    }

    private function mails(string $address): array
    {
        $response = Application::get()->getHttpClient()->request('GET', self::MAILPIT . '/api/v1/search', [
            'query' => ['query' => 'to:"' . $address . '"'],
        ]);
        return json_decode((string) $response->getBody(), true)['messages'] ?? [];
    }

    private function waitMail(string $address, string $subjectPart, int $timeout = 90): bool
    {
        $end = time() + $timeout;
        while (time() < $end) {
            foreach ($this->mails($address) as $message) {
                if (str_contains((string) $message['Subject'], $subjectPart)) {
                    return true;
                }
            }
            sleep(2);
        }
        return false;
    }

    private function scenario(string $token): void
    {
        PluginRegistry::loadCategory('generic', true);
        $password = bin2hex(random_bytes(16));
        $tfm = DAORegistry::getDAO('JournalDAO')->getByPath('tfm');
        $profile = fn (string $degree) => ['vestnikAcademicDegree' => $degree, 'vestnikCity' => 'Ust-Kamenogorsk', 'affiliation' => ['ru' => 'VKU']];
        $master = $this->createUser($this->name('master', $token), $password, 'RevappMaster' . $token, $profile('master'));
        $phd = $this->createUser($this->name('phd', $token), $password, 'RevappPhd' . $token, $profile('phd'));
        $this->createUser($this->name('secretary', $token), $password, 'RevappSecretary' . $token);
        $this->createUser($this->name('natsecretary', $token), $password, 'RevappNat' . $token);
        $this->assignRole($this->name('secretary', $token), 'tfm', 'Section editor');
        $this->assignRole($this->name('natsecretary', $token), 'nat', 'Section editor');

        // Заявка магистра: без опыта - отказ, с опытом - принята, роли нет.
        $applicant = new PermissionBrowser(self::BASE);
        $applicant->login('tfm', $this->name('master', $token), $password);
        [$status, $html] = $applicant->get(self::BASE . '/tfm/ru/reviewerapply');
        $this->require($status === 200 && str_contains($html, 'name="topics"'), "Apply page HTTP {$status}");
        $csrf = $this->csrf($html);
        [$status, $html] = $applicant->post(self::BASE . '/tfm/ru/reviewerapply/send', ['csrfToken' => $csrf, 'topics' => 'heat transfer', 'experience' => '']);
        $this->require(!$this->application($master, $tfm->getId()) && str_contains($html, '20'), 'Master applied without experience');
        [, , $location] = $applicant->post(self::BASE . '/tfm/ru/reviewerapply/send', ['csrfToken' => $csrf, 'topics' => 'heat transfer, numerical methods',
            'experience' => 'Five papers on heat transfer in multilayer walls, 2019-2025.']);
        $row = $this->application($master, $tfm->getId());
        $this->require($row && $row->status === 'pending' && str_contains($location, 'sent=1'), "Master application not created: {$location}");
        $this->require(!ReviewerApplications::isReviewer($master, (int) $tfm->getId()), 'Reviewer role granted before approval');
        [, $html] = $applicant->get(self::BASE . '/tfm/ru/reviewerapply');
        $this->require(!str_contains($html, 'name="topics"'), 'Second application form shown while pending');
        [, , $location] = $applicant->post(self::BASE . '/tfm/ru/reviewerapply/send', ['csrfToken' => $csrf, 'topics' => 'again', 'experience' => str_repeat('x', 30)]);
        $this->require(ReviewerApplications::table()->where('user_id', $master)->count() === 1, 'Second application accepted while pending');
        [$status] = $applicant->get(self::BASE . '/tfm/ru/reviewerapplications');
        $this->require($status !== 200, 'Applicant opened the applications page');

        // PhD: опыт не обязателен.
        $phdBrowser = new PermissionBrowser(self::BASE);
        $phdBrowser->login('tfm', $this->name('phd', $token), $password);
        [, $html] = $phdBrowser->get(self::BASE . '/tfm/ru/reviewerapply');
        $phdBrowser->post(self::BASE . '/tfm/ru/reviewerapply/send', ['csrfToken' => $this->csrf($html), 'topics' => 'optics', 'experience' => '']);
        $phdRow = $this->application($phd, $tfm->getId());
        $this->require($phdRow && $phdRow->status === 'pending', 'PhD application without experience refused');

        // Письмо секретарю о новой заявке.
        $this->require($this->waitMail($this->name('secretary', $token) . '@vestnik.test', 'RevappMaster'), 'No new-application email to the secretary');

        // Секретарь другой серии: не видит и не решает.
        $nat = new PermissionBrowser(self::BASE);
        $nat->login('nat', $this->name('natsecretary', $token), $password);
        [$status, $html] = $nat->get(self::BASE . '/nat/ru/reviewerapplications');
        $this->require($status === 200 && !str_contains($html, "vestnik-application-{$row->application_id}"), 'Another series sees the application');
        $nat->post(self::BASE . '/nat/ru/reviewerapplications/approve', ['csrfToken' => $nat->csrfToken(), 'applicationId' => $row->application_id]);
        $this->require(ReviewerApplications::get((int) $row->application_id)->status === 'pending', 'Another series approved the application');

        // Секретарь серии: видит, одобряет и отклоняет.
        $secretary = new PermissionBrowser(self::BASE);
        $secretary->login('tfm', $this->name('secretary', $token), $password);
        [$status, $html] = $secretary->get(self::BASE . '/tfm/ru/reviewerapplications');
        $this->require($status === 200 && str_contains($html, "vestnik-application-{$row->application_id}")
            && str_contains($html, "vestnik-application-{$phdRow->application_id}") && str_contains($html, 'Five papers'), 'Secretary does not see the applications');
        $csrf = $this->csrf($html);
        [, , $location] = $secretary->post(self::BASE . '/tfm/ru/reviewerapplications/approve', ['csrfToken' => 'wrong', 'applicationId' => $row->application_id]);
        $this->require(ReviewerApplications::get((int) $row->application_id)->status === 'pending', 'Approved without CSRF');
        [, , $location] = $secretary->post(self::BASE . '/tfm/ru/reviewerapplications/approve', ['csrfToken' => $csrf, 'applicationId' => $row->application_id]);
        $this->require(str_contains($location, 'done=approved') && ReviewerApplications::isReviewer($master, (int) $tfm->getId()), "Approve failed: {$location}");
        [, , $location] = $secretary->post(self::BASE . '/tfm/ru/reviewerapplications/reject', ['csrfToken' => $csrf, 'applicationId' => $phdRow->application_id, 'reason' => "Outside the series scope {$token}"]);
        $rejected = ReviewerApplications::get((int) $phdRow->application_id);
        $this->require(str_contains($location, 'done=rejected') && $rejected->status === 'rejected' && !ReviewerApplications::isReviewer($phd, (int) $tfm->getId()), "Reject failed: {$location}");
        $this->require(ReviewerApplications::blocker($phd, (int) $tfm->getId()) === 'retry', 'New application allowed right after a decline');
        $this->require(ReviewerApplications::blocker($master, (int) $tfm->getId()) === 'reviewer', 'Approved applicant may apply again');

        // Письма заявителям о решении.
        $this->require($this->waitMail($this->name('master', $token) . '@vestnik.test', ''), 'No approval email');
        $this->require($this->waitMail($this->name('phd', $token) . '@vestnik.test', ''), 'No decline email');
        $declineFound = false;
        foreach ($this->mails($this->name('phd', $token) . '@vestnik.test') as $message) {
            $full = json_decode((string) Application::get()->getHttpClient()->request('GET', self::MAILPIT . '/api/v1/message/' . $message['ID'])->getBody(), true);
            $declineFound = $declineFound || str_contains((string) ($full['HTML'] ?? ''), "Outside the series scope {$token}");
        }
        $this->require($declineFound, 'Decline reason missing in the email');

        // Напоминание: заявка старше 7 дней.
        $old = ReviewerApplications::create(Repo::user()->get($phd, true), $tfm, 'old topic', '');
        ReviewerApplications::table()->where('application_id', $old)->update(['created_at' => date('Y-m-d H:i:s', time() - 8 * 86400), 'status' => 'pending']);
        $task = new ReviewerApplicationReminderTask();
        $method = new ReflectionMethod($task, 'executeActions');
        $method->setAccessible(true);
        $method->invoke($task);
        $this->require(ReviewerApplications::get($old)->reminded_at !== null, 'Reminder not marked');
        $this->require($this->waitMail($this->name('secretary', $token) . '@vestnik.test', '7') || count($this->mails($this->name('secretary', $token) . '@vestnik.test')) >= 3,
            'No reminder email to the secretary');
        echo "tfm: apply, rules, access, approve, decline, emails, reminder OK\n";
    }

    public function execute()
    {
        $this->require(Config::getVar('email', 'smtp_server') === 'mail', 'Mailpit SMTP is required');
        $this->roles = new EditorialRoles();
        if (($this->argv[0] ?? '') === '--cleanup') {
            $token = $this->argv[1] ?? '';
            $this->require((bool) preg_match('/^[a-f0-9]{6}$/', $token), 'Expected six-character test token');
            $this->cleanup($token);
            return;
        }
        $token = bin2hex(random_bytes(3));
        echo "Temporary run token: {$token}\n";
        $failure = null;
        try {
            $this->scenario($token);
        } catch (Throwable $error) {
            $failure = $error;
            fwrite(STDERR, 'Scenario failed: ' . $error->getMessage() . PHP_EOL);
        } finally {
            $this->cleanup($token);
        }
        if ($failure) {
            throw $failure;
        }
    }

    /** Временные пользователи (заявки удаляются вместе с ними) и их письма. */
    private function cleanup(string $token): void
    {
        $users = DB::table('users')->where('username', 'like', 'revapp\_%')->get()
            ->filter(fn ($user) => str_ends_with($user->username, '_' . $token));
        $ids = [];
        foreach ($users as $row) {
            foreach ($this->mails($row->email) as $message) {
                $ids[] = $message['ID'];
            }
            if ($user = Repo::user()->get((int) $row->user_id, true)) {
                Repo::user()->delete($user);
            }
        }
        if ($ids) {
            Application::get()->getHttpClient()->request('DELETE', self::MAILPIT . '/api/v1/messages', ['json' => ['IDs' => $ids]]);
        }
        echo "Temporary reviewer application data for {$token} removed\n";
    }
}

(new TestReviewerApplicationsTool($argv ?? []))->execute();
