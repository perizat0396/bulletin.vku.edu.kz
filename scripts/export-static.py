"""Статическая копия публичных страниц сайта для GitHub Pages.

Обходит запущенный локальный сайт (по умолчанию http://localhost:8081), сохраняет
страницы, стили, скрипты, картинки и шрифты в папку и переписывает ссылки на
относительные, чтобы копия работала из любой подпапки (например
https://<user>.github.io/<repo>/).

Вход, регистрация, поиск, отправка статьи и кабинет в копии не работают: такие
ссылки ведут на страницу unavailable.html.

    python scripts/export-static.py OUT_DIR [--origin http://localhost:8081]
"""
import argparse
import html
import os
import posixpath
import re
import shutil
import socket
import sys
import urllib.error
import urllib.request
from concurrent.futures import ThreadPoolExecutor
from urllib.parse import parse_qs, unquote, urljoin, urlsplit

LOCALES = ("kk", "ru", "en")
START = ["/index.php/index/kk", "/index.php/index/ru", "/index.php/index/en"]
# Страницы, которым нужен сервер: в копии их нет.
DYNAMIC = re.compile(
    r"/(login|logout|user|search|submission|submissions/new|notification|payment|lostPassword|"
    r"register|oai|gateway|management|workflow|dashboard|stats|precheck|originality|specialist|"
    r"reviewerApplications|reviewer|author|editor|manageIssues|decision|api)(/|$)"
)
ATTR = re.compile(r'(\s(?:href|src|data-src|poster|action)=)(["\'])(.*?)\2', re.S)
SRCSET = re.compile(r'(\ssrcset=)(["\'])(.*?)\2', re.S)
CSS_URL = re.compile(r'url\(\s*(["\']?)([^"\')]+)\1\s*\)')
CSS_IMPORT = re.compile(r'@import\s+(["\'])([^"\']+)\1')
MAX_PAGES = 4000
SHORT_PAGE = re.compile(r"^/(?!index\.php/)[A-Za-z0-9_-]+/(?:kk|ru|en)(?:/|$)")

# На Windows localhost сначала пробуется по IPv6 (::1), и каждый запрос ждёт ~20 с.
_getaddrinfo = socket.getaddrinfo


def _ipv4_first(host, *args, **kwargs):
    if host == "localhost":
        return _getaddrinfo("127.0.0.1", *args, **kwargs)
    return _getaddrinfo(host, *args, **kwargs)


socket.getaddrinfo = _ipv4_first


class Exporter:
    def __init__(self, origin: str, out: str):
        self.origin = origin.rstrip("/")
        self.host = urlsplit(self.origin).netloc
        self.out = out
        self.pages: dict[str, str] = {}      # нормализованный URL -> html
        self.alias: dict[str, str] = {}      # запрошенный URL -> итоговый
        self.assets: dict[str, str] = {}     # URL -> путь в копии
        self.missing: set[str] = set()

    # ------------------------------------------------------------ адреса
    def norm(self, url: str, base: str) -> str | None:
        url = html.unescape(url.strip())
        if not url or url.startswith(("#", "mailto:", "tel:", "javascript:", "data:")):
            return None
        absu = urljoin(base, url)
        p = urlsplit(absu)
        if p.netloc and p.netloc != self.host:
            return None
        # Адрес без index.php (/el/ru/about) - та же страница, что /index.php/el/ru/about.
        if SHORT_PAGE.match(p.path):
            p = p._replace(path="/index.php" + p.path)
        return p._replace(fragment="").geturl()

    def is_page(self, url: str) -> bool:
        p = urlsplit(url)
        return p.path.startswith("/index.php") and "$$$call$$$" not in p.path

    def locale_target(self, url: str) -> str | None:
        """user/setLocale/xx?source=... -> та же страница на языке xx."""
        p = urlsplit(url)
        m = re.search(r"/user/setLocale/([a-z]{2})", p.path)
        if not m:
            return None
        src = parse_qs(p.query).get("source", [""])[0]
        sp = urlsplit(urljoin(self.origin + "/", unquote(src)))
        seg = sp.path.split("/")
        if len(seg) > 3 and seg[3] in LOCALES:
            seg[3] = m.group(1)
        elif len(seg) > 2:
            seg.insert(3, m.group(1))
        return f"{self.origin}{'/'.join(seg)}"

    def page_key(self, url: str) -> str:
        p = urlsplit(url)
        return f"{self.origin}{p.path.rstrip('/') or '/'}"

    def page_file(self, key: str) -> str:
        path = urlsplit(key).path
        path = re.sub(r"^/index\.php/?", "", path).strip("/")
        return posixpath.join(path, "index.html") if path else "index.html"

    def asset_file(self, url: str) -> str:
        p = urlsplit(url)
        if "$$$call$$$" in p.path and p.path.endswith("/css"):
            ctx = p.path.split("/")[2]
            name = parse_qs(p.query).get("name", ["style"])[0]
            return f"assets/css/{ctx}-{name}.css"
        path = unquote(p.path).lstrip("/")
        if "$$$call$$$" in path or not posixpath.splitext(path)[1]:
            safe = re.sub(r"[^A-Za-z0-9._-]+", "_", path + ("_" + p.query if p.query else ""))
            return f"assets/other/{safe}"
        return path

    # ------------------------------------------------------------ загрузка
    def fetch(self, url: str):
        req = urllib.request.Request(url, headers={"User-Agent": "vestnik-static-export"})
        try:
            with urllib.request.urlopen(req, timeout=60) as r:
                return r.geturl(), r.headers.get_content_type(), r.read()
        except urllib.error.HTTPError as e:
            return url, None, e.code
        except Exception as e:  # noqa: BLE001 - отчёт в конце
            return url, None, str(e)

    def links(self, text: str, base: str) -> list[str]:
        found = [m.group(3) for m in ATTR.finditer(text)]
        for m in SRCSET.finditer(text):
            found += [part.strip().split(" ")[0] for part in m.group(3).split(",")]
        found += [m.group(2) for m in CSS_URL.finditer(text)]
        return found

    def crawl(self):
        queue = [self.origin + s for s in START]
        seen = set(queue)
        assets_todo: set[str] = set()
        with ThreadPoolExecutor(8) as pool:
            while queue and len(self.pages) < MAX_PAGES:
                batch, queue = queue[:32], queue[32:]
                for req, (final, ctype, body) in zip(batch, pool.map(self.fetch, batch)):
                    if ctype is None:
                        self.missing.add(req)
                        continue
                    final_key = self.page_key(final)
                    if not self.is_page(final) or ctype != "text/html":
                        # Ссылка вела на файл (например, PDF статьи).
                        self.alias[self.page_key(req)] = final
                        self._store_asset(final, body)
                        continue
                    self.alias[self.page_key(req)] = final_key
                    if final_key in self.pages:
                        continue
                    text = body.decode("utf-8", "replace")
                    self.pages[final_key] = text
                    for raw in self.links(text, final):
                        u = self.norm(raw, final)
                        if not u:
                            continue
                        loc = self.locale_target(u)
                        if loc:
                            u = loc
                        if self.is_page(u):
                            if DYNAMIC.search(urlsplit(u).path):
                                continue
                            k = self.page_key(u)
                            if k not in seen:
                                seen.add(k)
                                queue.append(k)
                        else:
                            assets_todo.add(u)
                print(f"  страниц: {len(self.pages)}, в очереди: {len(queue)}; {batch[-1]}", file=sys.stderr, flush=True)
            self._fetch_assets(pool, assets_todo)

    def _store_asset(self, url: str, body: bytes):
        rel = self.asset_file(url)
        self.assets[url] = rel
        dest = os.path.join(self.out, rel)
        os.makedirs(os.path.dirname(dest), exist_ok=True)
        with open(dest, "wb") as f:
            f.write(body)

    def _fetch_assets(self, pool, todo: set[str]):
        done: set[str] = set()
        css: list[str] = []
        while todo:
            batch = sorted(todo - done)
            done |= set(batch)
            todo = set()
            for url, (final, ctype, body) in zip(batch, pool.map(self.fetch, batch)):
                if ctype is None:
                    self.missing.add(url)
                    continue
                self._store_asset(url, body)
                if ctype == "text/css" or self.assets[url].endswith(".css"):
                    css.append(url)
                    text = body.decode("utf-8", "replace").replace("\\/", "/")
                    for m in list(CSS_URL.finditer(text)) + list(CSS_IMPORT.finditer(text)):
                        u = self.norm(m.group(2), url)
                        if u and u not in done:
                            todo.add(u)
        for url in css:
            self._rewrite_css(url)

    # ------------------------------------------------------------ ссылки
    def rel(self, target: str, from_file: str) -> str:
        r = posixpath.relpath(target, posixpath.dirname(from_file) or ".")
        return r

    def target_for(self, raw: str, base: str, from_file: str) -> str | None:
        u = self.norm(raw, base)
        if not u:
            return None
        frag = urlsplit(html.unescape(raw)).fragment
        loc = self.locale_target(u)
        if loc:
            u = loc
        if self.is_page(u):
            k = self.alias.get(self.page_key(u), self.page_key(u))
            if k in self.pages:
                d = posixpath.dirname(self.page_file(k))
                r = self.rel(d or ".", from_file)
                r = "./" if r == "." else r + "/"
                return r + (f"#{frag}" if frag else "")
            if k in self.assets:
                return self.rel(self.assets[k], from_file)
            return self.rel("unavailable.html", from_file)
        if u in self.assets:
            return self.rel(self.assets[u], from_file) + (f"#{frag}" if frag else "")
        return None

    def _rewrite_css(self, url: str):
        rel = self.assets[url]
        path = os.path.join(self.out, rel)
        text = open(path, encoding="utf-8", errors="replace").read().replace("\\/", "/")

        def sub(m):
            t = self.target_for(m.group(2), url, rel)
            return m.group(0).replace(m.group(2), t) if t else m.group(0)

        text = CSS_URL.sub(sub, text)
        text = CSS_IMPORT.sub(sub, text)
        open(path, "w", encoding="utf-8").write(text)

    def write_pages(self):
        for key, text in self.pages.items():
            rel = self.page_file(key)

            def attr(m, key=key, rel=rel):
                t = self.target_for(m.group(3), key, rel)
                return f"{m.group(1)}{m.group(2)}{html.escape(t, quote=True)}{m.group(2)}" if t else m.group(0)

            def srcset(m, key=key, rel=rel):
                parts = []
                for part in m.group(3).split(","):
                    bits = part.strip().split(" ", 1)
                    t = self.target_for(bits[0], key, rel) or bits[0]
                    parts.append(" ".join([t] + bits[1:]))
                return f"{m.group(1)}{m.group(2)}{', '.join(parts)}{m.group(2)}"

            def style_url(m, key=key, rel=rel):
                t = self.target_for(m.group(2), key, rel)
                return f"url({m.group(1)}{t}{m.group(1)})" if t else m.group(0)

            text = ATTR.sub(attr, text)
            text = SRCSET.sub(srcset, text)
            text = CSS_URL.sub(style_url, text)
            # Остатки адреса сервера во встроенных скриптах: на корень копии.
            root = self.rel(".", rel)
            root = "./" if root == "." else root + "/"
            text = text.replace(self.origin + "/", root).replace(self.origin.replace("/", "\\/") + "\\/", root)
            dest = os.path.join(self.out, rel)
            os.makedirs(os.path.dirname(dest) or self.out, exist_ok=True)
            with open(dest, "w", encoding="utf-8") as f:
                f.write(text)

    def write_extras(self):
        first = self.alias.get(self.page_key(self.origin + START[0]))
        start = posixpath.dirname(self.page_file(first)) + "/" if first in self.pages else "index/kk/"
        if not os.path.exists(os.path.join(self.out, "index.html")):
            with open(os.path.join(self.out, "index.html"), "w", encoding="utf-8") as f:
                f.write(
                    '<!DOCTYPE html><html lang="kk"><head><meta charset="utf-8">'
                    f'<meta http-equiv="refresh" content="0; url={start}">'
                    "<title>Вестник ВКУ имени С. Аманжолова</title></head>"
                    f'<body><a href="{start}">Вестник ВКУ имени С. Аманжолова</a></body></html>'
                )
        with open(os.path.join(self.out, "unavailable.html"), "w", encoding="utf-8") as f:
            f.write(UNAVAILABLE.replace("{start}", start))
        # GitHub Pages не трогает папки с подчёркиванием и не собирает Jekyll.
        open(os.path.join(self.out, ".nojekyll"), "w").close()
        with open(os.path.join(self.out, "404.html"), "w", encoding="utf-8") as f:
            # 404 показывается на любой глубине: корень копии - первая папка адреса (имя репозитория).
            f.write(UNAVAILABLE.replace('href="{start}"', 'href="/" onclick="location.href=\'/\'+(location.pathname.split(\'/\')[1]||\'\')+\'/\';return false"'))


UNAVAILABLE = """<!DOCTYPE html>
<html lang="ru"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Недоступно в демо-копии</title>
<style>
body{font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;margin:0;min-height:100vh;display:grid;place-items:center;background:#f4f5fa;color:#1d2140}
main{max-width:34rem;margin:1.5rem;padding:2rem;background:#fff;border:1px solid #dfe1ec;border-radius:12px}
h1{font-size:1.25rem;margin:0 0 1rem} p{line-height:1.55;margin:0 0 .75rem}
a{color:#2a2f6b;font-weight:600}
</style></head>
<body><main>
<h1>Бұл бет демо-көшірмеде жұмыс істемейді</h1>
<p>Кіру, тіркелу, іздеу және мақала жіберу тек журналдың толық сайтында қолжетімді.</p>
<h1>Эта страница недоступна в демо-копии</h1>
<p>Вход, регистрация, поиск и отправка статьи работают только на полной версии сайта журнала.</p>
<h1>Not available in this demo copy</h1>
<p>Login, registration, search and article submission work only on the full journal site.</p>
<p><a href="{start}">← Басты бет / Главная / Home</a></p>
</main></body></html>
"""


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("out")
    ap.add_argument("--origin", default="http://localhost:8081")
    a = ap.parse_args()
    if os.path.exists(a.out):
        shutil.rmtree(a.out)
    os.makedirs(a.out)
    ex = Exporter(a.origin, a.out)
    ex.crawl()
    ex.write_pages()
    ex.write_extras()
    print(f"страниц: {len(ex.pages)}, файлов: {len(ex.assets)}, не загрузилось: {len(ex.missing)}")
    for u in sorted(ex.missing)[:30]:
        print("  нет:", u)


if __name__ == "__main__":
    main()
