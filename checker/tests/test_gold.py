"""Эталонный набор: чистая статья на каждом языке и по одной статье с известным нарушением."""
import json
import time

import httpx
import pytest
from fastapi.testclient import TestClient

from app.config import Settings
from app.main import create_app
from app.models import CheckRequestMeta
from app.pipeline import run
from app.rules import load
from tests.articles import GOOD_KWARGS, REFS_MAIN, TITLES, good_article, kw, words
from tests.test_pipeline import FakeGemini, http_all_found

RULES = load()
SETTINGS = Settings(secret="s", gemini_api_key="k", max_runtime_seconds=60)
NAMES = ["Иванов Иван Иванович", "Петрова А.Б."]


def meta(locale="ru"):
    return CheckRequestMeta(section="TFM3", locale=locale, redact_terms=NAMES)


def go(make_docx, items, locale="ru", gemini=None, http=None, **kw_):
    path = make_docx(paragraphs=items, **{**GOOD_KWARGS, **kw_})
    return run(path, meta(locale), SETTINGS, RULES, gemini or FakeGemini(language=locale), http or http_all_found())


@pytest.mark.parametrize("lang", ["ru", "kk", "en"])
def test_clean_articles_give_ready_in_three_languages(make_docx, lang):
    rep = go(make_docx, good_article(lang=lang), locale=lang)
    assert rep.findings == [], [f.rule_id for f in rep.findings]
    assert rep.verdict == "ready" and rep.complete


def _swap(items, old, new):
    return [new if i == old else i for i in items]


def _drop_prefix(items, prefix):
    return [i for i in items if not (isinstance(i, str) and i.startswith(prefix))]


def _long_abstract(items):
    out = list(items)
    out[out.index("Аннотация") + 1] = words(350)
    return out


VIOLATIONS = [
    ("margins", lambda a: (a, {"margins": (2, 2, 2, 1.5)})),
    ("font.family", lambda a: (a, {"font": "Arial"})),
    ("font.size", lambda a: (a, {"size": 14})),
    ("pages.range", lambda a: (a, {"pages_hint": 20})),
    ("figures.range", lambda a: (a, {"images": 2})),
    ("abstract.words", lambda a: (_long_abstract(a), {})),
    ("keywords.count", lambda a: (_swap(a, "Ключевые слова: " + kw(6), "Ключевые слова: " + kw(3)), {})),
    ("abstract.trilingual", lambda a: ([i for i in a if i not in ("Аңдатпа", "Түйін сөздер: " + kw(6))], {})),
    ("order.elements", lambda a: (_drop_prefix(a, "УДК"), {})),
    ("corresponding.marker", lambda a: (_swap(a, "И.И. Иванов¹*, А.Б. Петрова²", "И.И. Иванов¹, А.Б. Петрова²"), {})),
    ("refs.missing", lambda a: (good_article(refs=False, english=False), {})),
    ("refs.no_english_block", lambda a: (good_article(english=False), {})),
]


@pytest.mark.parametrize("rule_id,mutate", VIOLATIONS, ids=[v[0] for v in VIOLATIONS])
def test_each_gold_article_finds_its_known_violation(make_docx, rule_id, mutate):
    items, kwargs = mutate(good_article())
    rep = go(make_docx, items, **kwargs)
    assert rule_id in {f.rule_id for f in rep.findings}


def test_fake_reference_never_found_without_url(make_docx):
    def all_404(req):
        return httpx.Response(404)

    class HitGemini(FakeGemini):
        def search_reference(self, model, raw):
            from app.gemini import SearchHit
            return SearchHit(url="https://example.org/unrelated", title="example.org")

    def pages(req):
        return httpx.Response(200, text="<title>Cooking pasta</title>") if req.url.host == "example.org" else httpx.Response(404)

    rep = go(make_docx, good_article(), gemini=HitGemini(), http=httpx.Client(transport=httpx.MockTransport(pages)))
    assert rep.references and all(r.status == "unverified" and r.url is None for r in rep.references)


def test_no_author_name_in_any_gemini_request(make_docx):
    g = FakeGemini()
    seen = []
    original = g.generate_json

    def spy(model, prompt, schema):
        seen.append(prompt)
        return original(model, prompt, schema)

    g.generate_json = spy
    items = good_article()
    items[items.index("Введение") + 1] = "Как показал Иванов Иван Иванович, а также А.Б. Петрова, всё так [1]. Пишите: ivanov@vku.edu.kz."
    rep = go(make_docx, items, gemini=g)
    assert seen, "Gemini was not called"
    blob = "\n".join(seen)
    for needle in ("Иванов", "Петрова", "ivanov@", "Восточно-Казахстанский университет"):
        assert needle not in blob, needle


def test_container_leaves_no_files_after_run(make_docx, tmp_path):
    work = tmp_path / "work"
    client = TestClient(create_app(Settings(secret="s", work_dir=work)))
    path = make_docx(paragraphs=good_article(), **GOOD_KWARGS)
    r = client.post(
        "/checks", headers={"X-Checker-Secret": "s"},
        files={"file": ("a.docx", path.read_bytes())},
        data={"meta": json.dumps({"section": "TFM3", "locale": "ru", "redact_terms": NAMES})},
    )
    cid = r.json()["id"]
    for _ in range(100):
        if client.get(f"/checks/{cid}", headers={"X-Checker-Secret": "s"}).json()["state"] in ("done", "failed"):
            break
        time.sleep(0.1)
    assert list(work.iterdir()) == []
