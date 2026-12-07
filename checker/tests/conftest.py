"""Фабрика тестовых DOCX: статьи строятся программно, бинарных образцов в git нет."""
import base64
import io
import re
import zipfile
from pathlib import Path

import pytest
from docx import Document
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.shared import Cm, Pt

_PNG = base64.b64decode(
    "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGNgYGD4DwABBAEAHzmo2QAAAABJRU5ErkJggg=="
)


def build_docx(
    path: Path,
    *,
    paragraphs: list,
    font: str = "Times New Roman",
    size: float = 12,
    margins: tuple = (2, 2, 3, 1.5),
    pages_hint: int | None = None,
    images: int = 0,
    font_on_style_only: bool = False,
) -> Path:
    """paragraphs: строки или кортежи (текст, {"bold":bool,"center":bool})."""
    doc = Document()
    normal = doc.styles["Normal"]
    normal.font.name = font
    normal.font.size = Pt(size)
    normal.paragraph_format.line_spacing = 1.0
    sec = doc.sections[0]
    sec.top_margin, sec.bottom_margin = Cm(margins[0]), Cm(margins[1])
    sec.left_margin, sec.right_margin = Cm(margins[2]), Cm(margins[3])
    for item in paragraphs:
        text, opts = (item, {}) if isinstance(item, str) else item
        p = doc.add_paragraph()
        run = p.add_run(text)
        if not font_on_style_only:
            run.font.name = font
            run.font.size = Pt(size)
        run.bold = opts.get("bold")
        if opts.get("center"):
            p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    for _ in range(images):
        doc.add_picture(io.BytesIO(_PNG))
    buf = io.BytesIO()
    doc.save(buf)
    data = _set_pages(buf.getvalue(), pages_hint)
    path.write_bytes(data)
    return path


def _set_pages(data: bytes, pages: int | None) -> bytes:
    out = io.BytesIO()
    with zipfile.ZipFile(io.BytesIO(data)) as zin, zipfile.ZipFile(out, "w", zipfile.ZIP_DEFLATED) as zout:
        for item in zin.infolist():
            blob = zin.read(item.filename)
            if item.filename == "docProps/app.xml":
                text = blob.decode("utf-8")
                text = re.sub(r"\s*<Pages>\d+</Pages>", "", text)
                if pages is not None:
                    text = text.replace("</Properties>", f"<Pages>{pages}</Pages></Properties>")
                blob = text.encode("utf-8")
            zout.writestr(item, blob)
    return out.getvalue()


@pytest.fixture
def make_docx(tmp_path):
    counter = {"n": 0}

    def _make(**kwargs) -> Path:
        counter["n"] += 1
        return build_docx(tmp_path / f"a{counter['n']}.docx", **kwargs)

    return _make
