<?php

/**
 * @file plugins/generic/vestnikRules/PasswordRules.php
 *
 * Слабые пароли - отказ при регистрации, смене и сбросе пароля.
 *
 * @class PasswordRules
 */

namespace APP\plugins\generic\vestnikRules;

use APP\core\Application;
use APP\template\TemplateManager;
use PKP\form\Form;
use PKP\form\validation\FormValidatorCustom;
use PKP\plugins\Hook;

class PasswordRules
{
    /** Формы OJS, где задаётся новый пароль (поле password). */
    public const FORMS = ['registrationform', 'changepasswordform', 'loginchangepasswordform', 'resetpasswordform'];

    /** Больше не примет поле пароля на входе OJS. */
    public const MAX_LENGTH = 32;

    /**
     * Самые частые пароли из открытых списков утечек длиной от 10 символов
     * (короче не пропустит минимальная длина), в том числе русская раскладка.
     */
    private const COMMON = [
        '1234567890', '0123456789', '0987654321', '12345678910', '1234567890q', '1234567890a',
        '123456789a', '123456789q', 'a123456789', 'q123456789', 'abc1234567', 'abcd123456',
        '1q2w3e4r5t', '1q2w3e4r5t6y', '1qaz2wsx3edc', '1qazxsw23edc', 'zaq12wsxcde3', 'qazwsxedcrfv',
        '123qweasdzxc', '1234qwer1234', '12345qwert', '12345qwerty', 'qwert12345', '123456qwerty',
        'qwertyuiop', 'qwertyuiop123', 'qwerty1234', 'qwerty12345', 'qwerty123456', 'asdfghjkl1',
        'asdfghjkl123', 'zxcvbnm123', 'zxcvbnm1234', 'abcdefghij', 'password12', 'password123',
        'password1234', 'passw0rd123', 'p@ssw0rd123', 'iloveyou12', 'iloveyou123', 'welcome123',
        'admin12345', 'admin123456', 'administrator', 'letmein123', 'princess12', 'sunshine12',
        'football12', 'superman12', 'kazakhstan', 'kazakhstan1', 'kazakhstan123', 'йцукенгшщз',
        'йцукенгшщзхъ', 'пароль1234', 'пароль12345', 'пароль123456',
    ];

    /**
     * Три правила - три отдельные проверки со своими сообщениями: человек
     * видит, что именно не так с паролем (длину и совпадение паролей
     * проверяет OJS, тоже отдельно).
     */
    public function addCheck(string $hookName, array $args): bool
    {
        /** @var Form $form */
        $form = $args[0];
        foreach (['tooLong', 'common', 'repeated', 'identity'] as $rule) {
            $form->addCheck(new FormValidatorCustom(
                $form,
                'password',
                'required',
                'plugins.generic.vestnikRules.password.' . $rule,
                fn ($password) => !in_array($rule, self::violations((string) $password, $this->identities($form)), true)
            ));
        }
        return Hook::CONTINUE;
    }

    /**
     * Принятие приглашения на роль (OJS 3.5): новый пользователь задаёт пароль
     * в мастере, запрос PUT /api/v1/invitations/{id}/key/{key}/refine.
     */
    public function checkInvitation(string $hookName, mixed ...$args): bool
    {
        $request = app('request');
        if ($request->getMethod() !== 'PUT'
            || !preg_match('~/invitations/(\d+)/key/[^/]+/refine/?$~', $request->getPathInfo(), $match)) {
            return Hook::CONTINUE;
        }
        $password = $request->input('invitationData.password');
        if (!is_string($password) || $password === '') {
            return Hook::CONTINUE;
        }
        $identities = [
            (string) $request->input('invitationData.username'),
            (string) \Illuminate\Support\Facades\DB::table('invitations')->where('invitation_id', (int) $match[1])->value('email'),
        ];
        $violations = self::violations($password, $identities);
        if (!$violations) {
            return Hook::CONTINUE;
        }
        $messages = array_map(fn ($rule) => __('plugins.generic.vestnikRules.password.' . $rule), $violations);
        http_response_code(422);
        header('Content-Type: application/json');
        echo json_encode(['errors' => ['password' => array_values($messages)]], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Форма регистрации: список частых паролей для подсказок в браузере
     * (js темы), чтобы они совпадали с проверкой на сервере.
     */
    public function display(string $hookName, array $args): bool
    {
        TemplateManager::getManager(Application::get()->getRequest())
            ->assign('vestnikCommonPasswords', json_encode(self::COMMON, JSON_UNESCAPED_UNICODE));
        return Hook::CONTINUE;
    }

    /**
     * Какие правила нарушены: tooLong, common, repeated, identity.
     *
     * @param string[] $identities имя пользователя и адрес почты
     */
    public static function violations(string $password, array $identities): array
    {
        $normalized = mb_strtolower(preg_replace('/\s+/u', '', $password));
        if ($normalized === '') {
            return []; // пустой пароль отклонит проверка OJS «обязательное поле»
        }
        $found = [];
        if (mb_strlen($password) > self::MAX_LENGTH) {
            $found[] = 'tooLong';
        }
        if (in_array($normalized, self::COMMON, true)) {
            $found[] = 'common';
        }
        if (preg_match('/^(.)\1+$/u', $normalized)) {
            $found[] = 'repeated';
        }
        foreach ($identities as $identity) {
            $identity = mb_strtolower(trim($identity));
            if ($identity !== '' && ($normalized === $identity || $normalized === explode('@', $identity)[0])) {
                $found[] = 'identity';
                break;
            }
        }
        return $found;
    }

    public static function isWeak(string $password, array $identities): bool
    {
        return self::violations($password, $identities) !== [];
    }

    /**
     * Имя пользователя и почта: из формы (регистрация, сброс) или вошедшего
     * пользователя (смена пароля в профиле).
     */
    private function identities(Form $form): array
    {
        $values = [(string) $form->getData('username'), (string) $form->getData('email')];
        $user = Application::get()->getRequest()->getUser();
        if ($user) {
            $values[] = (string) $user->getUsername();
            $values[] = (string) $user->getEmail();
        }
        return $values;
    }
}
