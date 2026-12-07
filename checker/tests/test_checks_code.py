import pytest

from app.checks_code import run
from app.docx_parse import parse
from app.models import CheckRequestMeta
from app.rules import load

RULES = load()
META = CheckRequestMeta(section="TFM1", locale="ru")
TITLE = ("ИСКУССТВЕННЫЙ ИНТЕЛЛЕКТ В ОБРАЗОВАНИИ", {"bold": True, "center": True})


def words(n: int) -> str:
    return " ".join(["слово"] * n)


def kw(n: int) -> str:
    return ", ".join(f"термин{i}" for i in range(n))


def article(ru=220, kk=220, en=220, kw_ru=6, authors="И.И. Иванов¹*, А.Б. Петрова²", drop_kk=False, order_swap=False):
    items = ["УДК 004.8", "МРНТИ 28.23.25", TITLE, authors, "¹Восточно-Казахстанский университет, Усть-Каменогорск, Казахстан"]
    if not drop_kk:
        items += ["Аңдатпа", words(kk), "Түйін сөздер: " + kw(6)]
    items += ["Аннотация", words(ru), "Ключевые слова: " + kw(kw_ru), "Abstract", words(en), "Keywords: " + kw(6)]
    items += ["Введение", "Текст введения.", "Список литературы", "1. Smith J. 2020."]
    if order_swap:
        items[0], items[1] = items[1], items[0]
    return items


def check(make_docx, items=None, **kwargs):
    kwargs.setdefault("pages_hint", 12)
    kwargs.setdefault("images", 6)
    doc = parse(make_docx(paragraphs=items if items is not None else article(), **kwargs))
    return run(doc, RULES, META)


def ids(findings):
    return {f.rule_id for f in findings}


def test_clean_article_has_no_findings(make_docx):
    assert check(make_docx) == []


def test_abstract_199_words_flagged(make_docx):
    assert "abstract.words" in ids(check(make_docx, article(ru=199)))


def test_abstract_200_words_ok(make_docx):
    assert "abstract.words" not in ids(check(make_docx, article(ru=200)))


def test_abstract_300_ok_301_flagged(make_docx):
    assert "abstract.words" not in ids(check(make_docx, article(en=300)))
    assert "abstract.words" in ids(check(make_docx, article(en=301)))


@pytest.mark.parametrize("n,flagged", [(5, True), (6, False), (8, False), (9, True)])
def test_keywords_count(make_docx, n, flagged):
    assert ("keywords.count" in ids(check(make_docx, article(kw_ru=n)))) is flagged


def test_margins_wrong_left_flagged(make_docx):
    assert "margins" in ids(check(make_docx, margins=(2, 2, 2, 1.5)))


def test_font_arial_flagged(make_docx):
    assert "font.family" in ids(check(make_docx, font="Arial"))


def test_font_size_14_flagged(make_docx):
    assert "font.size" in ids(check(make_docx, size=14))


def test_pages_16_flagged_with_detail(make_docx):
    f = [x for x in check(make_docx, pages_hint=16) if x.rule_id == "pages.range"]
    assert f and f[0].level == "warning" and "16" in f[0].detail


def test_estimated_pages_gives_hint_not_warning(make_docx):
    items = article() + [words(9000)]
    f = [x for x in check(make_docx, items, pages_hint=None) if x.rule_id == "pages.range"]
    assert f and f[0].level == "hint"


def test_figures_4_flagged(make_docx):
    assert "figures.range" in ids(check(make_docx, images=4))


def test_authors_6_flagged(make_docx):
    six = "А.А. Орлов, Б.Б. Волков, В.В. Сидоров, Г.Г. Попов, Д.Д. Лебедев, Е.Е. Козлов*"
    assert "authors.max" in ids(check(make_docx, article(authors=six)))


def test_five_authors_ok(make_docx):
    five = "А.А. Орлов, Б.Б. Волков, В.В. Сидоров, Г.Г. Попов, Д.Д. Лебедев*"
    assert "authors.max" not in ids(check(make_docx, article(authors=five)))


def test_missing_corresponding_marker(make_docx):
    assert "corresponding.marker" in ids(check(make_docx, article(authors="И.И. Иванов, А.Б. Петрова")))


def test_missing_kazakh_abstract_flagged(make_docx):
    f = [x for x in check(make_docx, article(drop_kk=True)) if x.rule_id == "abstract.trilingual"]
    assert f and "kk" in f[0].detail


def test_kazakh_abstract_words_counted_with_special_letters(make_docx):
    kz = " ".join(["әдебиеттер"] * 210)
    items = article()
    items[items.index("Аңдатпа") + 1] = kz
    assert "abstract.words" not in ids(check(make_docx, items))


def test_title_not_centered_flagged(make_docx):
    items = article()
    items[2] = "ИСКУССТВЕННЫЙ ИНТЕЛЛЕКТ В ОБРАЗОВАНИИ"
    assert "title.format" in ids(check(make_docx, items))


def test_order_udc_after_irsti_flagged(make_docx):
    assert "order.elements" in ids(check(make_docx, article(order_swap=True)))


def test_missing_udc_flagged(make_docx):
    items = [i for i in article() if not (isinstance(i, str) and i.startswith("УДК"))]
    assert "order.elements" in ids(check(make_docx, items))


def test_table_as_image_flagged(make_docx):
    items = article() + ["Таблица 1 – Данные"]
    assert "tables.as_image" in ids(check(make_docx, items, images=6))


def test_finding_uses_rule_level_and_text(make_docx):
    f = [x for x in check(make_docx, margins=(2, 2, 2, 1.5)) if x.rule_id == "margins"][0]
    assert f.level == "warning" and "Поля страницы" in f.message
