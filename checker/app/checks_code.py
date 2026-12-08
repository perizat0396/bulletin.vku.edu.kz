"""Измеримые проверки правил журнала: выполняются кодом, без ИИ."""
import re

from app.anonymize import _find_title
from app.docx_parse import ParsedDoc
from app.models import CheckRequestMeta, Finding
from app.rules import RuleSet

_WORD = re.compile(r"[\w'’\-]+", re.UNICODE)
_UPPER = "А-ЯЁӘҒҚҢӨҰҮҺІA-Z"
_LOWER = "а-яёәғқңөұүһіa-z"
_AUTHOR = re.compile(rf"(?:[{_UPPER}]\.\s*){{1,2}}[{_UPPER}][{_LOWER}\-]+")

_ABSTRACT = {"kk": r"аңдатпа", "ru": r"аннотация|резюме", "en": r"abstract"}
_KEYWORDS = {"kk": r"түйін\s+сөздер", "ru": r"ключевые\s+слова", "en": r"keywords?"}
_ABSTRACT_ANY = re.compile(r"^\s*(" + "|".join(_ABSTRACT.values()) + r")\b[\s.:\-–—]*", re.IGNORECASE)
_KEYWORDS_ANY = re.compile(r"^\s*(" + "|".join(_KEYWORDS.values()) + r")\b[\s.:\-–—]*", re.IGNORECASE)
_UDC = re.compile(r"^\s*(удк|әож|udc)\b", re.IGNORECASE)
_IRSTI = re.compile(r"^\s*(мрнти|ғтамр|irsti)\b", re.IGNORECASE)
_INTRO = re.compile(r"^\s*(введение|кіріспе|introduction)\b", re.IGNORECASE)
_REFS = re.compile(r"^\s*(список\s+литературы|әдебиеттер\s+тізімі|references)\b", re.IGNORECASE)

MARGINS = {"top": 2.0, "bottom": 2.0, "left": 3.0, "right": 1.5}
ALLOWED_SIZES = {12.0, 10.0}  # 10 pt допустим для примечаний к таблицам


def _lang_of(pattern_map: dict, text: str) -> str | None:
    for lang, pat in pattern_map.items():
        if re.match(rf"^\s*({pat})\b", text, re.IGNORECASE):
            return lang
    return None


def _count_words(text: str) -> int:
    return len(_WORD.findall(text))


def _abstracts(doc: ParsedDoc) -> dict:
    """Язык -> текст аннотации (заголовок может стоять отдельно или в начале абзаца)."""
    result: dict = {}
    paras = doc.paragraphs
    i = 0
    while i < len(paras):
        lang = _lang_of(_ABSTRACT, paras[i].text)
        if lang is None:
            i += 1
            continue
        parts = [_ABSTRACT_ANY.sub("", paras[i].text, count=1)]
        j = i + 1
        while j < len(paras):
            t = paras[j].text
            if _ABSTRACT_ANY.match(t) or _KEYWORDS_ANY.match(t) or _INTRO.match(t) or _REFS.match(t):
                break
            parts.append(t)
            j += 1
        result.setdefault(lang, " ".join(p for p in parts if p.strip()))
        i = j
    return result


def _keywords(doc: ParsedDoc) -> dict:
    result: dict = {}
    for p in doc.paragraphs:
        lang = _lang_of(_KEYWORDS, p.text)
        if lang and lang not in result:
            body = _KEYWORDS_ANY.sub("", p.text, count=1)
            result[lang] = [k.strip() for k in re.split(r"[,;]", body) if k.strip()]
    return result


def _first_index(doc: ParsedDoc, pattern) -> int | None:
    for i, p in enumerate(doc.paragraphs):
        if pattern.match(p.text):
            return i
    return None


def run(doc: ParsedDoc, ruleset: RuleSet, meta: CheckRequestMeta) -> list[Finding]:
    findings: list[Finding] = []

    def add(rule_id: str, detail: str | None = None, location: str | None = None, level: str | None = None) -> None:
        rule = ruleset.get(rule_id)
        findings.append(
            Finding(rule_id=rule_id, level=level or rule.level, message=rule.text["ru"], location=location, detail=detail)
        )

    # Шрифт, кегль, поля, интервал.
    if doc.fonts and doc.fonts != {"Times New Roman"}:
        add("font.family", ", ".join(sorted(doc.fonts)))
    odd_sizes = sorted(s for s in doc.font_sizes_pt if s not in ALLOWED_SIZES)
    if odd_sizes or (doc.font_sizes_pt and 12.0 not in doc.font_sizes_pt):
        add("font.size", ", ".join(f"{s:g}" for s in sorted(doc.font_sizes_pt)))
    wrong = [f"{k} {doc.margins_cm[k]:g} (нужно {v:g})" for k, v in MARGINS.items() if k in doc.margins_cm and abs(doc.margins_cm[k] - v) > 0.1]
    if wrong:
        add("margins", "; ".join(wrong))
    if any(abs(v - 1.0) > 0.05 for v in doc.line_spacing_values):
        add("spacing", ", ".join(f"{v:g}" for v in sorted(doc.line_spacing_values)))

    # Объём и иллюстрации.
    if doc.pages is not None and not 10 <= doc.pages <= 15:
        approx = doc.pages_estimated
        add("pages.range", f"{'~' if approx else ''}{doc.pages} (10-15)", level="hint" if approx else None)
    if not 5 <= doc.image_count <= 10:
        add("figures.range", f"{doc.image_count} (5-10)")
    if doc.picture_tables:
        add("tables.as_image", str(doc.picture_tables))

    # Название и порядок элементов.
    title = _find_title(doc)
    strict_title = title is not None and doc.paragraphs[title].bold
    if title is None or not strict_title:
        add("title.format")
    anchors = {
        "УДК": _first_index(doc, _UDC),
        "МРНТИ": _first_index(doc, _IRSTI),
        "название": title,
        "аннотация": next((i for i, p in enumerate(doc.paragraphs) if _ABSTRACT_ANY.match(p.text)), None),
        "ключевые слова": _first_index(doc, _KEYWORDS_ANY),
        "введение": _first_index(doc, _INTRO),
        "список литературы": _first_index(doc, _REFS),
    }
    missing = [k for k in ("УДК", "МРНТИ") if anchors[k] is None]
    if missing:
        add("order.elements", "нет: " + ", ".join(missing))
    present = [(k, v) for k, v in anchors.items() if v is not None]
    if any(b[1] < a[1] for a, b in zip(present, present[1:])):
        add("order.elements", "порядок: " + " → ".join(k for k, _ in sorted(present, key=lambda kv: kv[1])))

    # Аннотации и ключевые слова на трёх языках.
    abstracts = _abstracts(doc)
    for lang in ("kk", "ru", "en"):
        if lang in abstracts:
            n = _count_words(abstracts[lang])
            if not 200 <= n <= 300:
                add("abstract.words", f"{lang}: {n} (200-300)", location=f"abstract/{lang}")
    keywords = _keywords(doc)
    gone = [lang for lang in ("kk", "ru", "en") if lang not in abstracts or lang not in keywords]
    if gone:
        add("abstract.trilingual", "нет: " + ", ".join(gone))
    for lang in ("kk", "ru", "en"):
        if lang in keywords and not 6 <= len(keywords[lang]) <= 8:
            add("keywords.count", f"{lang}: {len(keywords[lang])} (6-8)", location=f"keywords/{lang}")

    # Авторы.
    if title is not None and anchors["аннотация"] is not None:
        block = doc.paragraphs[title + 1 : anchors["аннотация"]]
        lines = [p.text for p in block if not re.match(r"^[¹²³⁴⁵⁶⁷⁸⁹⁰\d]", p.text) and "@" not in p.text]
        authors = sum(len(_AUTHOR.findall(t)) for t in lines)
        if authors > 5:
            add("authors.max", f"{authors} (max 5)")
        if not any("*" in p.text for p in block):
            add("corresponding.marker")
    return findings
