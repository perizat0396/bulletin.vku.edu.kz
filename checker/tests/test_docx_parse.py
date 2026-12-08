import pytest

from app.docx_parse import DocxError, parse


def test_reads_margins_font_size(make_docx):
    d = parse(make_docx(paragraphs=["Текст"], margins=(2, 2, 3, 1.5)))
    assert d.margins_cm == {"top": 2.0, "bottom": 2.0, "left": 3.0, "right": 1.5}
    assert d.fonts == {"Times New Roman"}
    assert d.font_sizes_pt == {12.0}
    assert d.line_spacing_values == {1.0}


def test_docx_without_page_settings_is_parsed(make_docx, tmp_path):
    """Файл без раздела страницы (w:sectPr) - так сохраняют некоторые конвертеры: поля неизвестны, разбор не падает."""
    import docx

    path = make_docx(paragraphs=["Текст"])
    document = docx.Document(str(path))
    body = document.element.body
    for sect in body.findall("{http://schemas.openxmlformats.org/wordprocessingml/2006/main}sectPr"):
        body.remove(sect)
    bare = tmp_path / "bare.docx"
    document.save(str(bare))
    d = parse(bare)
    assert d.margins_cm == {}
    assert "Текст" in d.full_text


def test_font_inherited_from_style_is_resolved(make_docx):
    d = parse(make_docx(paragraphs=["Текст"], font="Arial", size=14, font_on_style_only=True))
    assert d.fonts == {"Arial"}
    assert d.font_sizes_pt == {14.0}


def test_pages_taken_from_app_xml(make_docx):
    d = parse(make_docx(paragraphs=["Текст"], pages_hint=12))
    assert d.pages == 12 and d.pages_estimated is False


def test_pages_estimated_without_app_xml_value(make_docx):
    d = parse(make_docx(paragraphs=["слово " * 1000], pages_hint=None))
    assert d.pages_estimated is True
    assert d.pages >= 3


def test_counts_images_and_tables(make_docx):
    d = parse(make_docx(paragraphs=["Таблица 1", "Рисунок"], images=3))
    assert d.image_count == 3
    assert d.table_count == 0


def test_image_after_table_caption_counts_as_picture_table(make_docx):
    d = parse(make_docx(paragraphs=["Таблица 1 – Данные"], images=1))
    assert d.picture_tables == 1


def test_paragraph_flags(make_docx):
    d = parse(make_docx(paragraphs=[("НАЗВАНИЕ СТАТЬИ", {"bold": True, "center": True}), "обычный текст"]))
    title, body = d.paragraphs[0], d.paragraphs[1]
    assert title.bold and title.centered and title.upper
    assert not body.bold and not body.centered and not body.upper
    assert d.full_text.startswith("НАЗВАНИЕ СТАТЬИ")


def test_kazakh_letters_preserved(make_docx):
    d = parse(make_docx(paragraphs=["Әдебиеттер тізімі ғқңөұүһі"]))
    assert "ғқңөұүһі" in d.full_text


def test_pdf_bytes_raise_not_docx(tmp_path):
    p = tmp_path / "a.docx"
    p.write_bytes(b"%PDF-1.7 fake")
    with pytest.raises(DocxError) as e:
        parse(p)
    assert e.value.reason == "not_docx"


def test_truncated_zip_raises_corrupt(make_docx, tmp_path):
    good = make_docx(paragraphs=["Текст"]).read_bytes()
    bad = tmp_path / "bad.docx"
    bad.write_bytes(good[: len(good) // 2])
    with pytest.raises(DocxError) as e:
        parse(bad)
    assert e.value.reason == "corrupt"


def test_encrypted_ole_raises_encrypted(tmp_path):
    p = tmp_path / "enc.docx"
    p.write_bytes(bytes.fromhex("D0CF11E0A1B11AE1") + b"\x00" * 64 + "EncryptedPackage".encode("utf-16-le"))
    with pytest.raises(DocxError) as e:
        parse(p)
    assert e.value.reason == "encrypted"


def test_legacy_doc_ole_is_not_docx(tmp_path):
    p = tmp_path / "old.docx"
    p.write_bytes(bytes.fromhex("D0CF11E0A1B11AE1") + b"\x00" * 64)
    with pytest.raises(DocxError) as e:
        parse(p)
    assert e.value.reason == "not_docx"
