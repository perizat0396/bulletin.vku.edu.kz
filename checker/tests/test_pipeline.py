import httpx
import pytest

from app.config import Settings
from app.gemini import GeminiClient
from app.models import CheckRequestMeta
from app.pipeline import run
from app.rules import load
from tests.articles import GOOD_KWARGS, REFS_MAIN, good_article

RULES = load()
SETTINGS = Settings(secret="s", gemini_api_key="k", max_runtime_seconds=60)
META = CheckRequestMeta(section="TFM3", locale="ru", redact_terms=["Иванов Иван Иванович", "Петрова А.Б."])


class FakeGemini:
    def __init__(self, language="ru", findings=(), up=True, settings=SETTINGS):
        self.settings = settings
        self.enabled = up
        self.up = up
        self.language = language
        self.findings = list(findings)
        self.calls = []

    def generate_json(self, model, prompt, schema):
        self.calls.append(("json", model))
        if not self.up:
            return None
        return {"language": self.language, "findings": self.findings if model == self.settings.model_main else []}

    def search_reference(self, model, raw):
        self.calls.append(("search", model))
        return None


def http_all_found():
    def handler(req):
        if req.url.host == "api.crossref.org":
            doi = req.url.path.split("/works/")[1]
            n = doi.split("ref")[-1]
            return httpx.Response(200, json={"message": {"title": [f"Study number {n} on machine learning in schools"], "issued": {"date-parts": [[2015 + int(n) % 8]]}}})
        return httpx.Response(404)

    return httpx.Client(transport=httpx.MockTransport(handler))


def go(make_docx, items=None, gemini=None, settings=SETTINGS, http=None, **docx_kwargs):
    kwargs = {**GOOD_KWARGS, **docx_kwargs}
    path = make_docx(paragraphs=items if items is not None else good_article(), **kwargs)
    return run(path, META, settings, RULES, gemini or FakeGemini(), http or http_all_found())


def test_clean_article_gives_ready(make_docx):
    rep = go(make_docx)
    assert rep.verdict == "ready" and rep.complete is True and rep.findings == []
    assert len(rep.references) == len(REFS_MAIN) and all(r.status == "found" and r.url for r in rep.references)
    assert rep.rules_version == RULES.version and rep.feedback_draft is None


def test_one_critical_gives_rework_with_draft_in_article_language(make_docx):
    rep = go(make_docx, good_article(refs=False, english=False), FakeGemini(language="kk"))
    assert rep.verdict == "rework"
    assert any(x.rule_id == "refs.missing" and x.level == "critical" for x in rep.findings)
    assert rep.feedback_locale == "kk" and "Әдебиеттер тізімі" in rep.feedback_draft


def test_pdf_only_gives_rework_with_reason_and_draft(make_docx, tmp_path):
    p = tmp_path / "a.docx"
    p.write_bytes(b"%PDF-1.7 x")
    g = FakeGemini()
    rep = run(p, META, SETTINGS, RULES, g, http_all_found())
    assert rep.verdict == "rework" and rep.complete is False and rep.reason == "docx:not_docx"
    assert rep.feedback_draft
    assert g.calls == []


def test_no_author_block_with_critical_gives_rework_and_draft(make_docx):
    items = [i for i in good_article(refs=False, english=False) if i not in ("Аннотация", "Аңдатпа", "Abstract")]
    g = FakeGemini()
    rep = go(make_docx, items, g)
    assert rep.reason == "no_author_block" and rep.complete is False
    assert rep.verdict == "rework" and "Список литературы" in rep.feedback_draft
    assert g.calls == []


def test_no_author_block_gives_human_and_gemini_not_called(make_docx):
    items = [i for i in good_article() if i not in ("Аннотация", "Аңдатпа", "Abstract")]
    g = FakeGemini()
    rep = go(make_docx, items, g)
    assert rep.verdict == "human" and rep.reason == "no_author_block" and rep.complete is False
    assert g.calls == []


def test_gemini_down_gives_complete_false_but_code_findings_kept(make_docx):
    rep = go(make_docx, gemini=FakeGemini(up=False), margins=(2, 2, 2, 1.5))
    assert rep.complete is False
    assert any(x.rule_id == "margins" for x in rep.findings)


def test_gemini_down_and_clean_never_ready(make_docx):
    rep = go(make_docx, gemini=FakeGemini(up=False))
    assert rep.complete is False and rep.verdict == "human"


def test_three_warnings_give_rework(make_docx):
    rep = go(make_docx, font="Arial", margins=(2, 2, 2, 1.5), images=2)
    assert rep.verdict == "rework"


def test_runtime_limit_gives_incomplete(make_docx):
    rep = go(make_docx, settings=SETTINGS.model_copy(update={"max_runtime_seconds": 0}))
    assert rep.complete is False and rep.verdict == "human" and rep.reason == "timeout"


def test_hundred_page_doc_respects_limit(make_docx):
    items = good_article() + ["слово " * 300 for _ in range(600)]
    rep = go(make_docx, items, settings=SETTINGS.model_copy(update={"max_runtime_seconds": 0}), pages_hint=100)
    assert rep.complete is False


def test_feedback_has_no_accusing_word(make_docx):
    rep = go(make_docx, good_article(refs=False, english=False))
    assert rep.feedback_draft and "выдуман" not in rep.feedback_draft.lower()


def test_mismatch_reference_becomes_finding(make_docx):
    def handler(req):
        return httpx.Response(200, json={"message": {"title": ["Totally different quantum paper"], "issued": {"date-parts": [[2016]]}}})

    rep = go(make_docx, http=httpx.Client(transport=httpx.MockTransport(handler)))
    assert any(x.rule_id == "refs.mismatch" for x in rep.findings)


def test_model_findings_included(make_docx):
    g = FakeGemini(findings=[{"rule_id": "imrad.structure", "level": "warning", "detail": "нет методов", "location": ""}])
    rep = go(make_docx, gemini=g)
    assert any(x.rule_id == "imrad.structure" for x in rep.findings)


def test_findings_carry_rule_source(make_docx):
    rep = go(make_docx, margins=(2, 2, 2, 1.5))
    f = [x for x in rep.findings if x.rule_id == "margins"][0]
    assert f.source == RULES.get("margins").source


def test_draft_detail_drops_range_and_explains_number():
    from app.feedback import _detail
    assert _detail("0 (5-10)", "ru") == "в статье: 0"
    assert _detail("ru: 18 (200-300)", "ru") == "ru: 18"
    assert _detail("нет: МРНТИ", "ru") == "нет: МРНТИ"
