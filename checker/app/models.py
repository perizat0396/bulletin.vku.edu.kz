"""Общие типы: замечание, результат по источнику, отчёт, метаданные запроса."""
from typing import Literal

from pydantic import BaseModel, Field

Level = Literal["critical", "warning", "hint"]
Locale = Literal["ru", "kk", "en"]
Verdict = Literal["ready", "rework", "human"]


class Finding(BaseModel):
    rule_id: str
    level: Level
    message: str
    location: str | None = None
    detail: str | None = None
    source: str | None = None
    fix: str | None = None


class RefResult(BaseModel):
    index: int
    raw: str
    status: Literal["found", "unverified", "mismatch"]
    url: str | None = None
    issues: list[str] = Field(default_factory=list)


class Report(BaseModel):
    rules_version: str
    verdict: Verdict
    complete: bool
    findings: list[Finding] = Field(default_factory=list)
    references: list[RefResult] = Field(default_factory=list)
    feedback_draft: str | None = None
    feedback_locale: Locale = "ru"
    reason: str | None = None


class CheckRequestMeta(BaseModel):
    section: str = ""
    locale: Locale = "ru"
    redact_terms: list[str] = Field(default_factory=list)
