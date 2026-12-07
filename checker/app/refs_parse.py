"""Разбор списка литературы и проверка его оформления (без ИИ)."""
import re
from dataclasses import dataclass, field

from app.docx_parse import ParsedDoc
from app.models import Finding
from app.rules import RuleSet

_REFS_HEAD = re.compile(r"^\s*(список\s+литературы|әдебиеттер\s+тізімі)\s*:?\s*$", re.IGNORECASE)
_ENGLISH_HEAD = re.compile(r"^\s*references\s*:?\s*$", re.IGNORECASE)
_AUTHORS_INFO = re.compile(
    r"^\s*((расширенные\s+)?сведения\s+об\s+авторах|authors?['’]?\s+information|авторлар\s+туралы)\b", re.IGNORECASE
)
_NUMBER = re.compile(r"^\s*\[?(\d+)[.)\]]\s*")
_DOI = re.compile(r"10\.\d{4,9}/[^\s]+")
_YEAR = re.compile(r"\b(19\d{2}|20\d{2})\b")
_CITE = re.compile(r"\[(\d+(?:\s*[,;–\-]\s*\d+)*)\]")
_CYR = re.compile(r"[А-Яа-яЁёӘәҒғҚқҢңӨөҰұҮүҺһІі]")
_JOURNALISH = re.compile(r"//|\bJ\.|Journal|журнал|Вестник|Vestnik|\bVol\.|\bтом\b|№|\(\d+\)\s*,", re.IGNORECASE)


@dataclass
class RefItem:
    index: int
    raw: str
    doi: str | None
    year: int | None
    title_guess: str | None


@dataclass
class RefSection:
    items: list[RefItem] = field(default_factory=list)
    english_items: list[RefItem] = field(default_factory=list)
    cited_numbers: set[int] = field(default_factory=set)


def _title_guess(text: str) -> str | None:
    m = re.search(r"\)\.\s*([^.]{5,}?)\.", text)  # APA: Автор (2020). Название. Источник
    if m:
        return m.group(1).strip()
    m = re.match(r"^[^.]+\.\s*(?:[А-ЯA-ZӘҒҚҢӨҰҮҺІ]\.\s*)*([^/]{5,}?)\s*(?://|\s/\s)", text)  # ГОСТ: Автор А.А. Название // Источник
    if m:
        return m.group(1).strip()
    return None


def _parse_item(raw: str, fallback_index: int) -> RefItem:
    m = _NUMBER.match(raw)
    index = int(m.group(1)) if m else fallback_index
    text = _NUMBER.sub("", raw, count=1).strip()
    doi = _DOI.search(text)
    year = _YEAR.search(text)
    return RefItem(
        index=index,
        raw=text,
        doi=doi.group(0).rstrip(".,;)") if doi else None,
        year=int(year.group(1)) if year else None,
        title_guess=_title_guess(_DOI.sub("", text)),
    )


def _cited(texts: list[str]) -> set[int]:
    nums: set[int] = set()
    for text in texts:
        for m in _CITE.finditer(text):
            for part in re.split(r"[,;]", m.group(1)):
                bounds = [int(x) for x in re.findall(r"\d+", part)]
                if len(bounds) == 2 and re.search(r"[–\-]", part):
                    nums.update(range(bounds[0], bounds[1] + 1))
                elif bounds:
                    nums.add(bounds[0])
    return nums


def extract(doc: ParsedDoc) -> RefSection | None:
    paras = doc.paragraphs
    head = next((i for i, p in enumerate(paras) if _REFS_HEAD.match(p.text)), None)
    if head is None:
        # Статья на английском: единственный список под заголовком References.
        head = next((i for i, p in enumerate(paras) if _ENGLISH_HEAD.match(p.text)), None)
        if head is None:
            return None
        info = next((i for i in range(head + 1, len(paras)) if _AUTHORS_INFO.match(paras[i].text)), len(paras))
        items = [_parse_item(p.text, n) for n, p in enumerate(paras[head + 1 : info], start=1)]
        return RefSection(items=items, english_items=list(items), cited_numbers=_cited([p.text for p in paras[:head]]))
    end = len(paras)
    english_head = next((i for i in range(head + 1, len(paras)) if _ENGLISH_HEAD.match(paras[i].text)), None)
    info = next((i for i in range(head + 1, len(paras)) if _AUTHORS_INFO.match(paras[i].text)), None)
    main_end = min(x for x in (english_head, info, end) if x is not None)
    items = [_parse_item(p.text, n) for n, p in enumerate(paras[head + 1 : main_end], start=1)]
    english: list[RefItem] = []
    if english_head is not None:
        eng_end = info if info is not None and info > english_head else end
        english = [_parse_item(p.text, n) for n, p in enumerate(paras[english_head + 1 : eng_end], start=1)]
    return RefSection(items=items, english_items=english, cited_numbers=_cited([p.text for p in paras[:head]]))


def check(section: RefSection | None, ruleset: RuleSet) -> list[Finding]:
    findings: list[Finding] = []

    def add(rule_id: str, detail: str | None = None) -> None:
        rule = ruleset.get(rule_id)
        findings.append(Finding(rule_id=rule_id, level=rule.level, message=rule.text["ru"], detail=detail))

    if section is None:
        add("refs.missing")
        return findings

    n = len(section.items)
    if not 10 <= n <= 15:
        add("refs.count", f"{n} (10-15)")
    listed = {i.index for i in section.items}
    missing = sorted(section.cited_numbers - listed)
    if missing:
        add("refs.cited_not_listed", ", ".join(map(str, missing)))
    unused = sorted(listed - section.cited_numbers)
    if unused:
        add("refs.listed_not_cited", ", ".join(map(str, unused)))
    no_doi = [i.index for i in section.items if i.doi is None and i.year and i.year >= 2000 and _JOURNALISH.search(i.raw)]
    if no_doi:
        add("refs.no_doi_when_expected", ", ".join(map(str, no_doi)))
    if not section.english_items:
        add("refs.no_english_block")
    else:
        cyr = [i.index for i in section.english_items if _CYR.search(i.raw)]
        if cyr:
            add("refs.bsi_missing", ", ".join(map(str, cyr)))
    no_year = [i.index for i in section.items if i.year is None]
    if no_year:
        add("refs.apa_shape", ", ".join(map(str, no_year)))
    return findings
