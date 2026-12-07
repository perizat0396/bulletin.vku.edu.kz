from app.feedback import draft
from app.models import Finding, RefResult
from app.rules import load

RULES = load()


def f(rule_id, level="warning", detail=None):
    return Finding(rule_id=rule_id, level=level, message=RULES.text(rule_id), detail=detail)


def test_none_when_only_hints():
    assert draft([f("refs.count", "hint", "5 (10-15)")], [], "ru", RULES) is None


def test_ru_draft_lists_rule_text_and_detail():
    text = draft([f("margins", detail="left 2 (нужно 3)")], [], "ru", RULES)
    assert "Поля страницы" in text and "left 2" in text and "5 рабочих дней" in text


def test_kazakh_draft_uses_kazakh_rule_text_without_russian_detail_for_llm_rules():
    llm = f("style.scientific", detail="разговорный тон в введении")
    text = draft([f("margins", detail="left 2 (нужно 3)"), llm], [], "kk", RULES)
    assert "Бет жиектері" in text and "Қатаң ғылыми стиль" in text
    assert "разговорный" not in text and "left 2" in text


def test_english_draft():
    text = draft([f("keywords.count", detail="ru: 5 (6-8)")], [], "en", RULES)
    assert "There must be 6 to 8 keywords" in text and "5 working days" in text


def test_mismatch_reference_is_mentioned_unverified_is_not():
    refs = [
        RefResult(index=3, raw="x", status="mismatch", url="u", issues=["DOI"]),
        RefResult(index=4, raw="y", status="unverified", issues=["не найден"]),
    ]
    text = draft([f("margins")], refs, "ru", RULES)
    assert "3" in text and "№4" not in text


def test_no_accusing_words():
    refs = [RefResult(index=1, raw="x", status="mismatch")]
    text = draft([f("margins")], refs, "ru", RULES).lower()
    assert "выдуман" not in text and "fake" not in text and "фальшив" not in text
