<?php

/**
 * @file plugins/generic/vestnikRules/ReviewerApplications.php
 *
 * Рецензенты - только по заявке с одобрением редакции серии.
 *
 * @class ReviewerApplications
 */

namespace APP\plugins\generic\vestnikRules;

use APP\core\Application;
use APP\facades\Repo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use PKP\context\Context;
use PKP\core\Core;
use PKP\facades\Locale;
use PKP\form\Form;
use PKP\form\validation\FormValidatorCustom;
use PKP\observers\events\UserRegisteredContext;
use PKP\observers\events\UserRegisteredSite;
use PKP\plugins\Hook;
use PKP\security\Role;
use PKP\user\User;

class ReviewerApplications
{
    public const TABLE = 'vestnik_reviewer_applications';
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';
    /** Степени, при которых обязательно описать опыт (ТЗ: «или значительный опыт»). */
    public const DEGREES_NEED_EXPERIENCE = ['none', 'master'];
    /** Новая заявка после отказа - не раньше чем через столько дней. */
    public const RETRY_DAYS = 90;
    /** Роли, которые разбирают заявки серии: секретарь и главный редактор. */
    public const REVIEWER_ROLES = [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR];

    private static bool $tableChecked = false;

    // ------------------------------------------------------------ хранение

    public static function ensureTable(): void
    {
        if (self::$tableChecked) {
            return;
        }
        if (!Schema::hasTable(self::TABLE)) {
            Schema::create(self::TABLE, function (Blueprint $table) {
                $table->bigIncrements('application_id');
                $table->bigInteger('user_id');
                $table->bigInteger('context_id');
                $table->string('status', 16);
                $table->text('topics');
                $table->text('experience')->nullable();
                $table->text('reason')->nullable();
                $table->dateTime('created_at');
                $table->dateTime('decided_at')->nullable();
                $table->bigInteger('decided_by')->nullable();
                $table->dateTime('reminded_at')->nullable();
                $table->index(['context_id', 'status'], 'vestnik_rev_app_context_status');
                $table->index(['user_id', 'context_id'], 'vestnik_rev_app_user_context');
                $table->foreign('user_id', 'vestnik_rev_app_user')->references('user_id')->on('users')->cascadeOnDelete();
                $table->foreign('context_id', 'vestnik_rev_app_context')->references('journal_id')->on('journals')->cascadeOnDelete();
            });
        }
        self::$tableChecked = true;
    }

    public static function table()
    {
        self::ensureTable();
        return DB::table(self::TABLE);
    }

    public static function get(int $id): ?object
    {
        return self::table()->where('application_id', $id)->first();
    }

    // -------------------------------------------------------- правила подачи

    /** Группа «Рецензент» серии (по умолчанию). */
    public static function reviewerGroupId(int $contextId): ?int
    {
        $group = Repo::userGroup()->getByRoleIds([Role::ROLE_ID_REVIEWER], $contextId, true)->first();
        return $group ? (int) $group->id : null;
    }

    public static function isReviewer(int $userId, int $contextId): bool
    {
        return Repo::userGroup()->getByRoleIds([Role::ROLE_ID_REVIEWER], $contextId)
            ->contains(fn ($group) => Repo::userGroup()->userInGroup($userId, (int) $group->id));
    }

    /**
     * Почему подать заявку в эту серию сейчас нельзя: reviewer, pending,
     * retry (после отказа прошло меньше RETRY_DAYS) или null - можно.
     */
    public static function blocker(int $userId, int $contextId): ?string
    {
        if (self::isReviewer($userId, $contextId)) {
            return 'reviewer';
        }
        $last = self::table()->where('user_id', $userId)->where('context_id', $contextId)
            ->orderByDesc('application_id')->first();
        if ($last && $last->status === self::PENDING) {
            return 'pending';
        }
        if ($last && $last->status === self::REJECTED && $last->decided_at
            && strtotime($last->decided_at) > time() - self::RETRY_DAYS * 86400) {
            return 'retry';
        }
        return null;
    }

    /** Ошибка заявки (ключ перевода) или null: темы, опыт без степени. */
    public static function validationError(string $topics, string $experience, ?string $degree): ?string
    {
        if (trim($topics) === '') {
            return 'plugins.generic.vestnikRules.reviewerApply.topicsRequired';
        }
        if (in_array((string) $degree, self::DEGREES_NEED_EXPERIENCE, true) && mb_strlen(trim($experience)) < 20) {
            return 'plugins.generic.vestnikRules.reviewerApply.experienceRequired';
        }
        return null;
    }

    public static function create(User $user, Context $context, string $topics, string $experience): int
    {
        $id = (int) self::table()->insertGetId([
            'user_id' => $user->getId(),
            'context_id' => $context->getId(),
            'status' => self::PENDING,
            'topics' => trim($topics),
            'experience' => trim($experience) ?: null,
            'created_at' => Core::getCurrentDate(),
        ], 'application_id');
        SendReviewerApplicationMail::dispatch('new', $id, Locale::getLocale());
        return $id;
    }

    /** Одобрить: роль «Рецензент» серии и письмо заявителю. */
    public static function approve(object $application, User $editor): bool
    {
        $groupId = self::reviewerGroupId((int) $application->context_id);
        if (!$groupId || $application->status !== self::PENDING) {
            return false;
        }
        if (!self::isReviewer((int) $application->user_id, (int) $application->context_id)) {
            Repo::userGroup()->assignUserToGroup((int) $application->user_id, $groupId);
        }
        self::decide($application, self::APPROVED, null, $editor);
        return true;
    }

    public static function reject(object $application, string $reason, User $editor): bool
    {
        if ($application->status !== self::PENDING) {
            return false;
        }
        self::decide($application, self::REJECTED, trim($reason) ?: null, $editor);
        return true;
    }

    private static function decide(object $application, string $status, ?string $reason, User $editor): void
    {
        self::table()->where('application_id', $application->application_id)->update([
            'status' => $status,
            'reason' => $reason,
            'decided_at' => Core::getCurrentDate(),
            'decided_by' => $editor->getId(),
        ]);
        $applicant = Repo::user()->get((int) $application->user_id, true);
        $locale = $applicant && $applicant->getData('locales') ? (string) $applicant->getData('locales')[0] : Locale::getLocale();
        SendReviewerApplicationMail::dispatch($status, (int) $application->application_id, $locale);
    }

    /** Может ли пользователь разбирать заявки серии. */
    public static function canReview(?User $user, int $contextId): bool
    {
        if (!$user) {
            return false;
        }
        if ($user->hasRole([Role::ROLE_ID_SITE_ADMIN], Application::SITE_CONTEXT_ID)) {
            return true;
        }
        return $user->hasRole(self::REVIEWER_ROLES, $contextId);
    }

    /** Кто получает письма о заявках серии: секретари и главные редакторы. */
    public static function editors(int $contextId): array
    {
        $users = Repo::user()->getCollector()
            ->filterByContextIds([$contextId])
            ->filterByRoleIds(self::REVIEWER_ROLES)
            ->getMany();
        return array_values(array_filter($users->all(), fn (User $user) => !$user->getDisabled()));
    }

    // ------------------------------------------------- заявка при регистрации

    /** Поле формы регистрации на портале: серия, в которую подаётся заявка. */
    public const PORTAL_CONTEXT_FIELD = 'vestnikReviewerContext';

    public function register(): void
    {
        Hook::add('registrationform::Constructor', $this->addRegistrationCheck(...));
        Hook::add('registrationform::readuservars', $this->readRegistrationFields(...));
        Hook::add('registrationform::display', $this->displayRegistrationFields(...));
        // Регистрация в серии: заявка в эту серию.
        Event::listen(UserRegisteredContext::class, function (UserRegisteredContext $event): void {
            self::createFromRequest($event->recipient, $event->context);
        });
        // Регистрация на портале: заявка в серию, выбранную в форме.
        Event::listen(UserRegisteredSite::class, function (UserRegisteredSite $event): void {
            $contextId = (int) Application::get()->getRequest()->getUserVar(self::PORTAL_CONTEXT_FIELD);
            $context = isset(self::portalContexts()[$contextId])
                ? Application::getContextDAO()->getById($contextId)
                : null;
            if ($context) {
                self::createFromRequest($event->recipient, $context);
            }
        });
    }

    /** Заявка из полей формы регистрации, если отмечена галочка. */
    private static function createFromRequest(User $user, Context $context): void
    {
        $request = Application::get()->getRequest();
        if (!$request->getUserVar('vestnikReviewerApply')) {
            return;
        }
        self::create(
            $user,
            $context,
            self::topicsFromRequest($request->getUserVar('interests')),
            (string) $request->getUserVar('vestnikReviewerExperience')
        );
    }

    /**
     * Серии, в которые можно подать заявку с портала: включённые и с группой
     * «Рецензент».
     *
     * @return array<int, string>
     */
    public static function portalContexts(): array
    {
        $result = [];
        foreach (Application::getContextDAO()->getAll(true)->toIterator() as $context) {
            if (self::reviewerGroupId((int) $context->getId()) !== null) {
                $name = (string) $context->getLocalizedName();
                $result[(int) $context->getId()] = preg_replace('/^.*\.\s+/u', '', $name) ?: $name;
            }
        }
        return $result;
    }

    public function addRegistrationCheck(string $hookName, array $args): bool
    {
        /** @var Form $form */
        $form = $args[0];
        // На портале серии нет - её выбирают в форме.
        if (!Application::get()->getRequest()->getContext()) {
            $form->addCheck(new FormValidatorCustom(
                $form,
                self::PORTAL_CONTEXT_FIELD,
                'required',
                'plugins.generic.vestnikRules.reviewerApply.seriesRequired',
                fn ($contextId) => !$form->getData('vestnikReviewerApply')
                    || isset(self::portalContexts()[(int) $contextId])
            ));
        }
        $form->addCheck(new FormValidatorCustom(
            $form,
            'interests',
            'required',
            'plugins.generic.vestnikRules.reviewerApply.topicsRequired',
            fn () => !$form->getData('vestnikReviewerApply')
                || self::topicsFromRequest($form->getData('interests')) !== ''
        ));
        $form->addCheck(new FormValidatorCustom(
            $form,
            'vestnikReviewerExperience',
            'required',
            'plugins.generic.vestnikRules.reviewerApply.experienceRequired',
            fn () => !$form->getData('vestnikReviewerApply')
                || self::validationError('-', (string) $form->getData('vestnikReviewerExperience'), $form->getData(ProfileFields::DEGREE)) === null
        ));
        return Hook::CONTINUE;
    }

    public function readRegistrationFields(string $hookName, array $args): bool
    {
        $vars = &$args[1];
        $vars[] = 'vestnikReviewerApply';
        $vars[] = 'vestnikReviewerExperience';
        $vars[] = self::PORTAL_CONTEXT_FIELD;
        return Hook::CONTINUE;
    }

    public function displayRegistrationFields(string $hookName, array $args): bool
    {
        /** @var Form $form */
        $form = $args[0];
        $context = Application::get()->getRequest()->getContext();
        $portalContexts = $context ? [] : self::portalContexts();
        \APP\template\TemplateManager::getManager(Application::get()->getRequest())->assign([
            'vestnikReviewerApplyEnabled' => $context
                ? self::reviewerGroupId((int) $context->getId()) !== null
                : $portalContexts !== [],
            'vestnikReviewerContexts' => $portalContexts,
            'vestnikReviewerContext' => (int) $form->getData(self::PORTAL_CONTEXT_FIELD),
            'vestnikReviewerApply' => (bool) $form->getData('vestnikReviewerApply'),
            'vestnikReviewerExperience' => (string) $form->getData('vestnikReviewerExperience'),
            'vestnikDegreesNeedExperience' => json_encode(self::DEGREES_NEED_EXPERIENCE),
        ]);
        return Hook::CONTINUE;
    }

    /** Темы из поля интересов OJS: список тегов или строка через запятую. */
    public static function topicsFromRequest($interests): string
    {
        $items = is_array($interests) ? $interests : explode(',', (string) $interests);
        $items = array_filter(array_map(fn ($item) => trim((string) $item), $items), fn ($item) => $item !== '');
        return implode(', ', array_unique($items));
    }
}
