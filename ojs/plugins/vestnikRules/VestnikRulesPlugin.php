<?php

/**
 * @file plugins/generic/vestnikRules/VestnikRulesPlugin.php
 *
 * Правила журнала из ТЗ и «Правил для авторов», которых нет в OJS.
 *
 * @class VestnikRulesPlugin
 */

namespace APP\plugins\generic\vestnikRules;

use APP\core\Application;
use APP\facades\Repo;
use APP\publication\Publication;
use APP\submission\Submission;
use APP\template\TemplateManager;
use Illuminate\Support\Facades\DB;
use PKP\core\Core;
use PKP\decision\Decision;
use PKP\facades\Locale;
use PKP\plugins\GenericPlugin;
use PKP\plugins\Hook;
use PKP\plugins\interfaces\HasTaskScheduler;
use PKP\scheduledTask\PKPScheduler;
use PKP\security\Role;
use PKP\stageAssignment\StageAssignment;
use PKP\user\User;

class VestnikRulesPlugin extends GenericPlugin implements HasTaskScheduler
{
    /** Не больше стольких авторов в одной статье. */
    public const MAX_AUTHORS = 5;

    /** Не меньше стольких завершённых рецензий для решения по рецензиям. */
    public const MIN_REVIEWS = 2;

    /** Оригинальность текста не ниже, %. */
    public const ORIGINALITY_THRESHOLD = 70;

    /** Свойства материала, которые добавляет плагин. */
    public const ORIGINALITY_STATUS = 'vestnikOriginalityStatus';
    public const ORIGINALITY_PERCENT = 'vestnikOriginality';
    public const ORIGINALITY_DATE = 'vestnikOriginalityDate';

    /** Автопроверка статьи (контейнер checker): отчёт JSON, состояние, служебные поля. */
    public const PRECHECK_REPORT = 'vestnikPrecheck';
    public const PRECHECK_STATE = 'vestnikPrecheckState';
    public const PRECHECK_DATE = 'vestnikPrecheckDate';
    public const PRECHECK_CHECK_ID = 'vestnikPrecheckCheckId';
    public const PRECHECK_STARTED = 'vestnikPrecheckStarted';
    /** Замечания, которые секретарь отклонил: JSON {ключ замечания: причина}. */
    public const PRECHECK_DISMISSED = 'vestnikPrecheckDismissed';

    /** Напоминание о сроке исправлений уже отправлено (вид и начало срока). */
    public const DEADLINE_REMINDED = 'vestnikDeadlineReminded';

    public const STATUS_CHECKING = 'checking';
    public const STATUS_PASSED = 'passed';
    public const STATUS_FAILED = 'failed';

    /** Решения, которые отдают материал в производство: нужен выпуск. */
    private const ISSUE_DECISIONS = [Decision::SEND_TO_PRODUCTION];

    /** Решения, которые отправляют материал дальше этапа подачи: нужен антиплагиат. */
    private const PAST_SUBMISSION_DECISIONS = [Decision::EXTERNAL_REVIEW, Decision::SKIP_EXTERNAL_REVIEW];

    /** Решения по итогам рецензирования: нужны две рецензии. */
    private const REVIEW_RESULT_DECISIONS = [
        Decision::ACCEPT,
        Decision::SKIP_EXTERNAL_REVIEW,
        Decision::PENDING_REVISIONS,
        Decision::RESUBMIT,
    ];

    /** Хуки вешаются один раз, даже если категорию модулей загрузили повторно. */
    private static bool $hooked = false;

    private ?ProfileFields $profileFields = null;

    /**
     * Хуки вешаются всегда, а включён ли модуль, проверяется в каждом хуке по
     * журналу материала: модули могут загрузиться раньше, чем известен журнал
     * (так бывает в CLI), и тогда проверка при регистрации ошиблась бы.
     */
    public function register($category, $path, $mainContextId = null)
    {
        $success = parent::register($category, $path, $mainContextId);
        if ($success && !self::$hooked) {
            self::$hooked = true;
            // Исправления переводов ядра OJS (ru «Фамилия» вместо «ФИО», kk «Қосылу»
            // вместо «Ұйым»): папка с приоритетом выше ядра переопределяет ключи.
            Locale::registerPath($this->getPluginPath() . '/locale-overrides', 1);
            $this->profileFields = new ProfileFields($this);
            Hook::add('Schema::get::user', $this->profileFields->addUserProperties(...));
            // User schema can be cached before plugins register.
            app()->get('schema')->get(\PKP\services\PKPSchemaService::SCHEMA_USER, true);
            foreach (['registrationform', 'identityform', 'contactform'] as $form) {
                Hook::add($form . '::Constructor', $this->profileFields->prepareForm(...));
                Hook::add($form . '::readuservars', $this->profileFields->readFields(...));
                Hook::add($form . '::display', $this->profileFields->displayFields(...));
                Hook::add($form . '::execute', $this->profileFields->saveFields(...));
            }
            // Язык писем: выбор при регистрации и в профиле, письма - на языке
            // получателя (EmailLanguage). Схема пользователя - до её сброса ниже.
            (new EmailLanguage($this))->register();
            app()->get('schema')->get(\PKP\services\PKPSchemaService::SCHEMA_USER, true);
            Hook::add('Schema::get::submission', $this->addSubmissionProperties(...));
            Hook::add('Submission::validateSubmit', $this->validateSubmit(...));
            Hook::add('Publication::validatePublishWarnings', $this->validatePublishWarnings(...));
            Hook::add('Decision::validate', $this->validateDecision(...));
            Hook::add('TemplateManager::display', $this->showDecisionBlocks(...));
            Hook::add('TemplateManager::setupBackendPage', $this->addMenuItem(...));
            Hook::add('LoadHandler', $this->loadHandler(...));
            // Регистрация: письмо подтверждения почты - через очередь (с
            // повторной отправкой на странице validation), слабые пароли -
            // отказ при регистрации, смене и сбросе пароля.
            RegistrationEmails::register();
            // Автопроверка статей: запуск после подачи (отчёт видит только редакция).
            (new Precheck($this))->register();
            $passwordRules = new PasswordRules();
            foreach (PasswordRules::FORMS as $form) {
                Hook::add($form . '::Constructor', $passwordRules->addCheck(...));
            }
            Hook::add('registrationform::display', $passwordRules->display(...));
            // Те же правила - для пароля при принятии приглашения на роль.
            Hook::add('APIHandler::endpoints::invitations', $passwordRules->checkInvitation(...));
            // ORCID: вход и привязка при регистрации через orcid.org.
            (new OrcidRegistration())->register();
            // Рецензенты - по заявке с одобрением редакции серии. После
            // RegistrationEmails: тот снимает прежних слушателей регистрации.
            (new ReviewerApplications())->register();
        }
        return $success;
    }

    private function enabledFor(Submission $submission): bool
    {
        return (bool) $this->getEnabled((int) $submission->getData('contextId'));
    }

    public function getDisplayName()
    {
        return __('plugins.generic.vestnikRules.name');
    }

    public function getDescription()
    {
        return __('plugins.generic.vestnikRules.description');
    }

    /**
     * Статус проверки на антиплагиат хранится в настройках материала.
     */
    public function addSubmissionProperties(string $hookName, array $args): bool
    {
        $schema = &$args[0];
        $schema->properties->{self::ORIGINALITY_STATUS} = (object) [
            'type' => 'string',
            'description' => 'Originality check status: checking, passed or failed.',
            'validation' => ['nullable', 'in:' . implode(',', [self::STATUS_CHECKING, self::STATUS_PASSED, self::STATUS_FAILED])],
        ];
        $schema->properties->{self::ORIGINALITY_PERCENT} = (object) [
            'type' => 'integer',
            'description' => 'Originality of the text, percent.',
            'validation' => ['nullable', 'min:0', 'max:100'],
        ];
        $schema->properties->{self::ORIGINALITY_DATE} = (object) [
            'type' => 'string',
            'description' => 'When the originality status was last changed.',
            'validation' => ['nullable', 'date_format:Y-m-d H:i:s'],
        ];
        foreach ([
            self::PRECHECK_REPORT => 'Precheck report (JSON).',
            self::PRECHECK_STATE => 'Precheck state: queued, running, done, failed or unavailable.',
            self::PRECHECK_DATE => 'When the precheck state last changed.',
            self::PRECHECK_CHECK_ID => 'Checker job id of the running precheck.',
            self::PRECHECK_STARTED => 'Unix time the running precheck was submitted.',
            self::PRECHECK_DISMISSED => 'Precheck findings dismissed by the editor (JSON).',
        ] as $name => $description) {
            $schema->properties->{$name} = (object) ['type' => 'string', 'description' => $description, 'validation' => ['nullable']];
        }
        $schema->properties->{self::DEADLINE_REMINDED} = (object) [
            'type' => 'string',
            'description' => 'Revision deadline reminder already sent for this period.',
            'validation' => ['nullable'],
        ];
        return Hook::CONTINUE;
    }

    /**
     * Запрет автору: больше пяти авторов. Ошибка встаёт в блок «Авторы»
     * мастера подачи; та же проверка срабатывает и при отправке через API.
     */
    public function validateSubmit(string $hookName, array $args): bool
    {
        $errors = &$args[0];
        /** @var Submission $submission */
        $submission = $args[1];
        if (!$this->enabledFor($submission)) {
            return Hook::CONTINUE;
        }
        $authors = $submission->getCurrentPublication()?->getData('authors');
        $count = $authors ? count($authors) : 0;
        if ($count > self::MAX_AUTHORS) {
            $errors['contributors'] ??= [];
            $errors['contributors'][] = __('plugins.generic.vestnikRules.tooManyAuthors', [
                'max' => self::MAX_AUTHORS,
                'count' => $count,
            ]);
        }
        return Hook::CONTINUE;
    }

    /**
     * Подсказки редакции в окне «Запланировать для публикации».
     */
    public function validatePublishWarnings(string $hookName, array $args): bool
    {
        $warnings = &$args[0];
        /** @var Publication $publication */
        $publication = $args[1];
        /** @var Submission $submission */
        $submission = $args[2];
        if (!$this->enabledFor($submission)) {
            return Hook::CONTINUE;
        }

        $issueId = (int) $publication->getData('issueId');
        $people = $this->identities($publication);
        if (!$issueId || !$people) {
            return Hook::CONTINUE;
        }

        $sameIssue = $this->sharedAuthors($people, [$issueId], (int) $submission->getId());
        if ($sameIssue) {
            $warnings['vestnikSameIssue'] = __('plugins.generic.vestnikRules.sameIssue', [
                'authors' => implode(', ', $sameIssue),
            ]);
        }

        $neighbours = $this->neighbourIssueIds((int) $submission->getData('contextId'), $issueId);
        $adjacent = $neighbours ? $this->sharedAuthors($people, $neighbours, (int) $submission->getId()) : [];
        if ($adjacent) {
            $warnings['vestnikAdjacentIssue'] = __('plugins.generic.vestnikRules.adjacentIssue', [
                'authors' => implode(', ', $adjacent),
            ]);
        }
        return Hook::CONTINUE;
    }

    /**
     * Запреты редакции. Хук срабатывает и в форме решения, и в API, поэтому
     * обойти их, отправив запрос напрямую, нельзя.
     */
    public function validateDecision(string $hookName, array $args): bool
    {
        $errors = &$args[0];
        $props = $args[1];
        $submission = Repo::submission()->get((int) ($props['submissionId'] ?? 0));
        if (!$submission || !$this->enabledFor($submission)) {
            return Hook::CONTINUE;
        }
        foreach ($this->decisionBlocks((int) ($props['decision'] ?? 0), $submission) as $message) {
            $errors['decision'] ??= [];
            $errors['decision'][] = $message;
        }
        return Hook::CONTINUE;
    }

    /**
     * Почему это решение сейчас принять нельзя.
     *
     * @return array<string, string> правило => текст
     */
    public function decisionBlocks(int $decision, Submission $submission): array
    {
        $blocks = [];

        if (in_array($decision, self::PAST_SUBMISSION_DECISIONS, true)
                && $submission->getData(self::ORIGINALITY_STATUS) !== self::STATUS_PASSED) {
            $blocks['originality'] = __('plugins.generic.vestnikRules.block.originality', [
                'threshold' => self::ORIGINALITY_THRESHOLD,
                'status' => $this->statusLabel($submission),
            ]);
        }

        if (in_array($decision, self::ISSUE_DECISIONS, true)
                && !$submission->getCurrentPublication()?->getData('issueId')) {
            $blocks['issue'] = __('plugins.generic.vestnikRules.block.issue');
        }

        if (in_array($decision, self::REVIEW_RESULT_DECISIONS, true)) {
            $done = $this->completedReviewers((int) $submission->getId());
            if ($done < self::MIN_REVIEWS) {
                $blocks['reviews'] = __('plugins.generic.vestnikRules.block.reviews', [
                    'min' => self::MIN_REVIEWS,
                    'count' => $done,
                ]);
            }
        }

        return $blocks;
    }

    /**
     * Сколько разных рецензентов завершили рецензию по материалу во всех
     * раундах.
     */
    private function completedReviewers(int $submissionId): int
    {
        return (int) DB::table('review_assignments')
            ->where('submission_id', $submissionId)
            ->whereNotNull('date_completed')
            ->where('declined', 0)
            ->where('cancelled', 0)
            ->distinct()
            ->count('reviewer_id');
    }

    /**
     * Те же запреты заранее, на странице решения: чтобы секретарь не заполнял
     * форму и письма впустую.
     */
    public function showDecisionBlocks(string $hookName, array $args): bool
    {
        [$templateMgr, $template] = [$args[0], $args[1]];
        if ($template !== 'decision/record.tpl') {
            return Hook::CONTINUE;
        }
        $request = Application::get()->getRequest();
        $submissionId = (int) ($request->getRequestedArgs()[0] ?? 0);
        $submission = $submissionId ? Repo::submission()->get($submissionId) : null;
        if (!$submission || !$this->enabledFor($submission)) {
            return Hook::CONTINUE;
        }
        $blocks = $this->decisionBlocks((int) $templateMgr->getState('decision'), $submission);
        if (!$blocks) {
            return Hook::CONTINUE;
        }

        $notice = '';
        foreach ($blocks as $rule => $message) {
            $html = htmlspecialchars($message, ENT_QUOTES);
            if ($rule === 'originality') {
                $url = $request->getDispatcher()->url($request, Application::ROUTE_PAGE, null, 'originality');
                $html .= ' <a href="' . htmlspecialchars($url, ENT_QUOTES) . '">'
                    . htmlspecialchars(__('plugins.generic.vestnikRules.originality.open'), ENT_QUOTES) . '</a>';
            }
            $notice .= '<notification type="warning" class="decision__error vestnik_rules_block" role="alert">' . $html . '</notification>';
        }
        $templateMgr->registerFilter('output', function (string $html) use ($notice): string {
            // Вставляем один раз: сразу после описания решения.
            return preg_replace('~(<p class="app__pageDescription">.*?</p>)~s', '$1' . str_replace(['\\', '$'], ['\\\\', '\\$'], $notice), $html, 1) ?? $html;
        });
        return Hook::CONTINUE;
    }

    /**
     * Пункты «Антиплагиат» и «Специалист» (только уровень главного редактора)
     * в левом меню кабинета редакции, сразу после «Материалов».
     */
    public function addMenuItem(string $hookName, array $args): bool
    {
        $request = Application::get()->getRequest();
        $context = $request->getContext();
        if (!$context || !$this->getEnabled((int) $context->getId()) || !$request->getUser()) {
            return Hook::CONTINUE;
        }
        $handler = $request->getRouter()->getHandler();
        $roles = $handler ? (array) $handler->getAuthorizedContextObject(Application::ASSOC_TYPE_USER_ROLES) : [];
        if (!array_intersect([Role::ROLE_ID_SITE_ADMIN, Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR], $roles)) {
            return Hook::CONTINUE;
        }

        $templateMgr = TemplateManager::getManager($request);
        $menu = $templateMgr->getState('menu');
        if (!is_array($menu)) {
            return Hook::CONTINUE;
        }
        $item = [
            'name' => __('plugins.generic.vestnikRules.originality.title'),
            'url' => $request->getDispatcher()->url($request, Application::ROUTE_PAGE, null, 'originality'),
            'isCurrent' => $request->getRequestedPage() === 'originality',
            'icon' => 'Search',
        ];

        $items = ['vestnikOriginality' => $item];
        // Заявки рецензентов: секретари и главные редакторы; число ожидающих.
        $pending = ReviewerApplications::table()->where('context_id', $context->getId())
            ->where('status', ReviewerApplications::PENDING)->count();
        $items['vestnikReviewerApplications'] = [
            'name' => __('plugins.generic.vestnikRules.reviewerApplications.title') . ($pending ? " ({$pending})" : ''),
            'url' => $request->getDispatcher()->url($request, Application::ROUTE_PAGE, null, 'reviewerapplications'),
            'isCurrent' => $request->getRequestedPage() === 'reviewerapplications',
            'icon' => 'ReviewAssignments',
        ];
        if (array_intersect([Role::ROLE_ID_SITE_ADMIN, Role::ROLE_ID_MANAGER], $roles)) {
            $items['vestnikSpecialist'] = [
                'name' => __('plugins.generic.vestnikRules.specialist.title'),
                'url' => $request->getDispatcher()->url($request, Application::ROUTE_PAGE, null, 'specialist'),
                'isCurrent' => $request->getRequestedPage() === 'specialist',
                'icon' => 'Issues',
            ];
        }
        $result = [];
        foreach ($menu as $key => $value) {
            $result[$key] = $value;
            if ($key === 'dashboards') {
                $result += $items;
            }
        }
        $result += $items;
        $templateMgr->setState(['menu' => $result]);
        return Hook::CONTINUE;
    }

    /**
     * Страницы /originality и /specialist в кабинете журнала.
     */
    public function loadHandler(string $hookName, array $args): bool
    {
        $page = $args[0];
        // Вход по паролю: ограничение неудачных попыток (LoginThrottle), в
        // сериях и на портале. Остальные действия страницы login - ядра.
        if ($page === 'login' && ($args[1] ?? '') === 'signIn') {
            $context = Application::get()->getRequest()->getContext();
            if (!$this->getEnabled($context ? (int) $context->getId() : 0)) {
                return Hook::CONTINUE;
            }
            $args[3] = new SignInHandler();
            return Hook::ABORT;
        }
        if ($page === 'validation' || $page === 'orcidlogin') {
            // Повторное письмо подтверждения почты и вход через ORCID: в
            // сериях и на портале.
            $context = Application::get()->getRequest()->getContext();
            if (!$this->getEnabled($context ? (int) $context->getId() : 0)) {
                return Hook::CONTINUE;
            }
            $args[3] = $page === 'validation' ? new ValidationHandler($this) : new OrcidLoginHandler($this);
            return Hook::ABORT;
        }
        $handlers = [
            'originality' => OriginalityHandler::class,
            'precheck' => PrecheckHandler::class,
            'specialist' => SpecialistHandler::class,
            // Заявка в рецензенты (сайт) и заявки рецензентов (кабинет редакции).
            'reviewerapply' => ReviewerApplyHandler::class,
            'reviewerapplications' => ReviewerApplicationsHandler::class,
        ];
        if (!isset($handlers[$page])) {
            return Hook::CONTINUE;
        }
        $context = Application::get()->getRequest()->getContext();
        if (!$context || !$this->getEnabled((int) $context->getId())) {
            return Hook::CONTINUE;
        }
        $args[3] = new $handlers[$page]($this);
        return Hook::ABORT;
    }

    /**
     * Записывает статус проверки и сообщает автору: обсуждение на этапе
     * подачи видно в кабинете автора, OJS отправляет его письмом.
     */
    public function recordOriginality(Submission $submission, string $status, ?int $percent, string $comment, User $editor): void
    {
        Repo::submission()->edit($submission, [
            self::ORIGINALITY_STATUS => $status,
            self::ORIGINALITY_PERCENT => $percent,
            self::ORIGINALITY_DATE => Core::getCurrentDate(),
        ]);
        $submission = Repo::submission()->get((int) $submission->getId());
        $params = ['percent' => (string) $percent, 'threshold' => self::ORIGINALITY_THRESHOLD];
        if ($status === self::STATUS_FAILED) {
            $start = new \DateTimeImmutable((string) $submission->getData(self::ORIGINALITY_DATE));
            $params += ['deadline' => RevisionDeadlines::deadline($start)->format('d.m.Y'), 'days' => RevisionDeadlines::WORKING_DAYS];
        }
        $this->notifyAuthors($submission, 'originality.' . $status, $params, $comment, $editor);
    }

    /**
     * Отправить автору замечания автопроверки (текст правил секретарь): материал
     * переходит «на доработку», срок исправлений тот же, что у антиплагиата
     * (RevisionDeadlines). Сообщение - своё, без слов о проценте оригинальности.
     */
    public function recordPrecheckFeedback(Submission $submission, string $comment, User $editor): void
    {
        Repo::submission()->edit($submission, [
            self::ORIGINALITY_STATUS => self::STATUS_FAILED,
            self::ORIGINALITY_PERCENT => null,
            self::ORIGINALITY_DATE => Core::getCurrentDate(),
        ]);
        $submission = Repo::submission()->get((int) $submission->getId());
        $start = new \DateTimeImmutable((string) $submission->getData(self::ORIGINALITY_DATE));
        $params = ['deadline' => RevisionDeadlines::deadline($start)->format('d.m.Y'), 'days' => RevisionDeadlines::WORKING_DAYS];
        $this->notifyAuthors($submission, 'precheck.feedback', $params, $comment, $editor);
    }

    /**
     * Сообщение авторам материала: обсуждение на текущем этапе (видно в
     * кабинете автора) и письмо, которое OJS отправляет сам.
     */
    public function notifyAuthors(Submission $submission, string $key, array $params, string $comment, User $editor): void
    {
        $authorIds = StageAssignment::withSubmissionIds([$submission->getId()])
            ->withRoleIds([Role::ROLE_ID_AUTHOR])
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $locale = (string) $submission->getData('locale');
        $context = Application::getContextDAO()->getById((int) $submission->getData('contextId'));
        $params += [
            'title' => (string) $submission->getCurrentPublication()?->getLocalizedFullTitle($locale),
            'journal' => (string) $context?->getLocalizedData('name', $locale),
        ];
        $subject = __("plugins.generic.vestnikRules.{$key}.subject", $params, $locale);
        $body = '<p>' . htmlspecialchars(__("plugins.generic.vestnikRules.{$key}.body", $params, $locale), ENT_QUOTES) . '</p>';
        if ($comment !== '') {
            $body .= '<p>' . nl2br(htmlspecialchars($comment, ENT_QUOTES)) . '</p>';
        }
        if ($context) {
            $request = Application::get()->getRequest();
            $url = $request->getDispatcher()->url($request, Application::ROUTE_PAGE, $context->getPath(), 'dashboard', 'mySubmissions',
                null, ['workflowSubmissionId' => $submission->getId()]);
            $body .= '<p>' . htmlspecialchars(__('plugins.generic.vestnikRules.originality.link', [], $locale), ENT_QUOTES)
                . ' <a href="' . htmlspecialchars($url, ENT_QUOTES) . '">' . htmlspecialchars($url, ENT_QUOTES) . '</a></p>';
        }

        Repo::query()->addQuery(
            (int) $submission->getId(),
            (int) $submission->getData('stageId'),
            $subject,
            $body,
            $editor,
            array_merge($authorIds, [(int) $editor->getId()]),
            (int) $submission->getData('contextId'),
            true
        );
    }

    /**
     * Задачи модуля: сроки исправлений каждый час (RevisionDeadlines) и
     * PDF всего выпуска раз в минуту (IssuePdf).
     */
    public function registerSchedules(PKPScheduler $scheduler): void
    {
        $scheduler->addSchedule(new RevisionDeadlineTask())
            ->hourly()
            ->name(RevisionDeadlineTask::class)
            ->withoutOverlapping();

        // Напоминание редакции о заявках в рецензенты, ждущих дольше 7 дней.
        $scheduler->addSchedule(new ReviewerApplicationReminderTask())
            ->daily()
            ->name(ReviewerApplicationReminderTask::class)
            ->withoutOverlapping();

        // PDF всего выпуска: сверка раз в минуту, сборка - только при изменениях.
        $scheduler->addSchedule(new IssuePdfTask())
            ->everyMinute()
            ->name(IssuePdfTask::class)
            ->withoutOverlapping();
    }

    /** Статус проверки словами, для сообщений. */
    public function statusLabel(Submission $submission): string
    {
        $status = $submission->getData(self::ORIGINALITY_STATUS) ?: 'none';
        return __('plugins.generic.vestnikRules.originality.status.' . $status);
    }

    /**
     * Адреса почты и ORCID авторов публикации.
     *
     * @return array<string, string> признак человека => имя для сообщения
     */
    private function identities(Publication $publication): array
    {
        $people = [];
        foreach ($publication->getData('authors') ?? [] as $author) {
            $name = $author->getFullName();
            if ($email = mb_strtolower(trim((string) $author->getEmail()))) {
                $people['email:' . $email] = $name;
            }
            if ($orcid = $this->orcidKey((string) $author->getData('orcid'))) {
                $people['orcid:' . $orcid] = $name;
            }
        }
        return $people;
    }

    private function orcidKey(string $orcid): string
    {
        return preg_match('/(\d{4}-\d{4}-\d{4}-\d{3}[\dX])/i', $orcid, $match) ? strtoupper($match[1]) : '';
    }

    /**
     * Кто из авторов публикации уже есть в действующих версиях других статей
     * этих выпусков.
     *
     * @param array<string, string> $people
     * @param int[] $issueIds
     * @return string[] имена авторов
     */
    private function sharedAuthors(array $people, array $issueIds, int $exceptSubmissionId): array
    {
        $rows = DB::table('authors as a')
            ->join('publications as p', 'p.publication_id', '=', 'a.publication_id')
            ->join('submissions as s', 's.current_publication_id', '=', 'p.publication_id')
            ->leftJoin('author_settings as o', function ($join) {
                $join->on('o.author_id', '=', 'a.author_id')->where('o.setting_name', '=', 'orcid');
            })
            ->whereIn('p.issue_id', $issueIds)
            ->where('s.submission_id', '!=', $exceptSubmissionId)
            ->get(['a.email', 'o.setting_value as orcid']);

        $found = [];
        foreach ($rows as $row) {
            foreach (['email:' . mb_strtolower(trim((string) $row->email)), 'orcid:' . $this->orcidKey((string) $row->orcid)] as $key) {
                if (isset($people[$key])) {
                    $found[$people[$key]] = true;
                }
            }
        }
        return array_keys($found);
    }

    /**
     * Предыдущий и следующий выпуски журнала по году, тому и номеру.
     *
     * @return int[]
     */
    private function neighbourIssueIds(int $contextId, int $issueId): array
    {
        $issues = DB::table('issues')
            ->where('journal_id', $contextId)
            ->get(['issue_id', 'year', 'volume', 'number'])
            ->sortBy(fn ($issue) => sprintf('%06d-%06d-%06d', (int) $issue->year, (int) $issue->volume, (int) $issue->number))
            ->pluck('issue_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
        $position = array_search($issueId, $issues, true);
        if ($position === false) {
            return [];
        }
        return array_values(array_filter([$issues[$position - 1] ?? null, $issues[$position + 1] ?? null]));
    }
}
