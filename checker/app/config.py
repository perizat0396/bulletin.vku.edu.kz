"""Настройки из окружения. Ключ Gemini живёт только здесь."""
import os
import tempfile
from pathlib import Path

from pydantic import BaseModel, Field


def _default_work_dir() -> Path:
    return Path(tempfile.gettempdir()) / "checker-work"


class Settings(BaseModel):
    secret: str = ""
    gemini_api_key: str = ""
    model_light: str = "gemini-3.5-flash-lite"
    model_light_alt: str = "gemini-3.1-flash-lite"
    model_main: str = "gemini-3.8-flash"
    job_ttl_seconds: int = 900
    max_runtime_seconds: int = 240
    work_dir: Path = Field(default_factory=_default_work_dir)

    @classmethod
    def from_env(cls) -> "Settings":
        env = os.environ
        return cls(
            secret=env.get("CHECKER_SECRET", ""),
            gemini_api_key=env.get("GEMINI_API_KEY", ""),
            model_light=env.get("MODEL_LIGHT", "gemini-3.5-flash-lite"),
            model_light_alt=env.get("MODEL_LIGHT_ALT", "gemini-3.1-flash-lite"),
            model_main=env.get("MODEL_MAIN", "gemini-3.8-flash"),
            job_ttl_seconds=int(env.get("JOB_TTL_SECONDS", "900")),
            max_runtime_seconds=int(env.get("MAX_RUNTIME_SECONDS", "240")),
        )
