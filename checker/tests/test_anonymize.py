from app.anonymize import anonymize
from app.docx_parse import parse

TITLE = ("ИСКУССТВЕННЫЙ ИНТЕЛЛЕКТ В ОБРАЗОВАНИИ", {"bold": True, "center": True})
NAMES = ["Иванов Иван Иванович", "Петрова А.Б."]


def _article(abstract_heading="Аннотация", tail=None, authors=True):
    items = ["УДК 004.8", "МРНТИ 28.23.25", TITLE]
    if authors:
        items += [
            "И.И. Иванов¹*, А.Б. Петрова²",
            "¹Восточно-Казахстанский университет имени С. Аманжолова, Усть-Каменогорск, Казахстан",
            "²Назарбаев Университет, Астана, Казахстан",
            "*Автор для корреспонденции: ivanov@vku.edu.kz",
        ]
    items += [abstract_heading, "Текст аннотации про методы и результаты.", "Введение", "Основной текст. По Иванову [3] это так. Пишите на a.b@mail.ru или +7 (777) 123-45-67."]
    items += tail or []
    return items


def _text(make_docx, items, terms=NAMES):
    return anonymize(parse(make_docx(paragraphs=items)), terms)


def test_removes_author_and_affiliation_block(make_docx):
    out = _text(make_docx, _article())
    assert out is not None
    assert "Аманжолова" not in out and "Назарбаев" not in out
    assert "Текст аннотации" in out and "ИСКУССТВЕННЫЙ ИНТЕЛЛЕКТ" in out


def test_removes_contact_block_and_email_phone(make_docx):
    tail = ["Список литературы", "1. Smith J. Title. 2020.", "Сведения об авторах", "Иванов Иван Иванович, д.т.н., профессор", "тел. +7 701 555 11 22, ivanov@vku.edu.kz"]
    out = _text(make_docx, _article(tail=tail))
    assert "Сведения об авторах" not in out and "профессор" not in out
    assert "Smith J." in out
    assert "@" not in out and "123-45-67" not in out


def test_redacts_name_in_body_and_case_forms(make_docx):
    out = _text(make_docx, _article())
    assert "Иванову" not in out
    assert "[АВТОР]" in out


def test_none_when_no_abstract_anchor(make_docx):
    items = ["УДК 1", TITLE, "И.И. Иванов", "Введение", "текст"]
    assert _text(make_docx, items) is None


def test_none_when_no_title(make_docx):
    items = ["Аннотация", "текст", "Введение"]
    assert _text(make_docx, items) is None


def test_kazakh_and_english_headings_recognised(make_docx):
    assert _text(make_docx, _article("Аңдатпа")) is not None
    assert _text(make_docx, _article("Abstract")) is not None


def test_no_original_name_in_output(make_docx):
    out = _text(make_docx, _article()).lower()
    for term in NAMES:
        assert term.lower() not in out
    assert "иванов" not in out and "петров" not in out


def test_short_tokens_do_not_redact_common_words(make_docx):
    out = _text(make_docx, _article(), terms=["Ли Ан"])
    assert "Текст аннотации" in out
