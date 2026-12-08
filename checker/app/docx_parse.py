"""Разбор DOCX: текст, форматирование с учётом наследования стилей, счётчики."""
import math
import re
import zipfile
from dataclasses import dataclass, field
from pathlib import Path
from typing import Literal

from docx import Document
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.oxml.ns import qn

_OLE = bytes.fromhex("D0CF11E0A1B11AE1")
_CAPTION = re.compile(r"^\s*(таблица|кесте|table)\b", re.IGNORECASE)
_CHARS_PER_PAGE = 1800


class DocxError(Exception):
    def __init__(self, reason: Literal["not_docx", "corrupt", "encrypted"]):
        super().__init__(reason)
        self.reason = reason


@dataclass
class Para:
    index: int
    text: str
    style: str
    bold: bool
    centered: bool
    upper: bool


@dataclass
class ParsedDoc:
    paragraphs: list[Para]
    margins_cm: dict[str, float]
    line_spacing_values: set[float]
    fonts: set[str]
    font_sizes_pt: set[float]
    pages: int | None
    pages_estimated: bool
    image_count: int
    table_count: int
    picture_tables: int
    full_text: str = ""
    tables_text: list[str] = field(default_factory=list)


def _check_container(path: Path) -> None:
    head = path.read_bytes()[:8]
    if head.startswith(_OLE):
        raw = path.read_bytes()
        if "EncryptedPackage".encode("utf-16-le") in raw:
            raise DocxError("encrypted")
        raise DocxError("not_docx")
    if not head.startswith(b"PK"):
        raise DocxError("not_docx")
    try:
        with zipfile.ZipFile(path) as z:
            if z.testzip() is not None or "word/document.xml" not in z.namelist():
                raise DocxError("corrupt")
    except zipfile.BadZipFile as exc:
        raise DocxError("corrupt") from exc


def _style_chain(style):
    while style is not None:
        yield style
        style = style.base_style


def _doc_defaults(doc, xpath: str):
    found = doc.styles.element.xpath(xpath)
    return found[0] if found else None


def _font_name(doc, run, para) -> str | None:
    if run.font.name:
        return run.font.name
    for st in _style_chain(para.style):
        if st.font.name:
            return st.font.name
    rfonts = _doc_defaults(doc, "w:docDefaults/w:rPrDefault/w:rPr/w:rFonts")
    if rfonts is not None:
        return rfonts.get(qn("w:ascii")) or rfonts.get(qn("w:hAnsi"))
    return None


def _font_size(doc, run, para) -> float | None:
    if run.font.size:
        return run.font.size.pt
    for st in _style_chain(para.style):
        if st.font.size:
            return st.font.size.pt
    sz = _doc_defaults(doc, "w:docDefaults/w:rPrDefault/w:rPr/w:sz")
    return int(sz.get(qn("w:val"))) / 2 if sz is not None else None


def _line_spacing(doc, para) -> float | None:
    ls = para.paragraph_format.line_spacing
    if ls is None:
        for st in _style_chain(para.style):
            ls = st.paragraph_format.line_spacing
            if ls is not None:
                break
    if ls is None:
        spacing = _doc_defaults(doc, "w:docDefaults/w:pPrDefault/w:pPr/w:spacing")
        if spacing is not None and spacing.get(qn("w:line")):
            return round(int(spacing.get(qn("w:line"))) / 240, 2)
        return None
    return round(float(ls), 2) if isinstance(ls, float) else None


def _bold(para) -> bool:
    runs = [r for r in para.runs if r.text.strip()]
    if not runs:
        return False
    def is_bold(r):
        if r.bold is not None:
            return bool(r.bold)
        return any(st.font.bold for st in _style_chain(para.style))
    return all(is_bold(r) for r in runs)


def _centered(para) -> bool:
    align = para.paragraph_format.alignment
    if align is None:
        for st in _style_chain(para.style):
            if st.paragraph_format.alignment is not None:
                align = st.paragraph_format.alignment
                break
    return align == WD_ALIGN_PARAGRAPH.CENTER


def _pages(path: Path, full_text: str) -> tuple[int | None, bool]:
    try:
        with zipfile.ZipFile(path) as z:
            xml = z.read("docProps/app.xml").decode("utf-8", "ignore")
        m = re.search(r"<Pages>(\d+)</Pages>", xml)
        if m:
            return int(m.group(1)), False
    except (KeyError, zipfile.BadZipFile):
        pass
    return max(1, math.ceil(len(full_text) / _CHARS_PER_PAGE)), True


def parse(path: Path) -> ParsedDoc:
    _check_container(path)
    try:
        doc = Document(str(path))
    except Exception as exc:  # битый XML внутри допустимого zip
        raise DocxError("corrupt") from exc

    paragraphs: list[Para] = []
    fonts: set[str] = set()
    sizes: set[float] = set()
    spacings: set[float] = set()
    picture_tables = 0
    prev_text = ""
    body = doc.element.body
    for idx, para in enumerate(doc.paragraphs):
        text = para.text.strip()
        has_image = bool(para._p.xpath(".//w:drawing | .//w:pict"))
        if has_image and _CAPTION.match(prev_text):
            picture_tables += 1
        if text:
            letters = re.sub(r"[^\w]", "", text)
            paragraphs.append(
                Para(idx, text, para.style.name, _bold(para), _centered(para), bool(letters) and text.isupper())
            )
            for run in para.runs:
                if run.text.strip():
                    if (name := _font_name(doc, run, para)):
                        fonts.add(name)
                    if (size := _font_size(doc, run, para)) is not None:
                        sizes.add(size)
            if (ls := _line_spacing(doc, para)) is not None:
                spacings.add(ls)
            prev_text = text

    tables_text = [c.text for t in doc.tables for row in t.rows for c in row.cells if c.text.strip()]
    full_text = "\n".join(p.text for p in paragraphs)
    if tables_text:
        full_text += "\n" + "\n".join(tables_text)
    # Некоторые конвертеры не пишут раздел страницы (w:sectPr) или поля в нём:
    # тогда поля неизвестны, и проверка полей пропускается.
    margins: dict[str, float] = {}
    if len(doc.sections):
        sec = doc.sections[0]
        for side in ("top", "bottom", "left", "right"):
            value = getattr(sec, f"{side}_margin")
            if value is not None:
                margins[side] = round(value.cm, 2)
    pages, estimated = _pages(path, full_text)
    return ParsedDoc(
        paragraphs=paragraphs,
        margins_cm=margins,
        line_spacing_values=spacings,
        fonts=fonts,
        font_sizes_pt=sizes,
        pages=pages,
        pages_estimated=estimated,
        image_count=len(body.xpath(".//w:drawing | .//w:pict")),
        table_count=len(doc.tables),
        picture_tables=picture_tables,
        full_text=full_text,
        tables_text=tables_text,
    )
