# checker: автопроверка статей

Отдельный контейнер для плагина `vestnikRules`. Принимает DOCX статьи, сверяет её с правилами журнала
и возвращает отчёт: вердикт (`ready` / `rework` / `human`), замечания, таблицу источников и черновик письма автору.
Решение всегда принимает технический секретарь. Спецификация: `docs/superpowers/specs/2026-12-07-article-precheck-design.md`.

## Как работает

1. `docx_parse`: текст и оформление DOCX (шрифт, поля, интервал, страницы, рисунки) с учётом наследования стилей.
2. `checks_code` и `refs_parse`: измеримые правила и оформление списка литературы. Без ИИ.
3. `anonymize`: из текста вырезаются авторы, аффилиации, e-mail, телефоны и имена из `redact_terms`.
   Если блок авторов найти не удалось, в облако ничего не уходит (вердикт `human`, причина `no_author_block`).
4. `semantic`: смысловые правила через Gemini (не больше двух запросов на статью).
5. `refs_lookup`: источники сверяются с Crossref и OpenAlex, затем Gemini с поиском Google. Статус `found`
   выставляется только со ссылкой и только если код сам открыл страницу и название с годом совпали.
6. `pipeline` собирает вердикт, `feedback` пишет черновик письма на языке статьи.

Контейнер ничего не хранит: файл удаляется сразу после проверки, задания живут 15 минут в памяти.

## Настройка (`.env` в корне проекта)

| Переменная | Назначение |
|---|---|
| `CHECKER_SECRET` | общий секрет между OJS и `checker` (в `config.inc.php`, секция `[vestnik]`: `checker_secret`) |
| `GEMINI_API_KEY` | ключ Gemini API; без него код-проверки работают, смысловые и поиск источников нет (вердикт `human`) |
| `MODEL_LIGHT`, `MODEL_LIGHT_ALT`, `MODEL_MAIN` | названия моделей (по умолчанию `gemini-3.5-flash-lite`, `gemini-3.1-flash-lite`, `gemini-3.8-flash`) |

**Названия моделей не проверены**, пока нет ключа. После добавления ключа выполните один раз:

```powershell
docker exec vestnik_ojs_checker python -c "from app.config import Settings; from app.gemini import GeminiClient; print(GeminiClient(Settings.from_env()).list_models())"
```

и убедитесь, что три названия есть в списке, а у `MODEL_MAIN` работает инструмент `google_search`.

## Правила журнала

Все правила лежат в `rules/vestnik-rules.yml` (источник: `docs/tz/vestnik-instrukciya.txt`, строки 392-625).
При изменении поднимайте `version`: она сохраняется в каждом отчёте. Числа в проверках кодом
(200-300 слов, 6-8 ключевых слов, поля, объём) заданы в `app/checks_code.py` и `app/refs_parse.py`.

## Тесты

```powershell
cd checker
python -m venv .venv
.\.venv\Scripts\python -m pip install -r requirements.txt
.\.venv\Scripts\python -m pytest -q
```

Статьи для тестов строятся программно (`tests/conftest.py`, `tests/articles.py`), бинарных образцов в репозитории нет.
