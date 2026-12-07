import io
import json
import time

import pytest
from docx import Document
from fastapi.testclient import TestClient

from app.config import Settings
from app.main import create_app

SECRET = "test-secret"


def _docx_bytes() -> bytes:
    buf = io.BytesIO()
    doc = Document()
    doc.add_paragraph("Тест")
    doc.save(buf)
    return buf.getvalue()


@pytest.fixture
def client(tmp_path):
    settings = Settings(secret=SECRET, work_dir=tmp_path)
    return TestClient(create_app(settings)), tmp_path


def _post(client):
    meta = {"section": "TFM1", "locale": "ru", "redact_terms": []}
    return client.post(
        "/checks",
        headers={"X-Checker-Secret": SECRET},
        files={"file": ("a.docx", _docx_bytes())},
        data={"meta": json.dumps(meta)},
    )


def test_health_ok(client):
    c, _ = client
    assert c.get("/health").json() == {"ok": True}


def test_post_checks_requires_secret(client):
    c, _ = client
    r = c.post("/checks", files={"file": ("a.docx", b"x")}, data={"meta": "{}"})
    assert r.status_code == 401


def test_get_requires_secret(client):
    c, _ = client
    assert c.get("/checks/abc").status_code == 401


def test_post_then_get_returns_done_report(client):
    c, _ = client
    r = _post(c)
    assert r.status_code == 202
    check_id = r.json()["id"]
    for _ in range(50):
        body = c.get(f"/checks/{check_id}", headers={"X-Checker-Secret": SECRET}).json()
        if body["state"] in ("done", "failed"):
            break
        time.sleep(0.05)
    assert body["state"] == "done"
    assert body["report"]["verdict"] in ("ready", "rework", "human")


def test_unknown_id_is_404(client):
    c, _ = client
    assert c.get("/checks/nope", headers={"X-Checker-Secret": SECRET}).status_code == 404


def test_uploaded_file_deleted_after_done(client):
    c, tmp = client
    check_id = _post(c).json()["id"]
    for _ in range(50):
        if c.get(f"/checks/{check_id}", headers={"X-Checker-Secret": SECRET}).json()["state"] == "done":
            break
        time.sleep(0.05)
    assert list(tmp.iterdir()) == []
