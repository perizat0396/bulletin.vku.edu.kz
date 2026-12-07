"""Проверка существования источников: Crossref, OpenAlex, затем Gemini с поиском.

«found» ставится только вместе со ссылкой на страницу и только если название
(и год, когда он известен) совпали с записью автора. Слова «выдуман» здесь нет.
"""
import re
from urllib.parse import quote

import httpx

from app.gemini import GeminiClient
from app.models import RefResult
from app.refs_parse import RefItem

_TOKEN = re.compile(r"[\w]{4,}", re.UNICODE)
MATCH_THRESHOLD = 0.8
MAX_PAGE_BYTES = 500_000


def _tokens(text: str) -> set[str]:
    return {t.lower() for t in _TOKEN.findall(text)}


def title_match(candidate_title: str, text: str) -> bool:
    """Доля значимых слов названия-кандидата, найденных в тексте записи или страницы."""
    cand = _tokens(candidate_title)
    if not cand:
        return False
    return len(cand & _tokens(text)) / len(cand) >= MATCH_THRESHOLD


def _year_ok(found: int | None, expected: int | None) -> bool:
    return expected is None or found is None or abs(found - expected) <= 1


def _crossref(item: RefItem, http: httpx.Client) -> RefResult | None:
    if not item.doi:
        return None
    try:
        resp = http.get(f"https://api.crossref.org/works/{quote(item.doi, safe='/')}", timeout=10)
        if resp.status_code != 200:
            return None
        msg = resp.json()["message"]
        title = (msg.get("title") or [""])[0]
        year = (msg.get("issued", {}).get("date-parts") or [[None]])[0][0]
    except (httpx.HTTPError, ValueError, KeyError, IndexError, TypeError):
        return None
    url = f"https://doi.org/{item.doi}"
    if title_match(title, item.raw) and _year_ok(year, item.year):
        return RefResult(index=item.index, raw=item.raw, status="found", url=url)
    return RefResult(
        index=item.index, raw=item.raw, status="mismatch", url=url,
        issues=["DOI указывает на другую работу: " + title[:120]],
    )


def _openalex(item: RefItem, http: httpx.Client) -> RefResult | None:
    if not item.title_guess:
        return None
    try:
        resp = http.get("https://api.openalex.org/works", params={"search": item.title_guess, "per-page": 3}, timeout=10)
        results = resp.json().get("results", []) if resp.status_code == 200 else []
    except (httpx.HTTPError, ValueError, AttributeError):
        return None
    for work in results:
        if title_match(work.get("title") or "", item.raw) and _year_ok(work.get("publication_year"), item.year):
            url = work.get("doi") or work.get("id")
            if url:
                return RefResult(index=item.index, raw=item.raw, status="found", url=url)
    return None


def _verify_page(url: str, item: RefItem, http: httpx.Client) -> bool:
    if not item.title_guess or not url.startswith(("http://", "https://")):
        return False
    try:
        resp = http.get(url, timeout=10, follow_redirects=True)
        if resp.status_code != 200:
            return False
        page = resp.text[:MAX_PAGE_BYTES]
    except httpx.HTTPError:
        return False
    if not title_match(item.title_guess, re.sub(r"<[^>]+>", " ", page)):
        return False
    if item.year is not None:
        years = {int(y) for y in re.findall(r"\b(19\d{2}|20\d{2})\b", page)}
        return any(abs(y - item.year) <= 1 for y in years)
    return True


def _gemini(item: RefItem, http: httpx.Client, gemini: GeminiClient, model: str) -> RefResult | None:
    hit = gemini.search_reference(model, item.raw)
    if hit is None:
        return None
    if _verify_page(hit.url, item, http):
        return RefResult(index=item.index, raw=item.raw, status="found", url=hit.url)
    return None


def lookup(item: RefItem, http: httpx.Client, gemini: GeminiClient, model: str | None = None, budget: list[int] | None = None) -> RefResult:
    """budget - общий счётчик оставшихся запросов поиска Gemini ([n]); None - без ограничения."""
    for step in (_crossref, _openalex):
        found = step(item, http)
        if found is not None:
            return found
    issues = ["не найден в базах, проверить вручную"]
    if gemini.enabled:
        if budget is not None and budget[0] <= 0:
            issues.append("поиск Gemini не выполнен: достигнут limit запросов")
        else:
            if budget is not None:
                budget[0] -= 1
            found = _gemini(item, http, gemini, model or gemini.settings.model_main)
            if found is not None:
                return found
    return RefResult(index=item.index, raw=item.raw, status="unverified", issues=issues)


def lookup_all(items: list[RefItem], http: httpx.Client, gemini: GeminiClient, max_gemini_calls: int = 20, model: str | None = None) -> list[RefResult]:
    budget = [max_gemini_calls]
    return [lookup(item, http, gemini, model=model, budget=budget) for item in items]
