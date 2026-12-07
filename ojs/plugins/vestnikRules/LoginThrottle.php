<?php

/**
 * @file plugins/generic/vestnikRules/LoginThrottle.php
 *
 * Ограничение неудачных попыток входа по паролю.
 *
 * @class LoginThrottle
 */

namespace APP\plugins\generic\vestnikRules;

use APP\facades\Repo;
use Illuminate\Support\Facades\Cache;
use PKP\user\User;

class LoginThrottle
{
    public const ACCOUNT_LIMIT = 5;
    public const IP_LIMIT = 30;
    /** Окно подсчёта и срок блокировки, секунд. */
    public const WINDOW = 900;

    private const PREFIX = 'vestnikLogin.';

    /** Сколько секунд вход ещё закрыт (0 - открыт). */
    public static function lockedFor(string $login, string $ip): int
    {
        $until = max(
            (int) Cache::get(self::PREFIX . 'lock.' . self::accountKey($login), 0),
            (int) Cache::get(self::PREFIX . 'lock.' . self::ipKey($ip), 0)
        );
        return max(0, $until - time());
    }

    /** Неудачная попытка: счётчики, блокировка и письмо владельцу. */
    public static function failed(string $login, string $ip, ?int $contextId, string $locale): void
    {
        $account = self::accountKey($login);
        if (self::count($account, $ip) >= self::ACCOUNT_LIMIT) {
            self::lock($account);
            $user = self::user($login);
            if ($user && Cache::add(self::PREFIX . 'notified.' . $account, 1, self::WINDOW)) {
                SendLoginLockedMail::dispatch((int) $user->getId(), (int) $contextId, $locale);
            }
        }
        if (self::count(self::ipKey($ip)) >= self::IP_LIMIT) {
            self::lock(self::ipKey($ip));
        }
    }

    /** Успешный вход: счётчик учётной записи с начала. */
    public static function succeeded(string $login): void
    {
        Cache::forget(self::PREFIX . 'count.' . self::accountKey($login));
    }

    /**
     * Снять блокировку и счётчики учётной записи и адресов, с которых по ней
     * ошибались (проверки scripts/test-registration.py).
     */
    public static function clear(string $login): void
    {
        $account = self::accountKey($login);
        $data = Cache::get(self::PREFIX . 'count.' . $account);
        foreach ((array) ($data['ips'] ?? []) as $ipKey) {
            Cache::forget(self::PREFIX . 'count.' . $ipKey);
            Cache::forget(self::PREFIX . 'lock.' . $ipKey);
        }
        foreach (['count.', 'lock.', 'notified.'] as $kind) {
            Cache::forget(self::PREFIX . $kind . $account);
        }
    }

    /**
     * Счётчик в окне WINDOW от первой ошибки. Для учётной записи запоминаем
     * и адреса - чтобы clear() снял и их.
     */
    private static function count(string $key, ?string $ip = null): int
    {
        $cacheKey = self::PREFIX . 'count.' . $key;
        $data = Cache::get($cacheKey);
        if (!is_array($data) || ($data['until'] ?? 0) <= time()) {
            $data = ['n' => 0, 'until' => time() + self::WINDOW, 'ips' => []];
        }
        $data['n']++;
        if ($ip !== null) {
            $data['ips'] = array_values(array_unique(array_merge($data['ips'], [self::ipKey($ip)])));
        }
        Cache::put($cacheKey, $data, max(1, $data['until'] - time()));
        return $data['n'];
    }

    /**
     * Блокировка на WINDOW. Счётчик не обнуляем: он истекает раньше
     * блокировки (окно идёт от первой ошибки), а адреса из него нужны clear().
     */
    private static function lock(string $key): void
    {
        Cache::put(self::PREFIX . 'lock.' . $key, time() + self::WINDOW, self::WINDOW);
    }

    private static function user(string $login): ?User
    {
        $login = trim($login);
        if ($login === '') {
            return null;
        }
        return Repo::user()->getByUsername($login, true)
            ?? (str_contains($login, '@') ? Repo::user()->getByEmail($login, true) : null);
    }

    private static function accountKey(string $login): string
    {
        $user = self::user($login);
        return $user ? 'user.' . $user->getId() : 'login.' . sha1(mb_strtolower(trim($login)));
    }

    private static function ipKey(string $ip): string
    {
        return 'ip.' . sha1($ip);
    }
}
