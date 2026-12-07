# Автопроверка статей Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** После подачи статьи контейнер `checker` проверяет её по правилам журнала и готовит секретарю отчёт с рекомендацией и черновиком письма автору.

**Architecture:** Плагин `vestnikRules` (PHP) ставит задание в очередь OJS, передаёт DOCX в контейнер `checker` (Python, FastAPI), опрашивает результат и сохраняет отчёт в данных подачи. Контейнер разбирает файл, обезличивает текст, считает измеримое кодом, смысловое и поиск источников отдаёт Gemini, проверенному по ссылкам и Crossref/OpenAlex. Секретарь видит отчёт на странице «Антиплагиат».

**Tech Stack:** Python 3.12, FastAPI, httpx, python-docx, lxml, pydantic, PyYAML, pytest; PHP 8.3 (OJS 3.5.0-6), Docker Compose, Gemini REST API.

**Spec:** `docs/superpowers/specs/2026-12-07-article-precheck-design.md`

## Global Constraints

- Статус подачи и антиплагиат остаются как сейчас: `recordOriginality` и статусы `vestnikOriginalityStatus` не менять.
- Автору ничего не уходит без действия секретаря.
- В Gemini уходит только обезличенный текст (имена, аффилиации, e-mail, телефоны вырезаны). Если блок авторов не найден уверенно, текст в облако не уходит: вердикт `human`.
- Статус источника только `found` (обязательно со ссылкой), `unverified`, `mismatch`. Слов «выдуман/fake» в отчёте нет.
- Файл статьи и тексты не хранятся в `checker` после выдачи отчёта и не попадают в логи.
- Ключ Gemini только в окружении контейнера `checker`, не в `config.inc.php`.
- Модели из окружения: `MODEL_LIGHT=gemini-3.5-flash-lite`, `MODEL_LIGHT_ALT=gemini-3.1-flash-lite`, `MODEL_MAIN=gemini-3.8-flash`. Названия даны владельцем и не проверены (Task 6 проверяет).
- Язык отчёта для секретаря: русский. Черновик автору: на языке статьи (`ru|kk|en`).
- Падение `checker` или таймаут Gemini не мешают подаче: отчёт `complete=false`.
- Локальная папка не является git-репозиторием. Перед первым коммитом: клонировать `vestnik-vku/vestnik` или `git init`; `config.inc.php` и `.env` не коммитить.
- Правила журнала лежат только в `checker/rules/vestnik-rules.yml` (поле `version`). Числа правил (200–300 слов, 6–8 ключевых слов, 10–15 страниц, 5–10 иллюстраций, поля 2/2/3/1,5 см, TNR 12, до 5 авторов, 10–15 источников) копируются из положения дословно.

## Review Focus

- DOCX повреждён, защищён паролем или подан только PDF: отчёт `human`, без падения, понятная причина.
- Статья на казахском с буквами `ә ғ қ ң ө ұ ү һ і`: слова в аннотации считаются верно, язык определяется.
- Нет раздела «Список литературы» или в нём одна запись: замечание уровня `critical`, не исключение.
- Имя автора встречается в теле статьи («по Иванову [3]»): вырезается по списку `redact_terms` из OJS, а не только по блоку.
- Gemini вернул не-JSON, 429 или ответ без ссылок поиска: источник `unverified`, отчёт продолжается.
- Файл на 100 страниц: проверка укладывается в лимит времени или отчёт `complete=false`.

---

## Task 1: Каркас `checker`, API и контейнер

**Files:**
- Create: `checker/Dockerfile`, `checker/requirements.txt`, `checker/app/__init__.py`, `checker/app/main.py`, `checker/app/config.py`, `checker/app/models.py`, `checker/tests/test_api.py`
- Modify: `docker-compose.yml` (сервис `checker`), `.env` (локально: `CHECKER_SECRET`, `GEMINI_API_KEY` пустой)

**Interfaces:**
- Produces: `app.models.Finding(rule_id: str, level: Literal["critical","warning","hint"], message: str, location: str|None, fix: str|None)`, `RefResult(index: int, raw: str, status: Literal["found","unverified","mismatch"], url: str|None, issues: list[str])`, `Report(rules_version: str, verdict: Literal["ready","rework","human"], complete: bool, findings: list[Finding], references: list[RefResult], feedback_draft: str|None, feedback_locale: str)`, `CheckRequestMeta(section: str, locale: Literal["ru","kk","en"], redact_terms: list[str])`.
- Produces: `app.config.Settings` (поля `secret`, `gemini_api_key`, `model_light`, `model_light_alt`, `model_main`, `job_ttl_seconds=900`, `max_runtime_seconds=240`).
- Produces: HTTP `POST /checks` (multipart: `file`, `meta` JSON; заголовок `X-Checker-Secret`) → `202 {"id": str}`; `GET /checks/{id}` → `{"state": "queued|running|done|failed", "report": Report|null}`; `GET /health` → `{"ok": true}`. Без верного секрета `401`.
- Produces: `app.main.run_pipeline(path: Path, meta: CheckRequestMeta) -> Report` (в этой задаче заглушка, возвращает `Report(verdict="human", complete=False, ...)`; заменится в Task 8).

- [ ] **Step 1: Write failing tests** в `checker/tests/test_api.py`: `test_health_ok`, `test_post_checks_requires_secret` (нет заголовка → 401), `test_post_then_get_returns_done_report` (создать DOCX через python-docx, POST, GET до `state == "done"`), `test_uploaded_file_deleted_after_done` (путь временного файла не существует после `done`).
- [ ] **Step 2: Run** `cd checker && pytest tests/test_api.py -v` → FAIL (нет модуля).
- [ ] **Step 3: Implement** `main.py` (FastAPI, фоновые задачи, словарь заданий в памяти с TTL, файл во временной папке, удаление в `finally`), `config.py` (из окружения), `models.py`, `requirements.txt`, `Dockerfile` (python:3.12-slim, uvicorn на 8000, без публикации порта наружу).
- [ ] **Step 4: Add compose service** `checker` в `docker-compose.yml`: build `./checker`, `environment` из `.env`, сеть по умолчанию, `restart: unless-stopped`, общий блок `logging`, порт наружу не публикуется.
- [ ] **Step 5: Run** `pytest tests/test_api.py -v` → PASS; `docker compose up -d --build checker` и `docker exec vestnik_ojs_app curl -s http://checker:8000/health` → `{"ok":true}`.
- [ ] **Step 6: Commit** `feat(checker): skeleton service with job API`.

---

## Task 2: Разбор DOCX

**Files:**
- Create: `checker/app/docx_parse.py`, `checker/tests/conftest.py`, `checker/tests/test_docx_parse.py`

**Interfaces:**
- Produces: `docx_parse.parse(path: Path) -> ParsedDoc`; `ParsedDoc(paragraphs: list[Para], margins_cm: dict[str, float], line_spacing_values: set[float], fonts: set[str], font_sizes_pt: set[float], pages: int|None, pages_estimated: bool, image_count: int, table_count: int, picture_tables: int, full_text: str)`; `Para(index: int, text: str, style: str, bold: bool, centered: bool, upper: bool)`.
- Produces: `docx_parse.DocxError(reason: Literal["not_docx","corrupt","encrypted"])`.
- Produces (fixtures): `conftest.build_docx(path, *, paragraphs, font="Times New Roman", size=12, margins=(2,2,3,1.5), pages_hint=None, images=0) -> Path`.

- [ ] **Step 1: Write failing tests**: `test_reads_margins_font_size` (поля 2/2/3/1.5, TNR 12), `test_font_inherited_from_style_is_resolved` (шрифт задан в стиле, не в run), `test_pages_taken_from_app_xml_else_estimated` (`pages_estimated` True без `docProps/app.xml`), `test_counts_images_and_tables`, `test_pdf_bytes_raise_not_docx`, `test_truncated_zip_raises_corrupt`, `test_encrypted_raises_encrypted`.
- [ ] **Step 2: Run** `pytest tests/test_docx_parse.py -v` → FAIL.
- [ ] **Step 3: Implement** `parse` на python-docx + lxml. Шрифт и кегль разрешать цепочкой: run → стиль абзаца → базовые стили → `docDefaults`. Страницы: `docProps/app.xml <Pages>`, иначе оценка `ceil(chars / 1800)` и `pages_estimated=True`. Шифрование определять по OLE-сигнатуре `D0CF11E0`.
- [ ] **Step 4: Run** → PASS.
- [ ] **Step 5: Commit** `feat(checker): DOCX parser with style resolution`.

---

## Task 3: Обезличивание

**Files:**
- Create: `checker/app/anonymize.py`, `checker/tests/test_anonymize.py`

**Interfaces:**
- Consumes: `ParsedDoc`, `Para` (Task 2).
- Produces: `anonymize.anonymize(doc: ParsedDoc, redact_terms: list[str]) -> str | None`. Возвращает текст без блока авторов и аффилиаций (между названием и аннотацией), без блока «Сведения об авторах / Authors' information / Авторлар туралы мәлімет», без e-mail и телефонов, с заменой каждого `redact_terms` (регистр не важен, формы слова по основе ≥4 символов) на `[АВТОР]`. Возвращает `None`, если блок авторов не найден уверенно (нет заголовка аннотации после названия).

- [ ] **Step 1: Write failing tests**: `test_removes_author_and_affiliation_block`, `test_removes_contact_block_and_email_phone`, `test_redacts_name_in_body_and_case_forms` («по Иванову [3]» → `[АВТОР]`), `test_none_when_no_abstract_anchor`, `test_kazakh_and_english_headings_recognised`, `test_no_original_name_in_output` (в тексте результата нет ни одного термина из `redact_terms`).
- [ ] **Step 2: Run** `pytest tests/test_anonymize.py -v` → FAIL.
- [ ] **Step 3: Implement** по якорям: название (абзац по центру, прописные, полужирный), заголовки аннотации на трёх языках (`Аңдатпа`, `Аннотация`, `Abstract`). Список заголовков вынести в константу модуля.
- [ ] **Step 4: Run** → PASS.
- [ ] **Step 5: Commit** `feat(checker): anonymize manuscript before cloud use`.

---

## Task 4: Перечень правил и проверки кодом

**Files:**
- Create: `checker/rules/vestnik-rules.yml`, `checker/app/rules.py`, `checker/app/checks_code.py`, `checker/tests/test_checks_code.py`

**Interfaces:**
- Consumes: `ParsedDoc`, `Finding`.
- Produces: `rules.load(path: Path) -> RuleSet` (`RuleSet.version: str`, `RuleSet.get(rule_id) -> Rule`; `Rule(id, kind: "code"|"llm", level, text: dict[str,str], source: str)`; текст на `ru|kk|en`, `source` вроде `vestnik-instrukciya.txt:448`).
- Produces: `checks_code.run(doc: ParsedDoc, ruleset: RuleSet, meta: CheckRequestMeta) -> list[Finding]`. Коды правил: `file.format`, `font.family`, `font.size`, `margins`, `spacing`, `pages.range`, `figures.range`, `title.format`, `order.elements`, `abstract.words`, `keywords.count`, `abstract.trilingual`, `authors.max`, `corresponding.marker`, `tables.as_image`, `refs.count`.
- Fixed values: слов в аннотации 200–300 (на каждом из трёх языков), ключевых слов 6–8, страниц 10–15, иллюстраций 5–10, источников 10–15 (уровень `hint`, остальные `warning`/`critical`), авторов не более 5.

- [ ] **Step 1: Write failing tests**: по одному на правило (`test_abstract_199_words_flagged`, `test_abstract_200_words_ok`, `test_abstract_300_ok_301_flagged`, `test_keywords_5_flagged_6_ok_8_ok_9_flagged`, `test_margins_wrong_left_flagged`, `test_font_arial_flagged`, `test_pages_16_flagged`, `test_figures_4_flagged`, `test_authors_6_flagged`, `test_missing_kazakh_abstract_flagged`, `test_kazakh_abstract_words_counted_with_special_letters`, `test_estimated_pages_gives_hint_not_warning`).
- [ ] **Step 2: Run** `pytest tests/test_checks_code.py -v` → FAIL.
- [ ] **Step 3: Write** `vestnik-rules.yml` из положения (`docs/tz/vestnik-instrukciya.txt:402-625`): код, тип, уровень, тексты ru/kk/en, `source`. Реализовать `rules.load` и `checks_code.run`; сообщения брать из правила на русском.
- [ ] **Step 4: Run** → PASS.
- [ ] **Step 5: Commit** `feat(checker): journal rules file and deterministic checks`.

---

## Task 5: Литература: разбор и проверка оформления

**Files:**
- Create: `checker/app/refs_parse.py`, `checker/tests/test_refs_parse.py`

**Interfaces:**
- Consumes: `ParsedDoc`, `Finding`.
- Produces: `refs_parse.extract(doc: ParsedDoc) -> RefSection | None` (`RefSection(items: list[RefItem], english_items: list[RefItem], cited_numbers: set[int])`; `RefItem(index: int, raw: str, doi: str|None, year: int|None, title_guess: str|None)`). `None`, если раздела нет.
- Produces: `refs_parse.check(section: RefSection | None, ruleset: RuleSet) -> list[Finding]`. Правила: `refs.missing` (critical, нет раздела), `refs.count` (hint, не 10–15), `refs.cited_not_listed`, `refs.listed_not_cited`, `refs.no_doi_when_expected` (hint: статья в журнале после 2000 без DOI), `refs.no_english_block` (нет References), `refs.bsi_missing` (в английском блоке кириллица), `refs.apa_shape` (нет года или авторов в записи).
- Распознаются заголовки на трёх языках: `Список литературы`, `Әдебиеттер тізімі`, `References`; ссылки `[1]`, `[2, 3]`, `[4–6]`.

- [ ] **Step 1: Write failing tests**: `test_extracts_items_and_cited_numbers` (в т.ч. `[2, 3]` и `[4–6]`), `test_cited_not_in_list_flagged`, `test_listed_never_cited_flagged`, `test_no_section_gives_critical_not_exception`, `test_single_item_list_flagged_count`, `test_english_block_with_cyrillic_flagged_bsi`, `test_doi_extracted_from_item`.
- [ ] **Step 2: Run** `pytest tests/test_refs_parse.py -v` → FAIL.
- [ ] **Step 3: Implement** без ИИ: регулярные выражения по заголовкам и нумерации; год и DOI из записи.
- [ ] **Step 4: Run** → PASS.
- [ ] **Step 5: Commit** `feat(checker): reference list parsing and format checks`.

---

## Task 6: Клиенты Crossref/OpenAlex и Gemini

**Files:**
- Create: `checker/app/refs_lookup.py`, `checker/app/gemini.py`, `checker/tests/test_refs_lookup.py`, `checker/tests/test_gemini.py`

**Interfaces:**
- Consumes: `RefItem` (Task 5), `RefResult`, `Settings`.
- Produces: `gemini.GeminiClient(settings, transport: httpx.BaseTransport | None = None)` с методами `generate_json(model: str, prompt: str, schema: dict) -> dict | None` (None при не-JSON, 429 после двух повторов, таймауте) и `search_reference(model: str, raw: str) -> SearchHit | None`, где `SearchHit(url: str, title: str, year: int | None)` берётся только из `groundingMetadata.groundingChunks[].web` ответа, не из текста модели; `None`, если ссылок нет. Метод `list_models() -> list[str]` (`GET /v1beta/models`).
- Produces: `refs_lookup.lookup(item: RefItem, client: httpx.Client, gemini: GeminiClient) -> RefResult`. Порядок: DOI → Crossref; иначе название+год → OpenAlex; иначе `gemini.search_reference`. `found` только при ссылке и названии, совпавшем с записью (нормализованное сходство ≥ 0,8) и годе ±1. Другая работа по DOI → `mismatch`. Нет результата → `unverified`.
- Produces: `refs_lookup.lookup_all(items, ..., max_gemini_calls: int = 20) -> list[RefResult]` (после лимита статус `unverified` с пометкой в `issues`).

- [ ] **Step 1: Write failing tests** на `httpx.MockTransport`: `test_doi_found_in_crossref`, `test_doi_points_to_other_work_is_mismatch`, `test_no_doi_falls_to_openalex_by_title`, `test_falls_to_gemini_only_when_bases_empty`, `test_gemini_hit_without_grounding_url_is_unverified`, `test_gemini_title_mismatch_is_unverified`, `test_gemini_429_and_non_json_do_not_raise`, `test_gemini_call_limit_marks_rest_unverified`, `test_found_always_has_url`.
- [ ] **Step 2: Run** `pytest tests/test_refs_lookup.py tests/test_gemini.py -v` → FAIL.
- [ ] **Step 3: Implement** запросы Crossref `/works/{doi}` и OpenAlex `/works?search=`; в `User-Agent` общий клиент без контактов владельца. Gemini REST `v1beta/models/{model}:generateContent` с инструментом `google_search`; ключ в заголовке `x-goog-api-key`.
- [ ] **Step 4: Run** → PASS.
- [ ] **Step 5: Verify models** (требуется ключ): `python -c "from app.gemini import GeminiClient; ..."` вывести `list_models()`; убедиться, что три названия из Global Constraints есть. Если нет, записать фактические названия в `.env` и отметить в отчёте исполнителя. Проверить, что у выбранной `MODEL_MAIN` работает `google_search`.
- [ ] **Step 6: Commit** `feat(checker): reference lookup via Crossref, OpenAlex and grounded Gemini`.

---

## Task 7: Смысловые проверки через Gemini

**Files:**
- Create: `checker/app/semantic.py`, `checker/tests/test_semantic.py`

**Interfaces:**
- Consumes: `GeminiClient.generate_json`, `RuleSet`, `Finding`, `CheckRequestMeta`.
- Produces: `semantic.run(text: str, ruleset: RuleSet, meta: CheckRequestMeta, gemini: GeminiClient) -> SemanticResult`; `SemanticResult(findings: list[Finding], language: Literal["ru","kk","en","mixed"], complete: bool)`. Проверяются правила типа `llm`: `style.scientific`, `imrad.structure`, `abstract.matches_text`, `abstract.covers_elements` (актуальность, цель, методы, результаты, выводы), `section.fit` (по `meta.section`), `title.no_abbreviations`, `keywords.quality`, `refs.recency`, `refs.self_citation`. Модель отвечает JSON по схеме; `level` и `message` берутся от модели, `rule_id` проверяется по набору правил, неизвестные отбрасываются. `complete=False`, если Gemini недоступен: findings пусты, ничего не выдумывается.
- Выбор модели: `model_light` для `title.no_abbreviations`, `keywords.quality`, язык; `model_main` для остальных. Не более двух запросов на статью (лёгкий пакет + основной).

- [ ] **Step 1: Write failing tests** с фейковым `GeminiClient`: `test_unknown_rule_id_dropped`, `test_valid_response_becomes_findings_with_rule_text`, `test_gemini_none_gives_complete_false_and_no_findings`, `test_at_most_two_requests`, `test_prompt_contains_no_redacted_name` (в запрос уходит только переданный текст), `test_section_title_passed_for_fit_check`.
- [ ] **Step 2: Run** `pytest tests/test_semantic.py -v` → FAIL.
- [ ] **Step 3: Implement** промпты на русском с текстом правил из `RuleSet`, ответ JSON-схемой; длинный текст не обрезать молча: при превышении лимита контекста `complete=False`.
- [ ] **Step 4: Run** → PASS.
- [ ] **Step 5: Commit** `feat(checker): semantic checks with Gemini`.

---

## Task 8: Сводка, вердикт, черновик письма, конвейер

**Files:**
- Create: `checker/app/feedback.py`, `checker/app/pipeline.py`, `checker/tests/test_pipeline.py`
- Modify: `checker/app/main.py` (заменить заглушку `run_pipeline`)

**Interfaces:**
- Consumes: всё из Tasks 2–7.
- Produces: `feedback.draft(findings: list[Finding], references: list[RefResult], locale: Literal["ru","kk","en"], ruleset: RuleSet) -> str | None` (только `critical` и `warning`, тексты правил на нужном языке, без фраз «выдуман»; `None`, если замечаний нет).
- Produces: `pipeline.run(path: Path, meta: CheckRequestMeta, settings: Settings, ruleset: RuleSet, gemini: GeminiClient, http: httpx.Client) -> Report`. Правила вердикта: любая причина `human` (DOCX-ошибка, `anonymize` вернул `None`, превышено `max_runtime_seconds`) → `human`, `complete=False`; есть `critical` или ≥3 `warning` → `rework`; иначе `ready`. Файл читается один раз; текст для Gemini только из `anonymize`.

- [ ] **Step 1: Write failing tests**: `test_clean_article_gives_ready`, `test_one_critical_gives_rework_with_draft_in_article_language`, `test_pdf_only_gives_human_with_reason`, `test_no_author_block_gives_human_and_gemini_not_called`, `test_gemini_down_gives_complete_false_but_code_findings_kept`, `test_runtime_limit_gives_incomplete`, `test_feedback_has_no_word_fake`, `test_hundred_page_doc_respects_limit`.
- [ ] **Step 2: Run** `pytest tests/test_pipeline.py -v` → FAIL.
- [ ] **Step 3: Implement** `pipeline.run` и `feedback.draft`; подключить в `main.run_pipeline`.
- [ ] **Step 4: Run** `pytest -v` по всему `checker/tests` → PASS.
- [ ] **Step 5: Commit** `feat(checker): pipeline, verdict and author feedback draft`.

---

## Task 9: Плагин OJS: запуск, клиент, хранение отчёта

**Files:**
- Create: `ojs/plugins/vestnikRules/Precheck.php`, `ojs/plugins/vestnikRules/PrecheckClient.php`, `ojs/plugins/vestnikRules/PrecheckJob.php`, `scripts/test-precheck.php`
- Modify: `ojs/plugins/vestnikRules/VestnikRulesPlugin.php` (константы `PRECHECK_REPORT = 'vestnikPrecheck'`, `PRECHECK_STATE = 'vestnikPrecheckState'`, `PRECHECK_DATE`, регистрация в `register`), `config.inc.php` (секция `[vestnik]`: `checker_url = http://checker:8000`, `checker_secret = ...`, только локально)

**Interfaces:**
- Produces: `PrecheckClient::submit(string $filePath, array $meta): string` (id задания), `PrecheckClient::fetch(string $id): array` (`['state' => ..., 'report' => ?array]`); исключение `PrecheckUnavailable` при сетевой ошибке.
- Produces: `Precheck::register(): void` (хук «подача завершена» и «загружена новая версия основного файла»; конкретные хуки найти в контейнере: `docker exec vestnik_ojs_app grep -rn "SubmissionSubmitted\|Submission::submit" lib/pkp classes | head` и выбрать подходящее), `Precheck::enqueue(Submission $s): void`, `Precheck::report(Submission $s): ?array`.
- Produces: `PrecheckJob` (OJS `Job`): берёт последний DOCX основного файла (если нет DOCX, сохраняет отчёт `verdict=human` с причиной `no_docx` без обращения к `checker`), собирает `meta` (`section` из раздела подачи, `locale` языка подачи, `redact_terms` из имён и аффилиаций всех авторов), отправляет, опрашивает до 4 минут, сохраняет отчёт и дату. При `PrecheckUnavailable`: состояние `unavailable`, подача не страдает.
- Produces: поля подачи через `Schema::get::submission` (по образцу `addSubmissionProperties`): отчёт (JSON-строка), состояние (`queued|running|done|failed|unavailable`), дата.

- [ ] **Step 1: Write failing test** `scripts/test-precheck.php` (по образцу `scripts/test-journal-rules.php`, запуск `python scripts/run-php-test.py test-precheck.php all`): `testEnqueueOnSubmitCreatesJob`, `testNoDocxStoresHumanReport`, `testRedactTermsContainAllAuthorNames`, `testCheckerDownSetsUnavailableAndKeepsSubmission`, `testReportStoredWithRulesVersion`, `testNewFileVersionRetriggers`, `testSecretNotLoggedOrStoredInSubmission`.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement** три класса. Сеть через Guzzle OJS; секрет из `Config::getVar('vestnik', 'checker_secret')`.
- [ ] **Step 4: Run** тест → PASS; затем вручную: подать тестовую статью (`testdata/statya-test.docx`) и убедиться, что у подачи появились состояние и отчёт.
- [ ] **Step 5: Commit** `feat(ojs): trigger, queue and store article precheck`.

---

## Task 10: Плагин OJS: отчёт и действия секретаря

**Files:**
- Create: `ojs/plugins/vestnikRules/PrecheckHandler.php`, `ojs/plugins/vestnikRules/templates/precheck.tpl`
- Modify: `ojs/plugins/vestnikRules/OriginalityHandler.php` (колонка «Автопроверка» и ссылка на отчёт), `ojs/plugins/vestnikRules/templates/originality.tpl`, `ojs/plugins/vestnikRules/styles/originality.css`, `ojs/plugins/vestnikRules/locale/{ru,kk,en}/locale.po`, `scripts/test-precheck.php`

**Interfaces:**
- Consumes: `Precheck::report`, `Precheck::enqueue`, `VestnikRulesPlugin::recordOriginality(Submission, string $status, ?int $percent, string $comment, User $editor)`.
- Produces: страница `/originality/precheck/{submissionId}` (роли как у `OriginalityHandler`: админ, менеджер, редактор раздела; редактор раздела только своих подач); действия `rerun`, `dismiss` (скрыть замечание с причиной), `sendFeedback` (редактируемый черновик → `recordOriginality(..., 'failed', ...)`), `confirmReady` (→ `recordOriginality(..., 'checking', ...)`). Состояние `unavailable|failed|running` показывается словами, не пустым экраном.

- [ ] **Step 1: Write failing tests** в `scripts/test-precheck.php`: `testSectionEditorSeesOnlyOwnSubmissionReport`, `testSendFeedbackUsesEditedTextNotDraft`, `testConfirmReadySetsChecking`, `testDismissedFindingHiddenAndReasonStored`, `testNothingSentToAuthorWithoutEditorAction`, `testUnavailableStateRendersMessage`.
- [ ] **Step 2: Run** `python scripts/run-php-test.py test-precheck.php all` → FAIL.
- [ ] **Step 3: Implement** хендлер и шаблон: вывод, замечания по уровням со ссылкой на пункт положения, таблица источников (статус, ссылка), поле черновика, кнопки. Все строки в `locale/ru|kk|en`.
- [ ] **Step 4: Run** тесты → PASS; затем скриншот страницы в браузерной панели.
- [ ] **Step 5: Commit** `feat(ojs): precheck report page and editor actions`.

---

## Task 11: Эталонный набор, сквозная проверка, документация

**Files:**
- Create: `checker/tests/gold/` (генерируемые DOCX через `build_docx`), `checker/tests/test_gold.py`, `checker/README.md`
- Modify: `README.md` (раздел «Автопроверка»), `docker-compose.prod.yml` (сервис `checker`)

**Interfaces:**
- Consumes: `pipeline.run`, фикстуры Task 2.
- Produces: набор ≥ 9 статей: чистая и с одним нарушением по каждому из правил Task 4, на `ru`, `kk`, `en`; список реальных и поддельных источников для `test_gold.py` (на `MockTransport`).

- [ ] **Step 1: Write tests** `test_gold.py`: `test_each_gold_article_finds_its_known_violation`, `test_clean_articles_give_ready_in_three_languages`, `test_fake_reference_never_found_without_url`, `test_no_author_name_in_any_gemini_request`, `test_container_leaves_no_files_after_run`.
- [ ] **Step 2: Run** `pytest checker/tests -v` → FAIL, затем подправить эталоны или код до PASS.
- [ ] **Step 3: Manual run** с реальным ключом: подать `testdata/statya-test.docx`, получить отчёт, открыть страницу отчёта; записать результаты и расхождения в `checker/README.md`.
- [ ] **Step 4: Docs** в `README.md`: запуск, переменные `.env`, как менять правила, как проверить модели.
- [ ] **Step 5: Commit** `test+docs: gold set and precheck docs`.

---

## Self-review (выполнено)

- **Покрытие спеки:** запуск (T9), измеримые правила (T4), структура и язык (T7), литература целиком (T5, T6, T7), три языка (T2, T4, T7, T8), обезличивание и анти-цели (T3, T8, T11), отчёт и действия (T10), перечень правил (T4), независимость от сбоев (T1, T8, T9, T10).
- **Согласованность типов:** `Finding`, `RefResult`, `Report`, `CheckRequestMeta` определены в T1 и используются дальше без изменений; `anonymize(...) -> str|None` (T3) используется в T8; `GeminiClient.generate_json` и `search_reference` (T6) используются в T7 и T6.
- **Допущение:** хук OJS «подача завершена» уточняется в T9 по коду контейнера. Модели проверяются в T6, шаг 5.
