"""Тонкий клиент Gemini REST. Любая ошибка (сеть, 429, не-JSON) даёт None, а не исключение."""
import json
import re
import time
from dataclasses import dataclass

import httpx

from app.config import Settings

BASE = "https://generativelanguage.googleapis.com/v1beta"


@dataclass(frozen=True)
class SearchHit:
    url: str
    title: str
    year: int | None = None


class GeminiClient:
    def __init__(self, settings: Settings, transport: httpx.BaseTransport | None = None, sleep=time.sleep):
        self.settings = settings
        self._sleep = sleep
        self._http = httpx.Client(transport=transport, timeout=30)

    @property
    def enabled(self) -> bool:
        return bool(self.settings.gemini_api_key)

    def _post(self, model: str, body: dict) -> dict | None:
        if not self.enabled:
            return None
        url = f"{BASE}/models/{model}:generateContent"
        headers = {"x-goog-api-key": self.settings.gemini_api_key}
        for attempt in range(3):
            try:
                resp = self._http.post(url, json=body, headers=headers)
            except httpx.HTTPError:
                return None
            if resp.status_code == 429 and attempt < 2:
                self._sleep(2 ** attempt)
                continue
            if resp.status_code != 200:
                return None
            try:
                return resp.json()
            except ValueError:
                return None
        return None

    @staticmethod
    def _text(data: dict) -> str:
        try:
            return data["candidates"][0]["content"]["parts"][0]["text"]
        except (KeyError, IndexError, TypeError):
            return ""

    def generate_json(self, model: str, prompt: str, schema: dict) -> dict | None:
        data = self._post(
            model,
            {
                "contents": [{"role": "user", "parts": [{"text": prompt}]}],
                "generationConfig": {"responseMimeType": "application/json", "responseSchema": schema, "temperature": 0},
            },
        )
        if data is None:
            return None
        text = re.sub(r"^```(?:json)?\s*|\s*```$", "", self._text(data).strip())
        try:
            out = json.loads(text)
        except ValueError:
            return None
        return out if isinstance(out, dict) else None

    def search_reference(self, model: str, raw: str) -> SearchHit | None:
        """Ссылка берётся только из метаданных поиска Google, не из текста ответа модели."""
        data = self._post(
            model,
            {
                "contents": [{"role": "user", "parts": [{"text": f"Найди в интернете эту публикацию и укажи её страницу: {raw}"}]}],
                "tools": [{"google_search": {}}],
            },
        )
        if data is None:
            return None
        try:
            chunks = data["candidates"][0]["groundingMetadata"]["groundingChunks"]
        except (KeyError, IndexError, TypeError):
            return None
        for chunk in chunks:
            web = chunk.get("web") or {}
            if web.get("uri"):
                return SearchHit(url=web["uri"], title=web.get("title", ""), year=None)
        return None

    def list_models(self) -> list[str]:
        if not self.enabled:
            return []
        try:
            resp = self._http.get(f"{BASE}/models", headers={"x-goog-api-key": self.settings.gemini_api_key})
            return [m["name"].removeprefix("models/") for m in resp.json().get("models", [])]
        except (httpx.HTTPError, ValueError, KeyError):
            return []
