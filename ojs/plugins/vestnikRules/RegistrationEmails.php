<?php

/**
 * @file plugins/generic/vestnikRules/RegistrationEmails.php
 *
 * Письмо подтверждения почты после регистрации - через очередь, а не прямо во
 * время нажатия «Регистрация».
 *
 * @class RegistrationEmails
 */

namespace APP\plugins\generic\vestnikRules;

use Illuminate\Support\Facades\Event;
use PKP\config\Config;
use PKP\facades\Locale;
use PKP\observers\events\UserRegisteredContext;
use PKP\observers\events\UserRegisteredSite;

class RegistrationEmails
{
    public static function register(): void
    {
        Event::forget(UserRegisteredContext::class);
        Event::forget(UserRegisteredSite::class);
        Event::listen(UserRegisteredContext::class, function (UserRegisteredContext $event): void {
            self::queue((int) $event->recipient->getId(), (int) $event->context->getId());
        });
        Event::listen(UserRegisteredSite::class, function (UserRegisteredSite $event): void {
            self::queue((int) $event->recipient->getId(), 0);
        });
    }

    private static function queue(int $userId, int $contextId): void
    {
        if (Config::getVar('email', 'require_validation')) {
            SendValidationEmail::dispatch($userId, $contextId, Locale::getLocale());
        }
    }
}
