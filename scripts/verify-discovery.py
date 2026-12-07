"""Read-only checks for OAI-PMH, sitemaps and language discovery."""

import argparse
import json
from concurrent.futures import ThreadPoolExecutor, as_completed
from html.parser import HTMLParser
from pathlib import Path
from urllib.error import HTTPError
from urllib.parse import urlparse
from urllib.request import urlopen
from xml.etree import ElementTree as ET


ROOT = Path(__file__).resolve().parent
JOURNALS = [item["path"] for item in json.loads((ROOT / "journals.json").read_text(encoding="utf-8"))["journals"]]
LOCALES = ("ru", "kk", "en")
PAGES = (
    "about", "about/submissions", "about/contact", "about/privacy", "about/editorialMasthead",
    "issue/archive", "search",
    "information/readers", "information/librarians",
    "publication-details", "editorial-policy", "peer-review",
    "publication-ethics",
    "open-access",
)
# «Цели и тематика» и «Проверка оригинальности» переадресуют на «О журнале»
# и «Редакционную политику» (301) и в карту сайта не входят.
SITEMAP = "http://www.sitemaps.org/schemas/sitemap/0.9"
OAI = "http://www.openarchives.org/OAI/2.0/"


def fetch(url):
    try:
        with urlopen(url, timeout=20) as response:
            return response.geturl(), response.read(), response.headers.get_content_type()
    except HTTPError as error:
        raise RuntimeError(f"{url}: HTTP {error.code}") from error


class Links(HTMLParser):
    def __init__(self):
        super().__init__()
        self.alternates = {}
        self.descriptions = []

    def handle_starttag(self, tag, attrs):
        if tag == "link":
            values = dict(attrs)
            if values.get("rel") == "alternate" and values.get("hreflang"):
                self.alternates[values["hreflang"]] = values.get("href")
        elif tag == "meta":
            values = dict(attrs)
            if values.get("name") == "description":
                self.descriptions.append(values.get("content", ""))


def check_oai(base):
    root = ET.fromstring(fetch(f"{base}/index/oai?verb=Identify")[1])
    if root.tag != f"{{{OAI}}}OAI-PMH" or root.find(f"{{{OAI}}}Identify/{{{OAI}}}baseURL") is None:
        raise RuntimeError("Site OAI Identify is invalid")
    sets = ET.fromstring(fetch(f"{base}/index/oai?verb=ListSets")[1])
    set_specs = {node.text for node in sets.findall(f".//{{{OAI}}}setSpec")}
    if not set(JOURNALS).issubset(set_specs) or "vestnik" in set_specs:
        raise RuntimeError(f"Unexpected OAI sets: {set_specs}")
    for code in JOURNALS:
        identify = ET.fromstring(fetch(f"{base}/{code}/oai?verb=Identify")[1])
        endpoint = identify.find(f"{{{OAI}}}Identify/{{{OAI}}}baseURL")
        if endpoint is None or urlparse(endpoint.text).path != f"/{code}/ru/oai":
            raise RuntimeError(f"{code}: incorrect OAI endpoint")
        formats = ET.fromstring(fetch(f"{base}/{code}/oai?verb=ListMetadataFormats")[1])
        prefixes = {node.text for node in formats.findall(f".//{{{OAI}}}metadataPrefix")}
        if "oai_dc" not in prefixes:
            raise RuntimeError(f"{code}: Dublin Core metadata format missing")
        records = ET.fromstring(fetch(f"{base}/{code}/oai?verb=ListIdentifiers&metadataPrefix=oai_dc")[1])
        error = records.find(f"{{{OAI}}}error")
        if error is not None and error.attrib.get("code") != "noRecordsMatch":
            raise RuntimeError(f"{code}: OAI error {error.attrib}")
    return len(set_specs)


def check_sitemaps(base):
    final_url, body, kind = fetch(f"{base}/sitemap.xml")
    index = ET.fromstring(body)
    if kind != "application/xml" or index.tag != f"{{{SITEMAP}}}sitemapindex":
        raise RuntimeError(f"/sitemap.xml does not resolve to the OJS index: {final_url}")
    maps = [node.text for node in index.findall(f"{{{SITEMAP}}}sitemap/{{{SITEMAP}}}loc")]
    expected_maps = {f"{base}/{code}/ru/sitemap" for code in JOURNALS}
    if set(maps) != expected_maps:
        raise RuntimeError(f"Wrong journal maps: {set(maps) ^ expected_maps}")

    all_urls = set()
    for map_url in maps:
        code = urlparse(map_url).path.strip("/").split("/")[0]
        document = ET.fromstring(fetch(map_url)[1])
        urls = [node.text for node in document.findall(f"{{{SITEMAP}}}url/{{{SITEMAP}}}loc")]
        required = {f"{base}/{code}/{locale}" for locale in LOCALES}
        required.update(f"{base}/{code}/{locale}/{page}" for locale in LOCALES for page in PAGES)
        if document.tag != f"{{{SITEMAP}}}urlset" or not required.issubset(urls):
            raise RuntimeError(f"{code}: sitemap missing {required - set(urls)}")
        if len(urls) != len(set(urls)) or any(url.endswith(("/login", "/user/register")) for url in urls):
            raise RuntimeError(f"{code}: duplicate or sign-in URL in sitemap")
        if any(urlparse(url).netloc != urlparse(base).netloc for url in urls):
            raise RuntimeError(f"{code}: sitemap contains an external host")
        all_urls.update(urls)

    with ThreadPoolExecutor(max_workers=8) as pool:
        tasks = {pool.submit(fetch, url): url for url in all_urls}
        for task in as_completed(tasks):
            url = tasks[task]
            final, body, kind = task.result()
            if kind not in ("text/html", "application/pdf") or b"Fatal error" in body or b"Uncaught Exception" in body:
                raise RuntimeError(f"{url}: invalid public page ({final}, {kind})")
    return len(all_urls)


def check_languages(base):
    for code in ["index", *JOURNALS]:
        for locale in LOCALES:
            url = f"{base}/{code}/{locale}"
            _, body, _ = fetch(url)
            parser = Links()
            parser.feed(body.decode("utf-8"))
            if len(parser.descriptions) != 1 or not parser.descriptions[0].strip():
                raise RuntimeError(f"{url}: exactly one nonempty meta description expected")
            for language in LOCALES:
                expected = f"{base}/{code}/{language}"
                if parser.alternates.get(language) != expected:
                    raise RuntimeError(f"{url}: missing hreflang {language} -> {expected}")


def verify(base):
    base = base.rstrip("/")
    _, robots, _ = fetch(f"{base}/robots.txt")
    if b"Disallow: /\n" in robots or b"Disallow: /\r" in robots:
        raise RuntimeError("robots.txt blocks the whole site")
    sets = check_oai(base)
    urls = check_sitemaps(base)
    check_languages(base)
    print(f"OK: {len(JOURNALS)} journals, {sets} OAI sets, {urls} sitemap URLs, 3 language alternates")


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--base-url", default="http://localhost:8081")
    verify(parser.parse_args().base_url)
