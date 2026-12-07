import json

import httpx

from app.config import Settings
from app.gemini import GeminiClient
from app.refs_lookup import lookup, lookup_all
from app.refs_parse import RefItem

PAGE = "<html><head><title>Machine learning in schools | Journal of Education</title></head><body><p>Smith 2020</p></body></html>"


def item(index=1, raw="Smith J. (2020). Machine learning in schools. Journal of Education.", doi=None, year=2020, title="Machine learning in schools"):
    return RefItem(index=index, raw=raw, doi=doi, year=year, title_guess=title)


def http(handler):
    return httpx.Client(transport=httpx.MockTransport(handler))


def gem(handler, key="k"):
    return GeminiClient(Settings(secret="s", gemini_api_key=key), transport=httpx.MockTransport(handler), sleep=lambda s: None)


def gem_hit(url="https://example.org/paper"):
    def handler(req):
        return httpx.Response(200, json={"candidates": [{"content": {"parts": [{"text": "ok"}]}, "groundingMetadata": {"groundingChunks": [{"web": {"uri": url, "title": "example.org"}}]}}]})

    return gem(handler)


def never(_req):
    raise AssertionError("must not be called")


def crossref(title, year):
    return httpx.Response(200, json={"message": {"title": [title], "issued": {"date-parts": [[year]]}}})


def test_doi_found_in_crossref():
    def h(req):
        assert "api.crossref.org/works/10.1000%2Fxyz" in str(req.url) or "api.crossref.org/works/10.1000/xyz" in str(req.url)
        return crossref("Machine learning in schools", 2020)

    r = lookup(item(doi="10.1000/xyz"), http(h), gem(never))
    assert r.status == "found" and r.url == "https://doi.org/10.1000/xyz"


def test_doi_points_to_other_work_is_mismatch():
    r = lookup(item(doi="10.1000/xyz"), http(lambda req: crossref("Quantum chromodynamics lattice methods", 2020)), gem(never))
    assert r.status == "mismatch" and r.issues


def test_no_doi_falls_to_openalex_by_title():
    def h(req):
        assert "api.openalex.org" in str(req.url)
        return httpx.Response(200, json={"results": [{"title": "Machine learning in schools", "publication_year": 2020, "doi": "https://doi.org/10.1/a", "id": "https://openalex.org/W1"}]})

    r = lookup(item(), http(h), gem(never))
    assert r.status == "found" and r.url == "https://doi.org/10.1/a"


def test_falls_to_gemini_only_when_bases_empty():
    def h(req):
        host = req.url.host
        if host == "api.openalex.org":
            return httpx.Response(200, json={"results": []})
        assert host == "example.org"
        return httpx.Response(200, text=PAGE)

    r = lookup(item(), http(h), gem_hit())
    assert r.status == "found" and r.url == "https://example.org/paper"


def test_gemini_hit_without_grounding_url_is_unverified():
    def h(req):
        return httpx.Response(200, json={"results": []})

    g = gem(lambda req: httpx.Response(200, json={"candidates": [{"content": {"parts": [{"text": "нашёл https://fake/x"}]}}]}))
    r = lookup(item(), http(h), g)
    assert r.status == "unverified" and r.url is None


def test_gemini_title_mismatch_is_unverified():
    def h(req):
        if req.url.host == "api.openalex.org":
            return httpx.Response(200, json={"results": []})
        return httpx.Response(200, text="<html><title>Cooking pasta at home</title><body>nothing</body></html>")

    r = lookup(item(), http(h), gem_hit())
    assert r.status == "unverified" and r.url is None


def test_gemini_429_and_non_json_do_not_raise():
    def h(req):
        return httpx.Response(200, json={"results": []})

    g = gem(lambda req: httpx.Response(429))
    assert lookup(item(), http(h), g).status == "unverified"


def test_no_gemini_key_skips_gemini_step():
    r = lookup(item(), http(lambda req: httpx.Response(200, json={"results": []})), gem(never, key=""))
    assert r.status == "unverified"


def test_crossref_404_continues_to_openalex():
    def h(req):
        if req.url.host == "api.crossref.org":
            return httpx.Response(404)
        return httpx.Response(200, json={"results": [{"title": "Machine learning in schools", "publication_year": 2021, "doi": None, "id": "https://openalex.org/W9"}]})

    r = lookup(item(doi="10.1000/none"), http(h), gem(never))
    assert r.status == "found" and r.url == "https://openalex.org/W9"


def test_network_error_in_base_does_not_raise():
    def h(req):
        raise httpx.ConnectError("down")

    assert lookup(item(), http(h), gem(never, key="")).status == "unverified"


def test_gemini_call_limit_marks_rest_unverified():
    def h(req):
        if req.url.host == "api.openalex.org":
            return httpx.Response(200, json={"results": []})
        return httpx.Response(200, text=PAGE)

    items = [item(index=i) for i in range(1, 5)]
    res = lookup_all(items, http(h), gem_hit(), max_gemini_calls=2)
    assert [r.status for r in res] == ["found", "found", "unverified", "unverified"]
    assert "limit" in " ".join(res[3].issues).lower()


def test_found_always_has_url():
    def h(req):
        if req.url.host == "api.openalex.org":
            return httpx.Response(200, json={"results": []})
        return httpx.Response(200, text=PAGE)

    for r in lookup_all([item(index=i) for i in range(1, 4)], http(h), gem_hit()):
        assert r.status != "found" or r.url
