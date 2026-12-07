<?php
/**
 * Письма на языке получателя (модуль vestnikRules, EmailLanguage).
 */
require(dirname(__FILE__) . '/bootstrap.php');
require(dirname(__FILE__) . '/editorial-roles.php');
require(dirname(__FILE__) . '/workflow-fixtures.php');

use APP\core\Application;
use APP\core\PageRouter;
use APP\facades\Repo;
use APP\plugins\generic\vestnikRules\EmailLanguage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PKP\cliTool\CommandLineTool;
use PKP\config\Config;
use PKP\context\Context;
use PKP\core\Core;
use PKP\core\PKPRequest;
use PKP\db\DAORegistry;
use PKP\decision\Decision;
use PKP\facades\Locale;
use PKP\mail\mailables\ReviewRemind;
use PKP\mail\mailables\SubmissionAcknowledgement;
use PKP\mail\mailables\SubmissionAcknowledgementOtherAuthors;
use PKP\submissionFile\SubmissionFile;
use PKP\submission\reviewAssignment\ReviewAssignment;

class EmailLanguageRouter extends PageRouter
{
    public ?Context $cliContext = null;

    public function getContext(PKPRequest $request, bool $forceReload = false): ?Context
    {
        return $this->cliContext;
    }
}

class TestEmailLanguageTool extends CommandLineTool
{
    use WorkflowFixtures;

    private const MAILPIT = 'http://mail:8025/api/v1';

    private array $userIds = [];
    private ?string $pdfPath = null;
    private EmailLanguageRouter $router;
    private EditorialRoles $roles;
    private array $ids = [];
    private array $results = [];

    private function name(string $role, string $token): string
    {
        return "mailqa_{$role}_{$token}";
    }

    private function check(string $label, bool $ok, string $detail = ''): void
    {
        $this->results[] = $ok;
        echo ($ok ? 'OK   ' : 'FAIL ') . $label . ($ok || $detail === '' ? '' : " - {$detail}") . "\n";
    }

    private function mailpit(string $path, string $method = 'GET', ?array $body = null): array
    {
        $curl = curl_init(self::MAILPIT . $path);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_TIMEOUT => 20]);
        if ($body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body));
            curl_setopt($curl, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        }
        $response = curl_exec($curl);
        curl_close($curl);
        return json_decode((string) $response, true) ?: [];
    }

    /** Темы писем на адрес (ждёт очередь до 60 секунд, если ждём письмо). */
    private function subjects(string $address, int $atLeast = 1): array
    {
        $end = time() + 60;
        do {
            $found = $this->mailpit('/search?query=' . rawurlencode('to:"' . $address . '"'))['messages'] ?? [];
            if (count($found) >= $atLeast) {
                break;
            }
            sleep(2);
        } while (time() < $end);
        return array_map(fn ($message) => (string) $message['Subject'], $found);
    }

    /** Тема шаблона на языке с подставленными данными письма. */
    private function expectedSubject($mailable, string $key, Context $context, string $locale): string
    {
        $template = Repo::emailTemplate()->getByKey($context->getId(), $key);
        $subject = app('mailer')->compileParams((string) $template->getData('subject', $locale), $mailable->getData($locale));
        return htmlspecialchars_decode(strip_tags($subject), ENT_QUOTES | ENT_HTML5);
    }

    /**
     * Письмо по шаблону на языке, на котором «работает» отправитель; как в
     * OJS: получатели - пользователи или авторы статьи (recipients()).
     */
    private function send($mailable, string $key, Context $context, string $senderLocale, array $recipients, ?string $body = null): void
    {
        Locale::setLocale($senderLocale);
        $template = Repo::emailTemplate()->getByKey($context->getId(), $key);
        // Письма от имени редактора (напоминание рецензенту) - sender(), прочие - from().
        if (in_array(\PKP\mail\traits\Sender::class, class_uses($mailable), true)) {
            $mailable->sender(Repo::user()->get($this->ids['secretary'], true));
        } else {
            $mailable->from($context->getData('supportEmail'), $context->getData('supportName'));
        }
        $mailable->recipients($recipients)
            ->subject($template->getLocalizedData('subject', $senderLocale))
            ->body($body ?? $template->getLocalizedData('body', $senderLocale));
        Mail::send($mailable);
    }

    private function run(string $path, string $token): void
    {
        $journal = DAORegistry::getDAO('JournalDAO')->getByPath($path);
        $this->require($journal && $journal->getData('enabled'), "Journal {$path} is unavailable");
        $this->router->cliContext = $journal;
        $contextId = $journal->getId();
        $primary = (string) $journal->getPrimaryLocale();
        $sections = [];
        foreach (Repo::section()->getCollector()->filterByContextIds([$contextId])->getMany() as $section) {
            if (!$section->getData('isInactive')) {
                $sections[$section->getLocalizedData('abbrev')] = $section->getId();
            }
        }
        $codes = array_keys($sections);

        $password = bin2hex(random_bytes(16));
        $groups = [
            'author' => ['Author', [], 'kk'],
            'secretary' => ['Section editor', $codes, 'ru'],
            'reven' => ['Reviewer', [], 'en'],
            'revnone' => ['Reviewer', [], null],
            'revkk' => ['Reviewer', [], 'kk'],
        ];
        $prepared = [];
        foreach ($groups as $role => [$group, $sectionCodes, $locale]) {
            $this->ids[$role] = $this->createUser($this->name($role, $token), $password, 'Mailqa' . ucfirst($role));
            if ($locale) {
                $user = Repo::user()->get($this->ids[$role], true);
                Repo::user()->edit($user, [EmailLanguage::FIELD => $locale]);
            }
            $prepared[$role] = $this->assignRole($this->name($role, $token), $path, $group, $sectionCodes);
        }
        $email = fn ($role) => $this->name($role, $token) . '@vestnik.test';
        $userOf = fn ($role) => Repo::user()->get($this->ids[$role], true);

        // Статья автора; соавтор без учётной записи.
        $submission = Repo::submission()->newDataObject([
            'contextId' => $contextId, 'submitterId' => $this->ids['author'],
            'stageId' => WORKFLOW_STAGE_ID_SUBMISSION, 'submissionProgress' => 1, 'locale' => 'ru',
        ]);
        $publication = Repo::publication()->newDataObject([
            'sectionId' => $sections[$codes[0]],
            'title' => ['ru' => "Временная проверка писем {$token}", 'kk' => "Хаттарды тексеру {$token}", 'en' => "Email check {$token}"],
            'abstract' => ['ru' => '<p>Локальная проверка.</p>'],
        ]);
        $submissionId = Repo::submission()->add($submission, $publication, $journal);
        $publication = Repo::submission()->get($submissionId)->getCurrentPublication();
        Repo::author()->add(Repo::author()->newDataObject([
            'publicationId' => $publication->getId(), 'givenName' => ['ru' => 'Соавтор'], 'familyName' => ['ru' => 'Mailqa'],
            'email' => "mailqa_coauthor_{$token}@vestnik.test", 'country' => 'KZ',
            'userGroupId' => $prepared['author'][2], 'includeInBrowse' => true, 'seq' => 1,
        ]));
        Repo::stageAssignment()->build($submissionId, $prepared['author'][2], $this->ids['author'], false, true);
        $this->addFile($submissionId, $this->ids['author'], SubmissionFile::SUBMISSION_FILE_SUBMISSION);
        Repo::submission()->submit(Repo::submission()->get($submissionId), $journal);
        $submission = Repo::submission()->get($submissionId);

        $this->check('язык получателя: выбранный, без выбора - основной язык серии',
            EmailLanguage::forUser($userOf('author'), $journal) === 'kk'
            && EmailLanguage::forUser($userOf('revnone'), $journal) === $primary);

        // 1. Подтверждение подачи: автор (kk), отправитель работает по-русски.
        $ack = new SubmissionAcknowledgement($journal, $submission);
        $expected = $this->expectedSubject(new SubmissionAcknowledgement($journal, $submission), 'SUBMISSION_ACK', $journal, 'kk');
        $this->send($ack, 'SUBMISSION_ACK', $journal, 'ru', [$userOf('author')]);
        $got = $this->subjects($email('author'));
        $this->check('подтверждение подачи автору - на казахском (отправитель по-русски)', in_array($expected, $got, true),
            json_encode([$expected, $got], JSON_UNESCAPED_UNICODE));

        // 2. Соавтор без учётной записи - язык подавшего автора (kk).
        $coauthors = $submission->getCurrentPublication()->getData('authors')
            ->filter(fn ($author) => $author->getEmail() === "mailqa_coauthor_{$token}@vestnik.test")->values()->all();
        $others = new SubmissionAcknowledgementOtherAuthors($journal, $submission, collect([$userOf('author')]));
        $expected = $this->expectedSubject(new SubmissionAcknowledgementOtherAuthors($journal, $submission, collect([$userOf('author')])),
            SubmissionAcknowledgementOtherAuthors::getEmailTemplateKey(), $journal, 'kk');
        $this->send($others, SubmissionAcknowledgementOtherAuthors::getEmailTemplateKey(), $journal, 'ru', $coauthors);
        $got = $this->subjects("mailqa_coauthor_{$token}@vestnik.test");
        $this->check('соавтор без учётной записи - на языке автора (kk)', in_array($expected, $got, true),
            json_encode([$expected, $got], JSON_UNESCAPED_UNICODE));

        // 3. Рецензирование: приглашение рецензенту (en), ответ - секретарю (ru);
        // отправитель работает по-казахски.
        $this->setOriginality($submissionId, $this->ids['secretary'], 'passed', 85);
        $this->decide($submissionId, $this->ids['secretary'], Decision::EXTERNAL_REVIEW);
        $round = DAORegistry::getDAO('ReviewRoundDAO')->getReviewRound($submissionId, WORKFLOW_STAGE_ID_EXTERNAL_REVIEW, 1);
        $form = DAORegistry::getDAO('ReviewFormDAO')->getByAssocId(Application::getContextAssocType(), $contextId)->toArray()[0];
        Locale::setLocale('kk');
        $review = $this->submitReview($submissionId, $round->getId(), $this->ids['reven'], $this->ids['secretary'], $form->getId(),
            ReviewAssignment::SUBMISSION_REVIEWER_RECOMMENDATION_ACCEPT);
        $expected = $this->expectedSubject(new \PKP\mail\mailables\ReviewRequest($journal, Repo::submission()->get($submissionId), $review), 'REVIEW_REQUEST', $journal, 'en');
        $got = $this->subjects($email('reven'));
        $this->check('приглашение рецензенту - на английском (отправитель по-казахски)', in_array($expected, $got, true),
            json_encode([$expected, $got], JSON_UNESCAPED_UNICODE));
        $expected = $this->expectedSubject(new \PKP\mail\mailables\ReviewConfirm(Repo::submission()->get($submissionId), $review, $journal), 'REVIEW_CONFIRM', $journal, 'ru');
        $got = $this->subjects($email('secretary'));
        $this->check('ответ рецензента секретарю - на русском', in_array($expected, $got, true),
            json_encode([$expected, $got], JSON_UNESCAPED_UNICODE));

        // 4. Напоминание рецензенту без выбора - основной язык серии.
        $remind = new ReviewRemind($journal, Repo::submission()->get($submissionId), $review);
        $expected = $this->expectedSubject(new ReviewRemind($journal, Repo::submission()->get($submissionId), $review), 'REVIEW_REMIND', $journal, $primary);
        $this->send($remind, 'REVIEW_REMIND', $journal, 'en', [$userOf('revnone')]);
        $got = $this->subjects($email('revnone'));
        $this->check("без выбора языка - основной язык серии ({$primary})", in_array($expected, $got, true),
            json_encode([$expected, $got], JSON_UNESCAPED_UNICODE));

        // 5. Текст правили вручную - не трогаем.
        $edited = new ReviewRemind($journal, Repo::submission()->get($submissionId), $review);
        $before = count($this->subjects($email('reven')));
        $this->send($edited, 'REVIEW_REMIND', $journal, 'ru', [$userOf('reven')], '<p>Уважаемый рецензент, напоминаем о сроке. Это текст, исправленный вручную.</p>');
        $all = $this->mailpit('/search?query=' . rawurlencode('to:"' . $email('reven') . '"'))['messages'] ?? [];
        $this->subjects($email('reven'), $before + 1);
        $latest = $this->mailpit('/search?query=' . rawurlencode('to:"' . $email('reven') . '"'))['messages'][0] ?? null;
        $text = $latest ? (string) ($this->mailpit('/message/' . $latest['ID'])['Text'] ?? '') : '';
        $this->check('правленый вручную текст остаётся как есть', str_contains($text, 'исправленный вручную'), mb_substr($text, 0, 120));
        unset($all);

        // 6. Получатели с разными языками - как выбрал отправитель.
        $mixed = new ReviewRemind($journal, Repo::submission()->get($submissionId), $review);
        $expected = $this->expectedSubject(new ReviewRemind($journal, Repo::submission()->get($submissionId), $review), 'REVIEW_REMIND', $journal, 'ru');
        $this->send($mixed, 'REVIEW_REMIND', $journal, 'ru', [$userOf('author'), $userOf('reven')]);
        $got = $this->subjects($email('author'), 2);
        $this->check('разные языки у получателей - язык отправителя (ru)', in_array($expected, $got, true),
            json_encode([$expected, $got], JSON_UNESCAPED_UNICODE));

        // 7. Окно письма на странице решения - на языке автора (kk), хотя
        // секретарь открывает страницу по-русски.
        $browser = new PermissionBrowser('http://localhost');
        $browser->login($path, $this->name('secretary', $token), $password);
        $roundId = $round->getId();
        [$status, $page] = $browser->get("http://localhost/{$path}/ru/decision/record/{$submissionId}?decision=" . Decision::PENDING_REVISIONS . "&reviewRoundId={$roundId}");
        // Язык окна - поле locale прямо перед списком языков окна (locales);
        // сам список содержит все языки, по нему проверять нельзя.
        preg_match_all('/"locale":"([a-z]{2})","locales":\[/', $page, $composer);
        // В решении «Требуются доработки» два окна: письмо автору и письмо
        // рецензенту (у него выбран английский).
        $this->check('окна писем в решении - на языке получателей: автору kk, рецензенту en (страница по-русски)',
            $status === 200 && $composer[1] === ['kk', 'en'],
            "HTTP {$status}, " . json_encode($composer[1]));

        // 7б. Окно «Добавить рецензента»: текст приглашения для рецензента
        // с казахским - на казахском (секретарь работает по-русски), письмо
        // уходит с казахской темой.
        $grid = "http://localhost/{$path}/\$\$\$call\$\$\$/grid/users/reviewer/reviewer-grid";
        $query = "submissionId={$submissionId}&stageId=" . WORKFLOW_STAGE_ID_EXTERNAL_REVIEW . "&reviewRoundId={$roundId}";
        $csrf = ['X-CSRF-TOKEN: ' . $browser->csrfToken()];
        [, $ruJson] = $browser->post("{$grid}/fetch-template-body?{$query}", ['template' => 'REVIEW_REQUEST'], $csrf);
        [, $kkJson] = $browser->post("{$grid}/fetch-template-body?{$query}", ['template' => 'REVIEW_REQUEST', 'reviewerId' => $this->ids['revkk']], $csrf);
        $ruBody = (string) (json_decode($ruJson, true)['content'] ?? '');
        $kkData = json_decode($kkJson, true) ?: [];
        $this->check('окно «Добавить рецензента»: текст на языке рецензента (kk), без выбора - как в OJS',
            ($kkData['vestnikLocale'] ?? '') === 'kk' && ($kkData['content'] ?? '') !== '' && $ruBody !== '' && $kkData['content'] !== $ruBody,
            mb_substr($kkJson, 0, 200));
        $browser->post("{$grid}/update-reviewer?{$query}", [
            'csrfToken' => $browser->csrfToken(), 'reviewerId' => $this->ids['revkk'], 'template' => 'REVIEW_REQUEST',
            'personalMessage' => (string) ($kkData['content'] ?? ''), 'vestnikMessageLocale' => 'kk',
            'responseDueDate' => date('Y-m-d', strtotime('+14 days')), 'reviewDueDate' => date('Y-m-d', strtotime('+28 days')),
            'reviewMethod' => ReviewAssignment::SUBMISSION_REVIEW_METHOD_DOUBLEANONYMOUS,
            'selectionType' => 1, 'submissionId' => $submissionId, 'stageId' => WORKFLOW_STAGE_ID_EXTERNAL_REVIEW, 'reviewRoundId' => $roundId,
        ], $csrf);
        $invite = Repo::reviewAssignment()->getCollector()->filterByReviewRoundIds([$roundId])->filterByReviewerIds([$this->ids['revkk']])->getMany()->first();
        $expected = $invite ? $this->expectedSubject(new \PKP\mail\mailables\ReviewRequest($journal, Repo::submission()->get($submissionId), $invite), 'REVIEW_REQUEST', $journal, 'kk') : '(нет назначения)';
        $got = $invite ? $this->subjects($email('revkk')) : [];
        $this->check('приглашение из окна «Добавить рецензента» - с казахской темой', in_array($expected, $got, true),
            json_encode([$expected, $got], JSON_UNESCAPED_UNICODE));

        // 7а. Профиль, «Контакты»: поле «Язык писем» с выбранным языком,
        // смена сохраняется.
        $authorBrowser = new PermissionBrowser('http://localhost');
        $authorBrowser->login($path, $this->name('author', $token), $password);
        // Служебные адреса ($$$call$$$) - без языка в пути.
        [, $tab] = $authorBrowser->get("http://localhost/{$path}/\$\$\$call\$\$\$/tab/user/profile-tab/contact");
        $form = (string) (json_decode($tab, true)['content'] ?? '');
        $this->check('профиль: поле «Язык писем», выбран казахский',
            (bool) preg_match('/<option[^>]*value="kk"[^>]*selected/', $form) && str_contains($form, 'name="vestnikEmailLocale"'),
            mb_substr(preg_replace('/\s+/', ' ', $tab), 0, 300));
        $authorBrowser->post("http://localhost/{$path}/\$\$\$call\$\$\$/tab/user/profile-tab/save-contact", [
            'csrfToken' => $authorBrowser->csrfToken(), 'email' => $email('author'), 'country' => 'KZ',
            'vestnikCity' => 'Усть-Каменогорск', 'vestnikEmailLocale' => 'en',
        ], ['X-CSRF-TOKEN: ' . $authorBrowser->csrfToken()]);
        $this->check('профиль: смена языка писем сохраняется',
            (string) Repo::user()->get($this->ids['author'], true)->getData(EmailLanguage::FIELD) === 'en');
        Repo::user()->edit(Repo::user()->get($this->ids['author'], true), [EmailLanguage::FIELD => 'kk']);

        // 8. Свои письма модуля: блокировка входа - на языке владельца (kk).
        Locale::setLocale('en');
        (new \APP\plugins\generic\vestnikRules\SendLoginLockedMail($this->ids['author'], $contextId, 'en'))->handle();
        Locale::setLocale('kk');
        $expected = __('plugins.generic.vestnikRules.login.lockedMail.subject', [], 'kk');
        $got = $this->subjects($email('author'), 3);
        $this->check('письмо о блокировке входа - на казахском', in_array($expected, $got, true),
            json_encode([$expected, $got], JSON_UNESCAPED_UNICODE));
    }

    public function execute()
    {
        $this->require(Config::getVar('email', 'smtp_server') === 'mail', 'Mailpit SMTP is required');
        $target = $this->argv[0] ?? 'tfm';
        $this->roles = new EditorialRoles();
        $this->router = new EmailLanguageRouter();
        $this->router->setApplication(Application::get());
        Application::get()->getRequest()->setRouter($this->router);
        if ($target === '--cleanup') {
            $token = $this->argv[1] ?? '';
            $this->require((bool) preg_match('/^[a-f0-9]{6}$/', $token), 'Expected six-character test token');
            $this->cleanup($token);
            return;
        }
        $token = bin2hex(random_bytes(3));
        echo "Temporary run token: {$token}\n";
        $this->pdfPath = tempnam(sys_get_temp_dir(), 'mailqa-');
        $pdf = new \Mpdf\Mpdf(['tempDir' => sys_get_temp_dir(), 'default_font' => 'dejavusans']);
        $pdf->WriteHTML('<h1>Temporary email language check</h1>');
        $pdf->Output($this->pdfPath, \Mpdf\Output\Destination::FILE);
        $failure = null;
        try {
            $this->run($target, $token);
        } catch (Throwable $error) {
            $failure = $error;
            fwrite(STDERR, 'Scenario failed: ' . $error->getMessage() . PHP_EOL);
        } finally {
            $this->cleanup($token);
            @unlink($this->pdfPath);
        }
        if ($failure) {
            throw $failure;
        }
        $passed = count(array_filter($this->results));
        echo "{$passed} of " . count($this->results) . " checks passed\n";
        if ($passed !== count($this->results)) {
            exit(1);
        }
    }

    private function cleanup(string $token): void
    {
        $users = DB::table('users')->where('username', 'like', 'mailqa\_%')->get()
            ->filter(fn ($user) => str_ends_with($user->username, '_' . $token));
        $authorIds = $users->filter(fn ($user) => str_starts_with($user->username, 'mailqa_author_'))->pluck('user_id')->all();
        foreach (DB::table('stage_assignments')->whereIn('user_id', $authorIds)->distinct()->pluck('submission_id') as $id) {
            if ($submission = Repo::submission()->get($id)) {
                $this->router->cliContext = DAORegistry::getDAO('JournalDAO')->getById($submission->getData('contextId'));
                Repo::submission()->delete($submission);
            }
        }
        foreach ($users as $user) {
            if ($object = Repo::user()->get((int) $user->user_id, true)) {
                Repo::user()->delete($object);
            }
        }
        $ids = array_column($this->mailpit('/search?query=' . rawurlencode('to:"_' . $token . '@vestnik.test"'))['messages'] ?? [], 'ID');
        foreach (['author', 'secretary', 'reven', 'revnone', 'revkk', 'coauthor'] as $role) {
            foreach ($this->mailpit('/search?query=' . rawurlencode('to:"mailqa_' . $role . '_' . $token . '@vestnik.test"'))['messages'] ?? [] as $message) {
                $ids[] = $message['ID'];
            }
        }
        if ($ids) {
            $this->mailpit('/messages', 'DELETE', ['IDs' => array_values(array_unique($ids))]);
        }
        echo "Temporary email language data for {$token} removed\n";
    }
}

(new TestEmailLanguageTool($argv ?? []))->execute();
