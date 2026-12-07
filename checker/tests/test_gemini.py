import json

import httpx

from app.config import Settings
from app.gemini import GeminiClient, SearchHit


def _client(handler, key="k"):
    return GeminiClient(Settings(secret="s", gemini_api_key=key), transport=httpx.MockTransport(handler), sleep=lambda s: None)


def _ok(text, chunks=None):
    cand = {"content": {"parts": [{"text": text}]}}
    if chunks is not None:
        cand["groundingMetadata"] = {"groundingChunks": chunks}
    return httpx.Response(200, json={"candidates": [cand]})


def test_generate_json_parses_and_sends_key_and_schema():
    seen = {}

    def handler(req):
        seen["key"] = req.headers["x-goog-api-key"]
        seen["url"] = str(req.url)
        seen["body"] = json.loads(req.content)
        return _ok('{"a": 1}')

    out = _client(handler).generate_json("gemini-x", "prompt", {"type": "object"})
    assert out == {"a": 1}
    assert seen["key"] == "k" and "gemini-x:generateContent" in seen["url"]
    assert seen["body"]["generationConfig"]["responseMimeType"] == "application/json"


def test_generate_json_strips_code_fence():
    assert _client(lambda r: _ok('```json\n{"a": 2}\n```')).generate_json("m", "p", {}) == {"a": 2}


def test_non_json_returns_none():
    assert _client(lambda r: _ok("не json")).generate_json("m", "p", {}) is None


def test_429_retried_then_none_without_raising():
    calls = []

    def handler(req):
        calls.append(1)
        return httpx.Response(429, json={"error": "rate"})

    assert _client(handler).generate_json("m", "p", {}) is None
    assert len(calls) == 3  # первая попытка и два повтора


def test_429_then_success():
    state = {"n": 0}

    def handler(req):
        state["n"] += 1
        return httpx.Response(429) if state["n"] == 1 else _ok('{"ok": true}')

    assert _client(handler).generate_json("m", "p", {}) == {"ok": True}


def test_network_error_returns_none():
    def handler(req):
        raise httpx.ConnectError("down")

    assert _client(handler).generate_json("m", "p", {}) is None


def test_no_key_means_no_request():
    def handler(req):
        raise AssertionError("must not be called")

    assert _client(handler, key="").generate_json("m", "p", {}) is None


def test_search_reference_takes_url_only_from_grounding():
    chunks = [{"web": {"uri": "https://example.org/paper", "title": "example.org"}}]
    hit = _client(lambda r: _ok("Статья найдена: https://fake.example/xyz", chunks)).search_reference("m", "Smith 2020")
    assert hit == SearchHit(url="https://example.org/paper", title="example.org", year=None)


def test_search_reference_without_grounding_is_none():
    assert _client(lambda r: _ok("Нашёл https://fake.example/xyz")).search_reference("m", "Smith 2020") is None


def test_search_reference_sends_google_search_tool():
    seen = {}

    def handler(req):
        seen["body"] = json.loads(req.content)
        return _ok("x", [])

    _client(handler).search_reference("m", "Smith 2020")
    assert {"google_search": {}} in seen["body"]["tools"]


def test_list_models():
    def handler(req):
        return httpx.Response(200, json={"models": [{"name": "models/gemini-a"}, {"name": "models/gemini-b"}]})

    assert _client(handler).list_models() == ["gemini-a", "gemini-b"]
