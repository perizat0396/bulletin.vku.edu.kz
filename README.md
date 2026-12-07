# Вестник ВКУ имени С. Аманжолова

Портал пяти научных журналов (серий) университета на OJS 3.5.0-6. Языки: казахский, русский, английский.

| Путь | Серия | Print ISSN |
|---|---|---|
| `tfm` | Технические и физико-математические науки | нет |
| `nat` | Естественные науки | 2957-6415 |
| `pp` | Психолого-педагогические науки | 2959-0337 |
| `sh` | Социально-гуманитарные науки | 2957-6407 |
| `el` | Экономические и юридические науки | 2958-6240 |

В каждой серии шесть тематических разделов. DOI: Crossref, префикс 10.31551.

## Запуск

Нужен Docker Desktop. Файлы `.env` и `config.inc.php` в git не лежат, их передают отдельно.

```
.\run.ps1                запустить
.\run.ps1 -Stop          остановить (данные сохраняются)
.\run.ps1 -Status        состояние контейнеров и последней копии
.\run.ps1 -Logs          логи (-Service db|cron|jobs|mail|backup, -Follow)
.\run.ps1 -Backup        резервная копия сейчас
.\run.ps1 -Rebuild       пересоздать контейнеры
.\run.ps1 -RestoreCheck  поднять копию на :8082 и сверить с рабочей базой
```

Портал: http://localhost:8081, перехваченная почта (Mailpit): http://localhost:8025.

`docker compose down -v` не запускать: удалит тома с базой и файлами.

## Автопроверка статей

Контейнер `vestnik_ojs_checker` (папка `checker/`) сверяет поданную статью с правилами журнала и готовит
секретарю отчёт с рекомендацией. Порт наружу не публикуется, доступен только из сети compose.
Подробности, настройка ключа Gemini и проверка названий моделей: `checker/README.md`.
Спецификация: `docs/superpowers/specs/2026-12-07-article-precheck-design.md`.

## Контейнеры

| Контейнер | Назначение |
|---|---|
| `vestnik_ojs_app` | OJS (Apache, PHP) |
| `vestnik_ojs_db` | MariaDB 11.4 |
| `vestnik_ojs_cron` | планировщик OJS раз в минуту, ротация логов |
| `vestnik_ojs_jobs` | очередь заданий (письма и т. п.) |
| `vestnik_ojs_mail` | Mailpit, только локально |
| `vestnik_ojs_backup` | ежедневная копия базы и файлов в `backups/`, хранится 14 дней |

## Структура

```
ojs/themes/vestnik/        тема оформления (дочерняя от default)
ojs/plugins/vestnikRules/  модуль с правилами журнала
ojs/overrides/             шаблон Static Pages с заголовком H1
docker/                    Apache, Caddy, бэкап, ротация логов
scripts/                   наполнение, настройка и проверки
docs/                      ТЗ, макеты, справочные заметки
testdata/                  файлы для тестовых подач
```

Тема и модуль монтируются в контейнер, правки видны сразу.

## Роли

Учётная запись одна на портал, роли выдаются по сериям.

- Читатель и автор - сам человек, при регистрации и первой подаче.
- Рецензент - по заявке (при регистрации или со страницы «Рецензентам»), которую одобряет редакция серии, или по приглашению на статью.
- Технический секретарь - группа OJS «Редактор раздела», привязан к разделам; статьи раздела назначаются ему при подаче.
- Специалист - «Редактор журнала», работает в окне «Специалист».
- Главный редактор - «Управляющий журналом».
- Администратор - весь портал.

Редакционные роли назначаются вручную (`scripts/assign-editorial-roles.php` или «Пользователи и роли»).

## Модуль vestnikRules

Всё, чего нет в OJS, но требует ТЗ:

- не больше 5 авторов в статье;
- страница «Антиплагиат»: секретарь вносит процент, порог 70%, автор получает письмо; без проверки на рецензирование не отправить;
- решение по статье только после двух рецензий;
- окно «Специалист»: принять статью в выпуск (только с томом и номером) или вернуть секретарю с причиной;
- предупреждения при публикации: одна статья автора в выпуске, не в номерах подряд;
- срок исправлений 5 рабочих дней с автоотклонением (`RevisionDeadlines.php`, праздники РК в `HOLIDAYS` и `EXTRA_HOLIDAYS`, последний обновлять каждый год);
- PDF всего выпуска собирается автоматически;
- регистрация: поля «Город», «Учёная степень», «Язык писем», правила паролей (10-32 символа, без частых), подтверждение почты;
- вход через ORCID, ограничение попыток входа;
- заявки в рецензенты;
- письма на языке получателя;
- переводы недостающих строк OJS (`locale-overrides/`).

Правила стоят на хуке `Decision::validate`, поэтому действуют и в форме, и через API.

На новой установке модуль нужно зарегистрировать:

```
docker exec vestnik_ojs_app php lib/pkp/tools/installPluginVersion.php plugins/generic/vestnikRules/version.xml
```

Включает его в журналах `scripts/seed-journal-settings.php`.

## Тема

Дочерняя тема от стандартной (`setParent('defaultthemeplugin')`), шрифт Onest, фирменный синий `#3056D3`.

После правки `.less` или `.js` поднять `$assetVersion` в `VestnikThemePlugin.php` и очистить кэш:

```
docker exec vestnik_ojs_app sh -c "rm -f /var/www/html/cache/*.css; rm -rf /var/www/html/cache/t_compile/* /var/www/html/cache/opcache/*"
```

Шаблоны в `templates/` с теми же именами, что в ядре, - полные копии шаблонов OJS 3.5.0-6. При обновлении OJS их нужно сравнить с новыми оригиналами. Файлы `vestnik*.tpl` и `journalProfile.tpl` свои, в ядре их нет.

## Скрипты

PHP-скрипты выполняются внутри контейнера:

```
docker cp scripts/seed-journals.php vestnik_ojs_app:/var/www/html/tools/
docker cp scripts/journals.json vestnik_ojs_app:/var/www/html/tools/
docker exec vestnik_ojs_app php /var/www/html/tools/seed-journals.php /var/www/html/tools/journals.json --dry-run
```

Повторный запуск дублей не создаёт.

Наполнение:

- `build-*.py` собирают JSON из ТЗ, `scripts/generated/` - результат;
- `seed-journals.php`, `seed-journal-settings.php`, `seed-workflow.php`, `seed-pages.php`, `seed-navigation.php`, `seed-masthead.php`, `seed-email-templates.php`, `seed-registration.php`, `seed-kk-defaults.php` - настройки журналов, страницы, меню, письма;
- `seed-demo-issue.php` - демо-выпуски и учётки `demo_*` в `tfm` (пароль из `SEED_USER_PASSWORD` в `.env`);
- `cleanup-test-data.php` - удалить демо-данные перед запуском.

Проверки:

```
python scripts/run-php-test.py test-full-editorial-workflow.php all
python scripts/run-php-test.py test-permissions.php all
python scripts/run-php-test.py test-journal-rules.php all
python scripts/verify-public-pages.py
```

Остальные `test-*` и `verify-*` запускаются так же. Тесты создают временные данные и удаляют их после себя, письма проверяют через Mailpit, поэтому запускать их можно только при `smtp_server = mail`.

## Сервер

`docker-compose.prod.yml` добавляет Caddy (HTTPS и сертификат Let's Encrypt), закрывает порт 8081 и отключает Mailpit.

1. DNS на сервер, открыть 80 и 443.
2. В `.env`: `SITE_DOMAIN`, `ACME_EMAIL`, новые пароли базы.
3. `python scripts/prepare-server-config.py ДОМЕН` - `base_url`, `allowed_hosts`, `force_ssl`.
4. В `config.inc.php`: новые `salt`, `api_key_secret`, `altcha_hmackey`, SMTP университета.
5. `docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d`
6. ORCID: адрес возврата `https://ДОМЕН/index/orcidlogin/callback`.
7. Удалить демо-данные, назначить сотрудников, прогнать проверки.

Схему без домена проверяет `python scripts/test-server-https.py`. Копии из `backups/` на сервере нужно отправлять на другую машину.

## Особенности OJS 3.5.0-6

- Настройки модулей кэшируются: после правки базы напрямую очистить `cache/opcache`.
- Выпуск публикуется раньше статьи, иначе статья остаётся «запланированной» и отдаёт 404.
- Модули включаются в каждом журнале отдельно.
- Нет перевода строки - на странице выводится `##ключ##`, английского запасного варианта нет.
- В URL компонентов (`$$$call$$$`) нет сегмента языка.
- Хуки передают аргументы по-разному: `Mailable::build` и `PKPApplication::execute::catch` по именам, `APIHandler::endpoints::*` позиционно, шаблонные - `[&$params, $smarty, &$output]`.
- `SubEditorsDAO::editorExists()` падает с SQL-ошибкой; удаление материала с запрошенными исправлениями из CLI падает без контекста журнала (обход в `cleanup-test-data.php`).

## Ждёт решения заказчика

- Казахское название: «Жаршысы» или «Хабаршысы».
- ISSN технической серии, официальные названия серий.
- Домен и схема суффикса DOI (до первой публикации).
- Состав редакций, учётные данные Crossref, оплата.
- Официальные документы из меню: договоры, положение о рецензировании, состав редколлегии.
