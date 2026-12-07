<?php
/**
 * Помощники временных сценариев редакционного маршрута: пользователи, роли,
 * решения, рецензии и файлы.
 */

use APP\core\Application;
use APP\facades\Repo;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;
use PKP\core\Core;
use PKP\db\DAORegistry;
use PKP\decision\Decision;
use PKP\mail\mailables\ReviewConfirm;
use PKP\mail\mailables\ReviewRequest;
use PKP\plugins\PluginRegistry;
use PKP\security\Validation;
use PKP\submission\reviewAssignment\ReviewAssignment;

/** One logged-in browser session. */
class PermissionBrowser
{
    private string $jar;
    private string $csrfToken = '';

    public function __construct(private string $base)
    {
        $this->jar = tempnam(sys_get_temp_dir(), 'perm-');
    }

    public function __destruct()
    {
        @unlink($this->jar);
    }

    /** @return array{0:int,1:string,2:string} status, body, redirect target */
    public function get(string $url): array
    {
        return $this->request($url);
    }

    /** @return array{0:int,1:string,2:string} status, body, redirect target */
    public function post(string $url, array $fields, array $headers = []): array
    {
        return $this->request($url, $fields, $headers);
    }

    public function login(string $path, string $username, string $password): void
    {
        // На входе стоит ALTCHA: её проходит браузер, а не сценарий. Обёртка
        // run-php-test.py выключает её на время прогона.
        if (\PKP\config\Config::getVar('captcha', 'altcha') && \PKP\config\Config::getVar('captcha', 'altcha_on_login')) {
            throw new RuntimeException('ALTCHA on login is on: run this scenario with python scripts/run-php-test.py');
        }
        [, $page] = $this->request("{$this->base}/{$path}/ru/login");
        if (!preg_match('/name="csrfToken" value="([^"]+)"/', $page, $match)) {
            throw new RuntimeException('Login form without CSRF token');
        }
        $this->csrfToken = $match[1];
        $this->request("{$this->base}/{$path}/ru/login/signIn", [
            'csrfToken' => $match[1],
            'username' => $username,
            'password' => $password,
        ]);
        [$status, $profile] = $this->request("{$this->base}/{$path}/ru/user/profile");
        if ($status !== 200) {
            throw new RuntimeException("Login failed for {$username}");
        }
        if (!preg_match('/pkp\.currentUser\s*=\s*\{[^}]*"csrfToken":"([^"]+)"/', $profile, $match)) {
            throw new RuntimeException("Authenticated CSRF token missing for {$username}");
        }
        $this->csrfToken = $match[1];
    }

    public function csrfToken(): string
    {
        return $this->csrfToken;
    }

    private function request(string $url, ?array $post = null, array $headers = []): array
    {
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $this->jar,
            CURLOPT_COOKIEFILE => $this->jar,
            CURLOPT_TIMEOUT => 60,
        ]);
        if ($post !== null) {
            curl_setopt($curl, CURLOPT_POST, true);
            curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($post));
        }
        if ($headers) {
            curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
        }
        $body = curl_exec($curl);
        if ($body === false) {
            throw new RuntimeException('HTTP error: ' . curl_error($curl));
        }
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $location = (string) curl_getinfo($curl, CURLINFO_REDIRECT_URL);
        curl_close($curl);
        return [$status, $body, $location];
    }
}

trait WorkflowFixtures
{
    protected function require(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    /** Без пароля вход невозможен: случайный пароль нигде не сохраняется. */
    protected function createUser(string $name, ?string $password = null, string $familyName = 'Workflow Check', array $profileData = []): int
    {
        $this->require(!Repo::user()->getByUsername($name, true), "Existing user {$name}");
        $user = Repo::user()->newDataObject();
        $user->setUsername($name);
        $user->setGivenName('Temporary', 'ru');
        $user->setFamilyName($familyName, 'ru');
        $user->setEmail("{$name}@vestnik.test");
        $user->setCountry('KZ');
        foreach ($profileData as $key => $value) {
            $user->setData($key, $value);
        }
        $user->setPassword(Validation::encryptCredentials($name, $password ?? bin2hex(random_bytes(24))));
        $user->setDateRegistered(Core::getCurrentDate());
        $user->setMustChangePassword($password === null);
        $id = Repo::user()->add($user);
        $this->userIds[] = $id;
        return $id;
    }

    protected function assignRole(string $name, string $path, string $group, array $sections = []): array
    {
        $role = $this->roles->prepare([
            'username' => $name,
            'journalPath' => $path,
            'group' => $group,
            'sections' => $sections,
        ]);
        $this->roles->apply($role);
        return $role;
    }

    /** Ошибки проверки решения: пусто, если решение можно принять. */
    protected function decisionErrors(int $submissionId, int $editorId, int $code, ?int $roundId = null): array
    {
        return Repo::decision()->validate(
            $this->decisionProps($submissionId, $editorId, $code, $roundId),
            Repo::decision()->getDecisionType($code),
            Repo::submission()->get($submissionId),
            $this->router->cliContext
        );
    }

    protected function decide(int $submissionId, int $editorId, int $code, ?int $roundId = null): Decision
    {
        $errors = $this->decisionErrors($submissionId, $editorId, $code, $roundId);
        $this->require(!$errors, "Decision {$code}: " . json_encode($errors, JSON_UNESCAPED_UNICODE));
        $id = Repo::decision()->add(Repo::decision()->newDataObject($this->decisionProps($submissionId, $editorId, $code, $roundId)));
        return Repo::decision()->get($id);
    }

    private function decisionProps(int $submissionId, int $editorId, int $code, ?int $roundId): array
    {
        $props = [
            'decision' => $code,
            'submissionId' => $submissionId,
            'editorId' => $editorId,
            'stageId' => (int) Repo::submission()->get($submissionId)->getData('stageId'),
            'dateDecided' => Core::getCurrentDate(),
        ];
        if ($roundId) {
            $props['reviewRoundId'] = $roundId;
        }
        return $props;
    }

    /** Статус антиплагиата так же, как его ставит страница «Антиплагиат». */
    protected function setOriginality(int $submissionId, int $editorId, string $status, ?int $percent = null): void
    {
        $plugin = PluginRegistry::getPlugin('generic', 'vestnikrulesplugin');
        $this->require((bool) $plugin, 'vestnikRules plugin is not loaded');
        $plugin->recordOriginality(Repo::submission()->get($submissionId), $status, $percent, '', Repo::user()->get($editorId));
    }

    protected function sendMail(string $key, $mailable, int $senderId, int $recipientId): void
    {
        $template = Repo::emailTemplate()->getByKey($this->router->cliContext->getId(), $key);
        $this->require((bool) $template, "Missing email template {$key}");
        $mailable
            ->body($template->getLocalizedData('body'))
            ->subject($template->getLocalizedData('subject'))
            ->sender(Repo::user()->get($senderId))
            ->recipients([Repo::user()->get($recipientId)]);
        Mail::send($mailable);
    }

    protected function submitReview(int $submissionId, int $roundId, int $reviewerId, int $editorId, int $formId, int $recommendation): ReviewAssignment
    {
        $now = Core::getCurrentDate();
        $props = [
            'submissionId' => $submissionId,
            'reviewerId' => $reviewerId,
            'reviewRoundId' => $roundId,
            'stageId' => WORKFLOW_STAGE_ID_EXTERNAL_REVIEW,
            'round' => (int) DB::table('review_rounds')->where('review_round_id', $roundId)->value('round'),
            'reviewMethod' => ReviewAssignment::SUBMISSION_REVIEW_METHOD_DOUBLEANONYMOUS,
            'reviewFormId' => $formId,
            'dateAssigned' => $now,
            'dateNotified' => $now,
            'dateResponseDue' => date('Y-m-d H:i:s', strtotime('+14 days')),
            'dateDue' => date('Y-m-d H:i:s', strtotime('+28 days')),
        ];
        $errors = Repo::reviewAssignment()->validate(null, $props, $this->router->cliContext);
        $this->require(!$errors, 'Review assignment: ' . json_encode($errors, JSON_UNESCAPED_UNICODE));
        $reviewId = Repo::reviewAssignment()->add(Repo::reviewAssignment()->newDataObject($props));
        $this->sendMail('REVIEW_REQUEST', new ReviewRequest($this->router->cliContext,
            Repo::submission()->get($submissionId), Repo::reviewAssignment()->get($reviewId)), $editorId, $reviewerId);
        $this->sendMail('REVIEW_CONFIRM', new ReviewConfirm(Repo::submission()->get($submissionId),
            Repo::reviewAssignment()->get($reviewId), $this->router->cliContext), $reviewerId, $editorId);

        $elementDao = DAORegistry::getDAO('ReviewFormElementDAO');
        $responseDao = DAORegistry::getDAO('ReviewFormResponseDAO');
        $criteria = 0;
        foreach ($elementDao->getByReviewFormId($formId)->toArray() as $element) {
            $response = $responseDao->newDataObject();
            $response->setReviewId($reviewId);
            $response->setReviewFormElementId($element->getId());
            if ($element->getElementType() === \PKP\reviewForm\ReviewFormElement::REVIEW_FORM_ELEMENT_TYPE_RADIO_BUTTONS) {
                $response->setResponseType('int');
                $response->setValue(0);
                $criteria++;
            } else {
                $response->setResponseType('string');
                $response->setValue('Temporary local review for workflow verification.');
            }
            $responseDao->insertObject($response);
        }
        $this->require($criteria === 8, "Expected 8 review criteria, got {$criteria}");

        Repo::reviewAssignment()->edit(Repo::reviewAssignment()->get($reviewId), [
            'dateConfirmed' => $now,
            'dateCompleted' => $now,
            'recommendation' => $recommendation,
            'considered' => ReviewAssignment::REVIEW_ASSIGNMENT_CONSIDERED,
        ]);
        $review = Repo::reviewAssignment()->get($reviewId);
        $this->require($review->getStatus() === ReviewAssignment::REVIEW_ASSIGNMENT_STATUS_COMPLETE,
            "Review {$reviewId} is not complete");
        return $review;
    }

    protected function addFile(int $submissionId, int $userId, int $stage, ?int $roundId = null, ?int $galleyId = null): int
    {
        $contextId = $this->router->cliContext->getId();
        $target = sprintf('journals/%d/articles/%d/workflow-%s.pdf', $contextId, $submissionId, bin2hex(random_bytes(4)));
        $fileId = app(\PKP\services\PKPFileService::class)->add($this->pdfPath, $target);
        $props = [
            'fileId' => $fileId,
            'submissionId' => $submissionId,
            'fileStage' => $stage,
            'genreId' => DAORegistry::getDAO('GenreDAO')->getByKey('SUBMISSION', $contextId)->getId(),
            'uploaderUserId' => $userId,
            'name' => ['ru' => 'Temporary workflow check.pdf'],
        ];
        if ($roundId) {
            $props['assocType'] = Application::ASSOC_TYPE_REVIEW_ROUND;
            $props['assocId'] = $roundId;
        }
        if ($galleyId) {
            $props['assocType'] = Application::ASSOC_TYPE_REPRESENTATION;
            $props['assocId'] = $galleyId;
        }
        return Repo::submissionFile()->add(Repo::submissionFile()->newDataObject($props));
    }
}
