<?php

/**
 * @file plugins/generic/vestnikRules/OrcidLoginHandler.php
 *
 * Вход через ORCID и привязка ORCID при регистрации - одним обменом с orcid.org
 * (OAuth, scope /authenticate), страница orcidlogin.
 *
 * @class OrcidLoginHandler
 */

namespace APP\plugins\generic\vestnikRules;

use APP\core\Application;
use APP\facades\Repo;
use APP\handler\Handler;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PKP\facades\Locale;
use PKP\orcid\OrcidManager;
use PKP\security\Validation;
use PKP\user\User;

class OrcidLoginHandler extends Handler
{
    public const SESSION_FLOW = 'vestnikOrcidFlow';
    public const SESSION_PENDING = 'vestnikOrcidPending';
    /** Сколько подтверждённый iD ждёт регистрации, секунд. */
    public const PENDING_LIFETIME = 1800;

    /** Серия и язык, откуда начали вход или привязку (до проверки state - текущие). */
    private array $flow = [];

    public function __construct(private VestnikRulesPlugin $plugin)
    {
        parent::__construct();
    }

    public static function enabled(): bool
    {
        $context = Application::get()->getRequest()->getContext();
        return OrcidManager::isEnabled($context) && OrcidManager::getClientId($context) !== '' && OrcidManager::getClientSecret($context) !== '';
    }

    public function start($args, $request)
    {
        if (!self::enabled()) {
            $request->redirect(null, 'login');
        }
        $mode = $request->getUserVar('mode') === 'register' ? 'register' : 'login';
        if ($mode === 'login' && Validation::isLoggedIn()) {
            $request->redirect(null, 'index');
        }
        $state = bin2hex(random_bytes(16));
        $context = $request->getContext();
        $request->getSession()->put(self::SESSION_FLOW, [
            'state' => $state,
            'mode' => $mode,
            'source' => self::safeSource((string) $request->getUserVar('source')),
            'context' => $context ? $context->getPath() : Application::SITE_CONTEXT_PATH,
            'locale' => Locale::getLocale(),
        ]);
        $request->redirectUrl(OrcidManager::getOauthPath($context) . 'authorize?' . http_build_query([
            'client_id' => OrcidManager::getClientId($context),
            'response_type' => 'code',
            'scope' => OrcidManager::ORCID_API_SCOPE_PUBLIC,
            'redirect_uri' => $this->callbackUrl($request),
            'state' => $state,
        ]));
    }

    public function callback($args, $request)
    {
        $session = $request->getSession();
        $flow = $session->pull(self::SESSION_FLOW);
        if (!is_array($flow) || !hash_equals((string) $flow['state'], (string) $request->getUserVar('state'))) {
            $this->back($request, 'login', 'failed');
        }
        // Возврат приходит на общий адрес портала: серия и язык - из сессии.
        $this->flow = $flow;
        $context = $flow['context'] === Application::SITE_CONTEXT_PATH
            ? null
            : Application::getContextDAO()->getByPath((string) $flow['context']);
        if ($request->getUserVar('error')) {
            // Человек отказался на orcid.org.
            $this->back($request, $flow['mode'], 'denied');
        }

        $token = $this->exchangeCode($context, $request, (string) $request->getUserVar('code'));
        if ($token === null) {
            $this->back($request, $flow['mode'], 'failed');
        }
        $orcidUri = (OrcidManager::isSandbox($context) ? OrcidManager::ORCID_URL_SANDBOX : OrcidManager::ORCID_URL) . $token['orcid'];
        $owner = self::verifiedOwner($orcidUri);

        if ($flow['mode'] === 'login' && $owner) {
            if ($owner->getDisabled()) {
                $this->back($request, 'login', $owner->getDateValidated() ? 'disabled' : 'notValidated');
            }
            $reason = null;
            if (!Validation::registerUserSession($owner, $reason)) {
                $this->back($request, 'login', 'failed');
            }
            // Свежий ключ доступа ORCID - в учётную запись.
            $owner->setVerifiedOrcidOAuthData(self::oauthData($orcidUri, $token));
            Repo::user()->edit($owner, ['orcidIsVerified', 'orcidAccessDenied', 'orcidAccessToken', 'orcidAccessScope', 'orcidRefreshToken', 'orcidAccessExpiresOn']);
            if ($flow['source']) {
                $request->redirectUrl($flow['source']);
            }
            // Как после входа по паролю: страница входа серии сама ведёт
            // вошедшего на домашнюю страницу по ролям.
            $this->redirectBack($request, 'login', null, []);
        }
        if ($owner) {
            // Привязка при регистрации, а ORCID уже у другой учётной записи.
            $this->back($request, 'login', 'alreadyLinked');
        }

        $session->put(self::SESSION_PENDING, [
            'data' => self::oauthData($orcidUri, $token),
            'name' => (string) ($token['name'] ?? ''),
            'until' => time() + self::PENDING_LIFETIME,
        ]);
        $this->back($request, 'register', $flow['mode'] === 'login' ? 'notLinked' : 'linked');
    }

    public function cancel($args, $request)
    {
        $request->getSession()->forget(self::SESSION_PENDING);
        $request->redirect(null, 'user', 'register');
    }

    /**
     * Подтверждённый ORCID, ожидающий регистрации (или null, если его нет или
     * он устарел).
     */
    public static function pending(): ?array
    {
        $session = Application::get()->getRequest()->getSession();
        $pending = $session->get(self::SESSION_PENDING);
        if (!is_array($pending) || ($pending['until'] ?? 0) < time()) {
            $session->forget(self::SESSION_PENDING);
            return null;
        }
        return $pending;
    }

    /**
     * Включённая или выключенная учётная запись, у которой этот ORCID
     * подтверждён. Неподтверждённые совпадения (iD из поля формы) не в счёт.
     */
    public static function verifiedOwner(string $orcidUri): ?User
    {
        $ids = DB::table('user_settings')
            ->where('setting_name', 'orcid')
            ->where('setting_value', $orcidUri)
            ->pluck('user_id');
        foreach ($ids as $id) {
            $user = Repo::user()->get((int) $id, true);
            if ($user && $user->hasVerifiedOrcid()) {
                return $user;
            }
        }
        return null;
    }

    private static function oauthData(string $orcidUri, array $token): array
    {
        return [
            'orcid' => $orcidUri,
            'orcidIsVerified' => true,
            'orcidAccessDenied' => null,
            'orcidAccessToken' => $token['access_token'],
            'orcidAccessScope' => $token['scope'] ?? OrcidManager::ORCID_API_SCOPE_PUBLIC,
            'orcidRefreshToken' => $token['refresh_token'] ?? null,
            'orcidAccessExpiresOn' => Carbon::now()->addSeconds((int) ($token['expires_in'] ?? 0))->toDateTimeString(),
        ];
    }

    /** Код с orcid.org - на iD и ключ доступа; null при любой ошибке. */
    private function exchangeCode($context, $request, string $code): ?array
    {
        if ($code === '') {
            return null;
        }
        try {
            $response = Application::get()->getHttpClient()->request('POST', OrcidManager::getApiPath($context) . OrcidManager::OAUTH_TOKEN_URL, [
                'form_params' => [
                    'code' => $code,
                    'grant_type' => 'authorization_code',
                    'client_id' => OrcidManager::getClientId($context),
                    'client_secret' => OrcidManager::getClientSecret($context),
                    'redirect_uri' => $this->callbackUrl($request),
                ],
                'headers' => ['Accept' => 'application/json'],
                'timeout' => 20,
            ]);
            $token = json_decode((string) $response->getBody(), true);
        } catch (\Throwable $exception) {
            OrcidManager::logError('vestnikRules ORCID login: ' . $exception->getMessage());
            return null;
        }
        if (!is_array($token) || empty($token['orcid']) || empty($token['access_token'])
            || !preg_match('/^\d{4}-\d{4}-\d{4}-\d{3}[\dX]$/', (string) $token['orcid'])) {
            return null;
        }
        return $token;
    }

    /** Один адрес возврата на весь портал: без серии и без языка. */
    public static function callbackUrl($request): string
    {
        $url = $request->getDispatcher()->url($request, Application::ROUTE_PAGE, Application::SITE_CONTEXT_PATH, 'orcidlogin', 'callback', urlLocaleForPage: '');
        $custom = OrcidManager::getCustomRedirectUrl();
        return $custom !== '' ? preg_replace('#^https?://[^/]+/#', rtrim($custom, '/') . '/', $url) : $url;
    }

    /** Возврат на вход или регистрацию с кодом сообщения (vestnikOrcid). */
    private function back($request, string $mode, string $message): void
    {
        $mode === 'register'
            ? $this->redirectBack($request, 'user', 'register', ['vestnikOrcid' => $message])
            : $this->redirectBack($request, 'login', null, ['vestnikOrcid' => $message]);
    }

    private function redirectBack($request, string $page, ?string $op, array $params): void
    {
        $request->redirect(
            $this->flow['context'] ?? null,
            $page,
            $op,
            null,
            $params ?: null,
            urlLocaleForPage: $this->flow['locale'] ?? null
        );
    }

    /** Только путь на этом же сайте, как у входа OJS. */
    private static function safeSource(string $source): string
    {
        $source = str_replace('@', '', $source);
        return preg_match('#^/\w#', $source) === 1 ? $source : '';
    }
}
