<?php

/**
 * @file plugins/generic/vestnikRules/EmailLanguage.php
 *
 * Письма - на языке получателя, а не на языке интерфейса отправителя.
 *
 * @class EmailLanguage
 */

namespace APP\plugins\generic\vestnikRules;

use APP\core\Application;
use APP\facades\Repo;
use APP\template\TemplateManager;
use Illuminate\Support\Facades\DB;
use PKP\context\Context;
use PKP\facades\Locale;
use PKP\form\Form;
use PKP\form\validation\FormValidatorCustom;
use PKP\mail\Mailable;
use PKP\mail\variables\ContextEmailVariable;
use PKP\mail\variables\SubmissionEmailVariable;
use PKP\plugins\Hook;
use PKP\security\Role;
use PKP\user\User;

class EmailLanguage
{
    public const FIELD = 'vestnikEmailLocale';

    /** Шаблоны приглашения рецензента (окно «Добавить рецензента»). */
    private const REVIEW_REQUEST_KEYS = ['REVIEW_REQUEST', 'REVIEW_REQUEST_SUBSEQUENT'];

    public function __construct(private ?VestnikRulesPlugin $plugin = null)
    {
    }

    public function register(): void
    {
        Hook::add('LoadComponentHandler', $this->reviewerInviteHandler(...));
        Hook::add('TemplateManager::setupBackendPage', $this->addBackendScript(...));
        Hook::add('Schema::get::user', $this->addUserProperty(...));
        foreach (['registrationform', 'contactform'] as $form) {
            Hook::add($form . '::Constructor', $this->addCheck(...));
            Hook::add($form . '::readuservars', $this->readField(...));
            Hook::add($form . '::display', $this->displayField(...));
            Hook::add($form . '::execute', $this->saveField(...));
        }
        Hook::add('Mailable::build', $this->switchTemplate(...));
        Hook::add('TemplateManager::display', $this->composerLocale(...));
    }

    // ------------------------------------------------------------ какой язык

    /** Названия языков - каждое на своём языке, как в переключателе сайта. */
    private const NAMES = ['kk' => 'Қазақша', 'ru' => 'Русский', 'en' => 'English'];

    /** Языки сайта, на которых можно получать письма: код => название. */
    public static function options(): array
    {
        $site = Application::get()->getRequest()->getSite();
        $options = [];
        foreach ($site ? (array) $site->getSupportedLocales() : ['ru'] as $locale) {
            $options[$locale] = self::NAMES[$locale] ?? $locale;
        }
        return $options;
    }

    /** Основной язык серии, без серии - основной язык сайта. */
    public static function fallback(?Context $context): string
    {
        if ($context) {
            return (string) $context->getPrimaryLocale();
        }
        $site = Application::get()->getRequest()->getSite();
        return $site ? (string) $site->getPrimaryLocale() : 'ru';
    }

    /** Язык писем пользователя: выбранный им или основной язык серии. */
    public static function forUser(?User $user, ?Context $context): string
    {
        $locale = $user ? (string) $user->getData(self::FIELD) : '';
        return isset(self::options()[$locale]) ? $locale : self::fallback($context);
    }

    /**
     * Язык писем для адреса: пользователь с этой почтой; иначе (соавтор без
     * учётной записи) - автор, подавший статью; иначе основной язык серии.
     */
    public static function forAddress(string $email, ?Context $context, ?int $submissionId): string
    {
        $user = Repo::user()->getByEmail($email, true);
        if ($user) {
            return self::forUser($user, $context);
        }
        if ($submissionId) {
            $authorIds = DB::table('stage_assignments as sa')
                ->join('user_groups as ug', 'ug.user_group_id', '=', 'sa.user_group_id')
                ->where('sa.submission_id', $submissionId)
                ->where('ug.role_id', Role::ROLE_ID_AUTHOR)
                ->orderBy('sa.stage_assignment_id')
                ->pluck('sa.user_id');
            foreach ($authorIds as $authorId) {
                $author = Repo::user()->get((int) $authorId, true);
                if ($author && $author->getData(self::FIELD)) {
                    return self::forUser($author, $context);
                }
            }
        }
        return self::fallback($context);
    }

    // ----------------------------------------------- регистрация и профиль

    public function addUserProperty(string $hookName, array $args): bool
    {
        $schema = &$args[0];
        $schema->properties->{self::FIELD} = (object) ['type' => 'string', 'validation' => ['nullable', 'max:16']];
        return Hook::CONTINUE;
    }

    public function addCheck(string $hookName, array $args): bool
    {
        /** @var Form $form */
        $form = $args[0];
        $form->addCheck(new FormValidatorCustom(
            $form,
            self::FIELD,
            'required',
            'plugins.generic.vestnikRules.emailLocale.invalid',
            // Пусто - возьмём язык страницы (формы, отправленные без поля).
            fn ($value) => (string) $value === '' || isset(self::options()[(string) $value])
        ));
        return Hook::CONTINUE;
    }

    public function readField(string $hookName, array $args): bool
    {
        $args[1][] = self::FIELD;
        return Hook::CONTINUE;
    }

    public function displayField(string $hookName, array $args): bool
    {
        /** @var Form $form */
        $form = $args[0];
        $request = Application::get()->getRequest();
        if ($form->getData(self::FIELD) === null) {
            $user = $hookName === 'contactform::display' && $request->getUser()
                ? Repo::user()->get($request->getUser()->getId(), true)
                : null;
            // Регистрация - язык страницы; профиль - выбранный или основной
            // язык серии (так письма и уходили).
            $form->setData(self::FIELD, $user ? self::forUser($user, $request->getContext()) : Locale::getLocale());
        }
        TemplateManager::getManager($request)->assign([
            'vestnikEmailLocaleOptions' => self::options(),
            'vestnikEmailLocale' => $form->getData(self::FIELD),
        ]);
        return Hook::CONTINUE;
    }

    public function saveField(string $hookName, array $args): bool
    {
        /** @var Form $form */
        $form = $args[0];
        $user = $hookName === 'registrationform::execute' ? $form->user : Application::get()->getRequest()->getUser();
        $locale = (string) $form->getData(self::FIELD);
        if ($locale === '' && $hookName === 'registrationform::execute') {
            $locale = Locale::getLocale();
        }
        if ($user && isset(self::options()[$locale])) {
            $user->setData(self::FIELD, $locale);
        }
        return Hook::CONTINUE;
    }

    // ------------------------------------------------ автоматические письма

    /**
     * Перед отправкой: если письмо - неправленый шаблон OJS и у всех
     * получателей один язык, текст берётся из того же шаблона на этом языке.
     */
    // Хук Mailable::build вызывается через Hook::run и передаёт аргументы по
    // именам: callback(hookName, mailable: ...), а не массивом.
    public function switchTemplate(string $hookName, mixed $mailable = null): bool
    {
        if (!$mailable instanceof Mailable || !$mailable::getEmailTemplateKey() || !$mailable->to) {
            return Hook::CONTINUE;
        }
        try {
            $context = self::variableObject($mailable, ContextEmailVariable::class, 'context');
            $submission = self::variableObject($mailable, SubmissionEmailVariable::class, 'submission');
            if (!$context instanceof Context) {
                return Hook::CONTINUE;
            }
            if ($this->reviewerInviteSubject($mailable, $context)) {
                return Hook::CONTINUE;
            }
            $targets = [];
            foreach ($mailable->to as $recipient) {
                $targets[self::forAddress((string) $recipient['address'], $context, $submission ? (int) $submission->getId() : null)] = true;
            }
            if (count($targets) !== 1) {
                return Hook::CONTINUE; // у получателей разные языки - как выбрал отправитель
            }
            $target = array_key_first($targets);

            $templates = [Repo::emailTemplate()->getByKey($context->getId(), $mailable::getEmailTemplateKey())];
            foreach (Repo::emailTemplate()->getCollector($context->getId())->alternateTo([$mailable::getEmailTemplateKey()])->getMany() as $alternate) {
                $templates[] = $alternate;
            }
            foreach (array_filter($templates) as $template) {
                $source = self::matchingLocale($mailable, $template);
                if ($source === null) {
                    continue;
                }
                if ($source === $target || !$template->getData('body', $target)) {
                    return Hook::CONTINUE;
                }
                $mailable->setLocale($target);
                $mailable->setData($target);
                $mailable->subject((string) $template->getData('subject', $target));
                $mailable->body((string) $template->getData('body', $target));
                return Hook::CONTINUE;
            }
        } catch (\Throwable $error) {
            // Язык письма - не повод не отправить письмо.
            error_log('vestnikRules EmailLanguage: ' . $error->getMessage());
        }
        return Hook::CONTINUE;
    }

    /**
     * На каком языке шаблона написано письмо: текст и тема совпадают с
     * шаблоном (как есть или с подставленными данными). null - правили вручную.
     */
    private static function matchingLocale(Mailable $mailable, $template): ?string
    {
        $body = self::normalize((string) $mailable->view);
        $subject = self::normalize((string) $mailable->subject);
        foreach (array_keys(self::options()) as $locale) {
            $templateBody = (string) $template->getData('body', $locale);
            if ($templateBody === '') {
                continue;
            }
            $data = $mailable->getData($locale);
            $bodies = [self::normalize($templateBody), self::normalize(app('mailer')->compileParams($templateBody, $data))];
            $templateSubject = (string) $template->getData('subject', $locale);
            $subjects = [self::normalize($templateSubject), self::normalize(app('mailer')->compileParams($templateSubject, $data))];
            if (in_array($body, $bodies, true) && in_array($subject, $subjects, true)) {
                $mailable->setData($mailable->getLocale());
                return $locale;
            }
        }
        $mailable->setData($mailable->getLocale());
        return null;
    }

    private static function normalize(string $html): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], ' ', $html)), ENT_QUOTES | ENT_HTML5)));
    }

    /** Объект, с которым создано письмо (серия, статья), из его переменных. */
    private static function variableObject(Mailable $mailable, string $class, string $property): ?object
    {
        foreach ($mailable->getVariables() as $variable) {
            if ($variable instanceof $class) {
                $reflection = new \ReflectionProperty($variable, $property);
                $reflection->setAccessible(true);
                return $reflection->isInitialized($variable) ? $reflection->getValue($variable) : null;
            }
        }
        return null;
    }

    // ------------------------------------------- окно «Добавить рецензента»

    /** Таблица рецензентов OJS с fetchTemplateBody на языке рецензента. */
    public function reviewerInviteHandler(string $hookName, array $args): bool
    {
        [$component, $op] = [$args[0], $args[1]];
        if ($component !== 'grid.users.reviewer.ReviewerGridHandler' || $op !== 'fetchTemplateBody') {
            return Hook::CONTINUE;
        }
        $args[2] = new ReviewerInviteHandler();
        return Hook::ABORT;
    }

    /** Скрипт окна «Добавить рецензента» - на страницах кабинета. */
    public function addBackendScript(string $hookName, array $args = []): bool
    {
        if (!$this->plugin) {
            return Hook::CONTINUE;
        }
        $request = Application::get()->getRequest();
        $file = $this->plugin->getPluginPath() . '/js/reviewerInvite.js';
        TemplateManager::getManager($request)->addJavaScript(
            'vestnikReviewerInvite',
            $request->getBaseUrl() . '/' . $file . '?v=' . @filemtime(\PKP\core\Core::getBaseDir() . '/' . $file),
            ['contexts' => 'backend', 'priority' => TemplateManager::STYLE_SEQUENCE_LAST]
        );
        return Hook::CONTINUE;
    }

    /**
     * Приглашение рецензента из окна «Добавить рецензента»: текст в окне уже на
     * языке рецензента (vestnikMessageLocale приходит с формой), OJS же берёт
     * тему на языке интерфейса редактора - подставляем тему на языке текста.
     */
    private function reviewerInviteSubject(Mailable $mailable, Context $context): bool
    {
        $request = Application::get()->getRequest();
        $locale = (string) $request->getUserVar('vestnikMessageLocale');
        if ($locale === '' || !isset(self::options()[$locale])
            || !in_array($mailable::getEmailTemplateKey(), self::REVIEW_REQUEST_KEYS, true)) {
            return false;
        }
        $template = Repo::emailTemplate()->getByKey($context->getId(), (string) ($request->getUserVar('template') ?: $mailable::getEmailTemplateKey()));
        if (!$template || !$template->getData('subject', $locale)) {
            return false;
        }
        $mailable->setLocale($locale);
        $mailable->setData($locale);
        $mailable->subject((string) $template->getData('subject', $locale));
        return true;
    }

    // ------------------------------------------- окно письма в решении

    /**
     * Страница решения: окно письма открывается на языке получателей, если
     * он у них один и шаблон на этом языке есть среди языков окна.
     */
    public function composerLocale(string $hookName, array $args): bool
    {
        [$templateMgr, $template] = [$args[0], $args[1]];
        if ($template !== 'decision/record.tpl') {
            return Hook::CONTINUE;
        }
        $context = Application::get()->getRequest()->getContext();
        $steps = $templateMgr->getState('steps');
        if (!$context || !is_array($steps)) {
            return Hook::CONTINUE;
        }
        foreach ($steps as $index => $step) {
            $config = (array) $step;
            if (!isset($config['recipientOptions'], $config['locales'], $config['locale'])) {
                continue;
            }
            $targets = [];
            foreach ((array) $config['recipientOptions'] as $option) {
                $user = Repo::user()->get((int) (((array) $option)['value'] ?? 0), true);
                $targets[self::forUser($user, $context)] = true;
            }
            $available = array_map(fn ($item) => ((array) $item)['locale'] ?? '', (array) $config['locales']);
            if (count($targets) === 1 && in_array(array_key_first($targets), $available, true)) {
                if (is_object($step)) {
                    $step->locale = array_key_first($targets);
                } else {
                    $steps[$index]['locale'] = array_key_first($targets);
                }
            }
        }
        $templateMgr->setState(['steps' => $steps]);
        return Hook::CONTINUE;
    }
}
