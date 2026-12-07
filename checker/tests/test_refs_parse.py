from app.docx_parse import parse
from app.refs_parse import check, extract
from app.rules import load

RULES = load()
TITLE = ("ЗАГОЛОВОК", {"bold": True, "center": True})

LIST = [
    "1. Smith J. (2020). Machine learning in schools. Journal of Education, 12(3), 45-60. https://doi.org/10.1000/xyz123",
    "2. Иванов И.И. Методика обучения // Вестник науки. – 2019. – № 4. – С. 10-15.",
    "3. Brown T. (2018). Deep learning. Oxford University Press.",
]
ENGLISH = [
    "References",
    "1. Smith J. (2020). Machine learning in schools. Journal of Education, 12(3), 45-60.",
    "2. Ivanov I.I. (2019). Methodology of teaching. Vestnik nauki, 4, 10-15.",
    "3. Brown T. (2018). Deep learning. Oxford University Press.",
]


def doc_of(make_docx, body=None, refs=LIST, english=ENGLISH, authors_info=True):
    items = [TITLE, "Введение", body if body is not None else "Как показано в [1], а также [2, 3]."]
    if refs is not None:
        items += ["Список литературы"] + refs
    if english:
        items += english
    if authors_info:
        items += ["Сведения об авторах", "Иванов Иван"]
    return parse(make_docx(paragraphs=items))


def ids(findings):
    return {f.rule_id for f in findings}


def test_extracts_items_and_cited_numbers(make_docx):
    s = extract(doc_of(make_docx, body="См. [1], [2, 3] и [4–6]."))
    assert [i.index for i in s.items] == [1, 2, 3]
    assert s.cited_numbers == {1, 2, 3, 4, 5, 6}
    assert len(s.english_items) == 3


def test_doi_extracted_from_item(make_docx):
    s = extract(doc_of(make_docx))
    assert s.items[0].doi == "10.1000/xyz123"
    assert s.items[0].year == 2020
    assert s.items[1].doi is None


def test_title_guess_for_apa_and_gost(make_docx):
    s = extract(doc_of(make_docx))
    assert s.items[0].title_guess.startswith("Machine learning in schools")
    assert s.items[1].title_guess.startswith("Методика обучения")


def test_authors_info_not_part_of_english_block(make_docx):
    s = extract(doc_of(make_docx))
    assert all("Иванов Иван" != i.raw for i in s.english_items)


def test_no_section_gives_critical_not_exception(make_docx):
    f = check(extract(doc_of(make_docx, refs=None, english=None)), RULES)
    assert [x.rule_id for x in f] == ["refs.missing"] and f[0].level == "critical"


def test_cited_not_in_list_flagged(make_docx):
    f = check(extract(doc_of(make_docx, body="См. [1] и [7].")), RULES)
    hit = [x for x in f if x.rule_id == "refs.cited_not_listed"]
    assert hit and "7" in hit[0].detail


def test_listed_never_cited_flagged(make_docx):
    f = check(extract(doc_of(make_docx, body="См. [1].")), RULES)
    hit = [x for x in f if x.rule_id == "refs.listed_not_cited"]
    assert hit and "2" in hit[0].detail and "3" in hit[0].detail


def test_single_item_list_flagged_count(make_docx):
    f = check(extract(doc_of(make_docx, refs=LIST[:1], english=ENGLISH[:2], body="См. [1].")), RULES)
    assert any(x.rule_id == "refs.count" and "1" in x.detail for x in f)


def test_english_block_missing_flagged(make_docx):
    assert "refs.no_english_block" in ids(check(extract(doc_of(make_docx, english=None)), RULES))


def test_english_block_with_cyrillic_flagged_bsi(make_docx):
    eng = ["References", "1. Иванов И.И. Методика (2019). Вестник науки."]
    assert "refs.bsi_missing" in ids(check(extract(doc_of(make_docx, english=eng)), RULES))


def test_item_without_year_flagged_apa(make_docx):
    refs = LIST[:2] + ["3. Brown T. Deep learning. Oxford University Press."]
    f = check(extract(doc_of(make_docx, refs=refs)), RULES)
    assert any(x.rule_id == "refs.apa_shape" and "3" in x.detail for x in f)


def test_journal_item_without_doi_hint(make_docx):
    f = check(extract(doc_of(make_docx)), RULES)
    hit = [x for x in f if x.rule_id == "refs.no_doi_when_expected"]
    assert hit and "2" in hit[0].detail and hit[0].level == "hint"


def test_kazakh_heading_recognised(make_docx):
    items = [TITLE, "Введение", "См. [1].", "Әдебиеттер тізімі", LIST[0]]
    s = extract(parse(make_docx(paragraphs=items)))
    assert s is not None and len(s.items) == 1


def test_english_article_single_references_list_is_main_and_english_block(make_docx):
    items = [TITLE, "Introduction", "See [1].", "References", "1. Smith J. (2020). Machine learning in schools. Journal of Education, 12(3), 45-60."]
    s = extract(parse(make_docx(paragraphs=items)))
    assert s is not None and len(s.items) == 1 and len(s.english_items) == 1
    assert "refs.missing" not in ids(check(s, RULES)) and "refs.no_english_block" not in ids(check(s, RULES))
