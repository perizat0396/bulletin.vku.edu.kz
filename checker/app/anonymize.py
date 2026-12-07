"""Обезличивание рукописи перед отправкой в облачную модель.

Вырезается всё, что раскрывает авторов: блок между названием и аннотацией,
раздел «Сведения об авторах», e-mail, телефоны, а также имена из redact_terms
в любом месте текста. Если блок авторов найти уверенно не удалось, возвращается
None: тогда текст в облако не уходит.
"""
import re

from app.docx_parse import ParsedDoc

PLACEHOLDER = "[АВТОР]"
ABSTRACT_HEADINGS = r"аңдатпа|аннотация|abstract|резюме"
AUTHORS_INFO_HEADINGS = (
    r"(расширенные\s+)?сведения\s+об\s+авторах|authors?['’]?\s+information|"
    r"information\s+about\s+(the\s+)?authors?|авторлар\s+туралы(\s+мәлімет)?"
)
REFERENCES_HEADINGS = r"список\s+литературы|әдебиеттер\s+тізімі|references"

_abstract_re = re.compile(rf"^\s*({ABSTRACT_HEADINGS})\b", re.IGNORECASE)
_authors_info_re = re.compile(rf"^\s*({AUTHORS_INFO_HEADINGS})\b", re.IGNORECASE)
_references_re = re.compile(rf"^\s*({REFERENCES_HEADINGS})\b", re.IGNORECASE)
_email_re = re.compile(r"[\w.+\-]+@[\w\-]+(?:\.[\w\-]+)+")
_phone_re = re.compile(r"(?:\+\d|\b8)[\s\-]?\(?\d{3}\)?[\s\-]?\d{3}[\s\-]?\d{2}[\s\-]?\d{2}\b")


def _find_title(doc: ParsedDoc) -> int | None:
    strict = [i for i, p in enumerate(doc.paragraphs) if p.centered and p.upper and p.bold]
    loose = [i for i, p in enumerate(doc.paragraphs) if p.centered and p.upper]
    pick = strict or loose
    return pick[0] if pick else None


def _find_abstract(doc: ParsedDoc, after: int) -> int | None:
    for i in range(after + 1, len(doc.paragraphs)):
        if _abstract_re.match(doc.paragraphs[i].text):
            return i
    return None


def _redactors(terms: list[str]) -> list[re.Pattern]:
    patterns: list[re.Pattern] = []
    for term in terms:
        term = term.strip()
        if not term:
            continue
        patterns.append(re.compile(re.escape(term), re.IGNORECASE))
        tokens = term.split()
        if len(tokens) <= 3 and not re.search(r"\d", term):
            for tok in tokens:
                core = tok.strip(".,;:()*¹²³⁴⁵⁶⁷⁸⁹⁰")
                if len(core) < 4:
                    continue
                stem = core[:-1] if len(core) >= 6 else core
                patterns.append(re.compile(rf"\b{re.escape(stem)}\w*", re.IGNORECASE))
    return patterns


def _scrub(text: str, patterns: list[re.Pattern]) -> str:
    text = _email_re.sub("", text)
    text = _phone_re.sub("", text)
    for pat in patterns:
        text = pat.sub(PLACEHOLDER, text)
    return text


def anonymize(doc: ParsedDoc, redact_terms: list[str]) -> str | None:
    title = _find_title(doc)
    if title is None:
        return None
    abstract = _find_abstract(doc, title)
    if abstract is None:
        return None

    paras = doc.paragraphs
    drop: set[int] = set(range(title + 1, abstract))
    for i, p in enumerate(paras):
        if i > abstract and _authors_info_re.match(p.text):
            j = i
            while j < len(paras) and not (j > i and _references_re.match(paras[j].text)):
                drop.add(j)
                j += 1
            break

    patterns = _redactors(redact_terms)
    kept = [_scrub(p.text, patterns) for i, p in enumerate(paras) if i not in drop]
    kept += [_scrub(t, patterns) for t in doc.tables_text]
    return "\n".join(t for t in kept if t.strip())
