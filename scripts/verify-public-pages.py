"""Read-only check of the public five-journal site after content seeding."""

import argparse
import html
import json
import re
from concurrent.futures import ThreadPoolExecutor, as_completed
from html.parser import HTMLParser
from pathlib import Path
from urllib.parse import urljoin, urlparse
from urllib.request import urlopen


ROOT = Path(__file__).resolve().parent
MANIFEST = json.loads((ROOT / "journals.json").read_text(encoding="utf-8"))
LOCALES = ("ru", "kk", "en")
# «Цели и тематика» и «Проверка оригинальности» удалены: их адреса
# переадресуют на «О журнале» и «Редакционную политику» и проверяются
# отдельно (REDIRECTS).
REDIRECTS = ("aims-and-scope", "originality-check", "reviewer-instructions", "how-to-submit")
POLICIES = (
    "publication-details", "editorial-policy",
    "peer-review", "publication-ethics",
    "open-access",
)
INFORMATION = ("authors", "readers", "librarians")
OTHER_PAGES = (
    "about", "about/submissions", "about/contact", "about/privacy", "about/editorialMasthead",
    "about/editorialHistory",
    "issue/current", "issue/archive", "search", "announcement", "reviewerapply",
    "login", "login/lostPassword", "user/register",
    # Ссылки страниц «Читателям» и «Библиотекарям»: OAI-PMH и ленты статей.
    "oai", "gateway/plugin/WebFeedGatewayPlugin/rss2", "gateway/plugin/WebFeedGatewayPlugin/atom",
)
# Ключ перевода, которого нет в языке, OJS выводит как ##ключ##.
MISSING_KEY = re.compile(r"##[A-Za-z0-9_.]+##")


class Extract(HTMLParser):
    def __init__(self):
        super().__init__()
        self.text = []
        self.links = []
        self.ids = set()
        self.h1_count = 0

    def handle_starttag(self, tag, attrs):
        values = dict(attrs)
        if "id" in values:
            self.ids.add(values["id"])
        if tag == "a" and values.get("href"):
            self.links.append(values["href"])
        if tag == "h1":
            self.h1_count += 1

    def handle_data(self, data):
        self.text.append(data)


def parse(markup):
    document = Extract()
    document.feed(markup)
    return document


def normalized_text(markup):
    return re.sub(r"\s+", " ", html.unescape(" ".join(parse(markup).text))).strip()


def fetch(base_url, path):
    with urlopen(urljoin(base_url.rstrip("/") + "/", path.lstrip("/")), timeout=15) as response:
        body = response.read().decode("utf-8")
        if response.status != 200:
            raise RuntimeError(f"{path}: HTTP {response.status}")
        if "Fatal error" in body or "Uncaught Exception" in body:
            raise RuntimeError(f"{path}: server error in HTML")
        return path, body


def verify(base_url):
    journals = MANIFEST["journals"]
    paths = {f"/index/{locale}" for locale in LOCALES}
    # Поиск по всему порталу: шаблон карточки статьи ядра без журнала падал с 500.
    paths.update(f"/index/{locale}/search/search?query=model" for locale in LOCALES)
    # Поиск по всем сериям - ссылка со страницы «Читателям».
    paths.update(f"/index/{locale}/search" for locale in LOCALES)
    sources = {}
    for journal in journals:
        code = journal["path"]
        source = json.loads((ROOT / "generated" / f"{code}-pages.json").read_text(encoding="utf-8"))
        sources[code] = source
        for locale in LOCALES:
            prefix = f"/{code}/{locale}"
            paths.add(prefix)
            paths.update(f"{prefix}/{slug}" for slug in POLICIES)
            paths.update(f"{prefix}/{slug}" for slug in REDIRECTS)
            paths.update(f"{prefix}/information/{audience}" for audience in INFORMATION)
            paths.update(f"{prefix}/{slug}" for slug in OTHER_PAGES)

    responses = {}
    with ThreadPoolExecutor(max_workers=8) as pool:
        pending = {pool.submit(fetch, base_url, path): path for path in paths}
        for task in as_completed(pending):
            path, body = task.result()
            responses[path] = body

    for path, body in sorted(responses.items()):
        missing = sorted(set(MISSING_KEY.findall(body)))
        if missing:
            raise RuntimeError(f"{path}: untranslated keys {missing}")

    # Лист стилей темы собирается из LESS при первом запросе.
    stylesheet = re.search(r'href="([^"]*css\?name=vestnik-v\d+)"', responses["/tfm/ru"])
    if not stylesheet:
        raise RuntimeError("/tfm/ru: theme stylesheet link not found")
    _, css = fetch(base_url, urlparse(html.unescape(stylesheet.group(1))).path + "?" + urlparse(html.unescape(stylesheet.group(1))).query)
    if len(css) < 50000 or ".vestnik_" not in css:
        raise RuntimeError("theme stylesheet is empty or incomplete")

    for locale in LOCALES:
        portal = parse(responses[f"/index/{locale}"])
        if portal.h1_count != 1:
            raise RuntimeError(f"/index/{locale}: expected one page heading, got {portal.h1_count}")
        portal_links = {urlparse(link).path for link in portal.links}
        expected_cards = {f"/{journal['path']}/{locale}" for journal in journals}
        if not expected_cards.issubset(portal_links) or f"/vestnik/{locale}" in portal_links:
            raise RuntimeError(f"/index/{locale}: wrong journal cards")

    authored_links = 0
    for journal in journals:
        code = journal["path"]
        source = sources[code]
        static_pages = {page["path"]: page for page in source["staticPages"]}
        if set(static_pages) != set(POLICIES):
            raise RuntimeError(f"{code}: wrong static page set")
        for locale in LOCALES:
            prefix = f"/{code}/{locale}"
            for page_path in (prefix, f"{prefix}/about/editorialMasthead", *(f"{prefix}/{slug}" for slug in POLICIES)):
                count = parse(responses[page_path]).h1_count
                if count != 1:
                    raise RuntimeError(f"{page_path}: expected one page heading, got {count}")
            homepage = normalized_text(responses[prefix])
            if journal["name"][locale] not in homepage:
                raise RuntimeError(f"{prefix}: wrong journal title")

            # Меню шапки: все страницы политик, кроме «Цели и тематика»
            # (тематика - на странице «О журнале»), правила для авторов и
            # редколлегия.
            parts = responses[prefix].split('<div class="pkp_structure_content">', 1)
            header_links = {urlparse(link).path for link in parse(parts[0]).links}
            required_nav = {f"{prefix}/{slug}" for slug in POLICIES}
            required_nav.update({f"{prefix}/about/submissions", f"{prefix}/about/editorialMasthead"})
            if not required_nav.issubset(header_links):
                raise RuntimeError(f"{prefix}: missing menu links {required_nav - header_links}")
            footer = responses[prefix].split('<footer', 1)[-1]
            footer_links = {urlparse(link).path for link in parse(footer).links}
            required_footer = {f"{prefix}/information/{audience}" for audience in ("readers", "librarians")}
            if not required_footer.issubset(footer_links):
                raise RuntimeError(f"{prefix}: missing footer links {required_footer - footer_links}")

            masthead = normalized_text(responses[f"{prefix}/about/editorialMasthead"])
            board_title = {
                "ru": "Редакционная коллегия",
                "kk": "Редакциялық алқа",
                "en": "Editorial Board",
            }[locale]
            if board_title not in masthead:
                raise RuntimeError(f"{prefix}: wrong editorial board title")

            details = normalized_text(responses[f"{prefix}/publication-details"])
            if journal["name"][locale] not in details:
                raise RuntimeError(f"{prefix}: wrong publication details")
            # Карточку рисует тема: ISSN из настроек журнала, название на
            # трёх языках, адреса из подвала.
            issn_label = {
                "ru": "ISSN (печатная версия)",
                "kk": "ISSN (баспа нұсқасы)",
                "en": "ISSN (Print)",
            }[locale]
            if bool(journal["printIssn"]) != (issn_label in details):
                raise RuntimeError(f"{prefix}: incorrect Print ISSN row")
            for other in ("ru", "kk", "en"):
                if journal["name"][other] not in details:
                    raise RuntimeError(f"{prefix}: publication details lack the {other} title")
            if journal["printIssn"] and journal["printIssn"] not in details:
                raise RuntimeError(f"{prefix}: missing Print ISSN value")

            # «Цели и тематика» переадресует на «О журнале»: там проверяем
            # тематику серии (название первого раздела), а не текст страницы.
            about_text = normalized_text(responses[f"{prefix}/aims-and-scope"])
            if journal["sections"][0]["title"][locale] not in about_text:
                raise RuntimeError(f"{prefix}/aims-and-scope: redirect does not show the scope")
            # «Проверка оригинальности» переадресует на «Редакционную
            # политику»: там правило о проверке с порогом 70%.
            if "70%" not in normalized_text(responses[f"{prefix}/originality-check"]):
                raise RuntimeError(f"{prefix}/originality-check: redirect does not show the originality rule")
            # «Инструкция для рецензента» переадресует на «Порядок
            # рецензирования»: шаги рецензента теперь там.
            review_title = static_pages["peer-review"]["title"][locale]
            if review_title not in normalized_text(responses[f"{prefix}/reviewer-instructions"]):
                raise RuntimeError(f"{prefix}/reviewer-instructions: redirect does not lead to peer review")
            expected_content = {
                f"{prefix}/{slug}": static_pages[slug]["content"][locale]
                for slug in POLICIES
            }
            expected_content.update({
                f"{prefix}/information/{audience}": source["context"][setting][locale]
                for audience, setting in (
                    ("readers", "readerInformation"),
                    ("librarians", "librarianInformation"),
                )
            })
            expected_content[f"{prefix}/about/privacy"] = source["context"]["privacyStatement"][locale]
            # «Авторам» (about/submissions): порядок подачи и правила.
            for page_path in ("about/submissions", "information/authors", "how-to-submit"):
                if normalized_text(source["context"]["authorGuidelines"][locale])[:80] not in normalized_text(
                    responses[f"{prefix}/{page_path}"]
                ):
                    raise RuntimeError(f"{prefix}/{page_path}: author guidelines not visible")
            expected_content[f"{prefix}/about/submissions"] = source["context"]["authorInformation"][locale]

            for page_path, content in expected_content.items():
                if "localhost" in content or re.search(r"\{[a-z_]+\}", content):
                    raise RuntimeError(f"{page_path}: unresolved content or local link")
                excerpt = normalized_text(content)[:80]
                if excerpt not in normalized_text(responses[page_path]):
                    raise RuntimeError(f"{page_path}: generated content not visible")
                for link in parse(content).links:
                    target = urlparse(link)
                    # Ссылки текста - внутри серии; кроме поиска по всем сериям
                    # на портале («Читателям»).
                    in_context = target.path == prefix or target.path.startswith(prefix + "/")
                    if target.scheme or target.netloc or not (in_context or target.path == f"/index/{locale}/search"):
                        raise RuntimeError(f"{page_path}: out-of-context link {link}")
                    if target.path not in responses:
                        raise RuntimeError(f"{page_path}: unchecked link {link}")
                    if target.fragment and target.fragment not in parse(responses[target.path]).ids:
                        raise RuntimeError(f"{page_path}: missing anchor {link}")
                    authored_links += 1

    print(f"OK: {len(responses)} public URLs, {len(journals)} journals, {len(LOCALES)} languages, {authored_links} content links")


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--base-url", default="http://localhost:8081")
    args = parser.parse_args()
    verify(args.base_url)
