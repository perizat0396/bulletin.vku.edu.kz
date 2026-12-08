"""Конвейер проверки одной статьи: разбор, правила, обезличивание, модель, источники, вердикт."""
import time
from pathlib import Path

import httpx

from app import checks_code, feedback, refs_lookup, refs_parse, semantic
from app.anonymize import anonymize
from app.config import Settings
from app.docx_parse import DocxError, parse
from app.gemini import GeminiClient
from app.models import CheckRequestMeta, Finding, RefResult, Report
from app.rules import RuleSet

MAX_REFERENCES = 40
_ORDER = {"critical": 0, "warning": 1, "hint": 2}


def _human(rules: RuleSet, meta: CheckRequestMeta, reason: str, findings: list[Finding] | None = None,
           refs: list[RefResult] | None = None) -> Report:
    """Неполная проверка. Если уже найденного хватает для доработки, вердикт - доработка
    и черновик письма есть; иначе статью смотрит человек."""
    findings = findings or []
    refs = refs or []
    return Report(
        rules_version=rules.version, verdict=_verdict(findings, False), complete=False, reason=reason,
        findings=findings, references=refs, feedback_locale=meta.locale,
        feedback_draft=feedback.draft(findings, refs, meta.locale, rules),
    )


def _verdict(findings: list[Finding], complete: bool) -> str:
    critical = any(f.level == "critical" for f in findings)
    warnings = sum(1 for f in findings if f.level == "warning")
    if critical or warnings >= 3:
        return "rework"
    return "ready" if complete else "human"


def run(path: Path, meta: CheckRequestMeta, settings: Settings, ruleset: RuleSet, gemini: GeminiClient, http: httpx.Client) -> Report:
    deadline = time.monotonic() + settings.max_runtime_seconds

    def out_of_time() -> bool:
        return time.monotonic() >= deadline

    try:
        doc = parse(path)
    except DocxError as exc:
        rule = ruleset.get("file.format")
        finding = Finding(rule_id="file.format", level="critical", message=rule.text["ru"], detail=exc.reason)
        return _human(ruleset, meta, f"docx:{exc.reason}", _with_sources([finding], ruleset))

    findings = checks_code.run(doc, ruleset, meta)
    section = refs_parse.extract(doc)
    findings += refs_parse.check(section, ruleset)

    if out_of_time():
        return _human(ruleset, meta, "timeout", _with_sources(_sorted(findings), ruleset))

    text = anonymize(doc, meta.redact_terms)
    if text is None:
        # Блок авторов не найден уверенно: в облако ничего не уходит, поиск источников только в открытых базах.
        offline = GeminiClient(settings.model_copy(update={"gemini_api_key": ""}))
        refs = [refs_lookup.lookup(i, http, offline) for i in (section.items[:MAX_REFERENCES] if section else [])]
        findings += _mismatches(refs, ruleset)
        return _human(ruleset, meta, "no_author_block", _with_sources(_sorted(findings), ruleset), refs)

    complete = True
    refs: list[RefResult] = []
    budget = [20]
    for item in (section.items[:MAX_REFERENCES] if section else []):
        if out_of_time():
            complete = False
            refs.append(RefResult(index=item.index, raw=item.raw, status="unverified", issues=["время проверки истекло"]))
            continue
        refs.append(refs_lookup.lookup(item, http, gemini, budget=budget))
    findings += _mismatches(refs, ruleset)

    language = meta.locale
    if out_of_time():
        complete = False
        reason = "timeout"
    else:
        sem = semantic.run(text, ruleset, meta, gemini)
        findings += sem.findings
        complete = complete and sem.complete
        if sem.complete and sem.language in ("ru", "kk", "en"):
            language = sem.language
        reason = None
    if not complete and reason is None:
        reason = "incomplete"

    findings = _with_sources(_sorted(findings), ruleset)
    return Report(
        rules_version=ruleset.version,
        verdict=_verdict(findings, complete),
        complete=complete,
        findings=findings,
        references=refs,
        feedback_draft=feedback.draft(findings, refs, language, ruleset),
        feedback_locale=language,
        reason=reason,
    )


def _mismatches(refs: list[RefResult], ruleset: RuleSet) -> list[Finding]:
    rule = ruleset.get("refs.mismatch")
    bad = [str(r.index) for r in refs if r.status == "mismatch"]
    if not bad:
        return []
    return [Finding(rule_id="refs.mismatch", level=rule.level, message=rule.text["ru"], detail=", ".join(bad))]


def _sorted(findings: list[Finding], ruleset: RuleSet | None = None) -> list[Finding]:
    return sorted(findings, key=lambda f: _ORDER[f.level])


def _with_sources(findings: list[Finding], ruleset: RuleSet) -> list[Finding]:
    for f in findings:
        if f.source is None and ruleset.has(f.rule_id):
            f.source = ruleset.get(f.rule_id).source
    return findings
