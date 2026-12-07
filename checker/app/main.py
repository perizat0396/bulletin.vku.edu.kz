"""HTTP API проверки статей. Ничего не хранит дольше времени жизни задания."""
import hmac
import json
import time
import uuid
from pathlib import Path

from fastapi import BackgroundTasks, FastAPI, File, Form, Header, HTTPException, UploadFile

from app.config import Settings
from app.models import CheckRequestMeta, Report


def run_pipeline(path: Path, meta: CheckRequestMeta) -> Report:
    """Заглушка; настоящий конвейер подключается в app.pipeline (Task 8)."""
    return Report(
        rules_version="0",
        verdict="human",
        complete=False,
        reason="pipeline_not_ready",
        feedback_locale=meta.locale,
    )


def create_app(settings: Settings | None = None) -> FastAPI:
    settings = settings or Settings.from_env()
    app = FastAPI(title="vestnik-checker")
    jobs: dict[str, dict] = {}

    def authorize(secret: str | None) -> None:
        if not settings.secret or not secret or not hmac.compare_digest(secret, settings.secret):
            raise HTTPException(status_code=401, detail="unauthorized")

    def sweep() -> None:
        now = time.time()
        for key in [k for k, v in jobs.items() if v["expires"] < now]:
            jobs.pop(key, None)

    def work(check_id: str, path: Path, meta: CheckRequestMeta) -> None:
        jobs[check_id]["state"] = "running"
        try:
            jobs[check_id]["report"] = run_pipeline(path, meta).model_dump()
            jobs[check_id]["state"] = "done"
        except Exception:  # текст статьи в журнал не пишем, только факт сбоя
            jobs[check_id]["state"] = "failed"
        finally:
            path.unlink(missing_ok=True)

    @app.get("/health")
    def health() -> dict:
        return {"ok": True}

    @app.post("/checks", status_code=202)
    async def create_check(
        background: BackgroundTasks,
        file: UploadFile = File(...),
        meta: str = Form("{}"),
        x_checker_secret: str | None = Header(default=None),
    ) -> dict:
        authorize(x_checker_secret)
        sweep()
        try:
            parsed = CheckRequestMeta(**json.loads(meta))
        except (ValueError, TypeError) as exc:
            raise HTTPException(status_code=422, detail="bad meta") from exc
        settings.work_dir.mkdir(parents=True, exist_ok=True)
        check_id = uuid.uuid4().hex
        path = settings.work_dir / f"{check_id}.upload"
        path.write_bytes(await file.read())
        jobs[check_id] = {"state": "queued", "report": None, "expires": time.time() + settings.job_ttl_seconds}
        background.add_task(work, check_id, path, parsed)
        return {"id": check_id}

    @app.get("/checks/{check_id}")
    def get_check(check_id: str, x_checker_secret: str | None = Header(default=None)) -> dict:
        authorize(x_checker_secret)
        job = jobs.get(check_id)
        if job is None:
            raise HTTPException(status_code=404, detail="not found")
        return {"state": job["state"], "report": job["report"]}

    return app




def get_app() -> FastAPI:
    return create_app()
