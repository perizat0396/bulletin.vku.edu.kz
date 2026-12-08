<?php
/**
 * Создаёт ещё одного администратора с теми же ролями, что у учётки admin
 * (администратор сайта и менеджер всех серий).
 *
 *     docker cp scripts/create-admin.php vestnik_ojs_app:/var/www/html/tools/
 *     docker exec vestnik_ojs_app php /var/www/html/tools/create-admin.php ЛОГИН EMAIL
 *
 * Пароль скрипт не задаёт и не показывает: ставится случайный, который никто не знает.
 * Свой пароль владелец учётки задаёт сам через «Забыли пароль?» (письмо придёт на EMAIL,
 * на компьютере разработчика - в Mailpit, http://localhost:8025).
 */
require(dirname(__FILE__) . '/bootstrap.php');

use APP\facades\Repo;
use Illuminate\Support\Facades\DB;
use PKP\core\Core;
use PKP\security\Validation;

[$script, $username, $email] = array_pad($argv, 3, null);
if (!$username || !$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php create-admin.php USERNAME EMAIL\n");
    exit(1);
}
if (Repo::user()->getByUsername($username, true) || Repo::user()->getByEmail($email, true)) {
    fwrite(STDERR, "User {$username} or e-mail {$email} already exists\n");
    exit(1);
}
$source = Repo::user()->getByUsername('admin', true);
if (!$source) {
    fwrite(STDERR, "No admin user to copy roles from\n");
    exit(1);
}

$user = Repo::user()->newDataObject();
$user->setUsername($username);
foreach (['kk', 'ru', 'en'] as $locale) {
    $user->setGivenName('Администратор', $locale);
}
$user->setEmail($email);
$user->setCountry('KZ');
$user->setPassword(Validation::encryptCredentials($username, bin2hex(random_bytes(24))));
$user->setDateRegistered(Core::getCurrentDate());
$user->setMustChangePassword(true);
$userId = Repo::user()->add($user);

$now = Core::getCurrentDate();
$groups = DB::table('user_user_groups')->where('user_id', $source->getId())->whereNull('date_end')->pluck('user_group_id')->unique();
foreach ($groups as $groupId) {
    DB::table('user_user_groups')->insert(['user_group_id' => $groupId, 'user_id' => $userId, 'date_start' => $now]);
}
echo "Created {$username} (id {$userId}) with " . count($groups) . " roles copied from admin\n";
