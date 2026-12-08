"""Черновик письма автору. Секретарь правит и отправляет его сам."""
import re

from app.models import Finding, Locale, RefResult
from app.rules import RuleSet

_HEAD = {
    "ru": "Здравствуйте! По результатам первичной проверки вашей статьи редакция просит исправить следующее:",
    "kk": "Сәлеметсіз бе! Мақалаңызды бастапқы тексеру нәтижесінде редакция мына жайттарды түзетуді сұрайды:",
    "en": "Hello! After the initial check of your article, the editorial office asks you to correct the following:",
}
_MISMATCH = {
    "ru": "Источник №{n}: данные не совпадают с найденной публикацией, проверьте запись.",
    "kk": "№{n} дереккөз: деректер табылған жарияланымға сәйкес келмейді, жазбаны тексеріңіз.",
    "en": "Source No. {n}: the data does not match the publication found, please check the entry.",
}
_IN_ARTICLE = {"ru": "в статье", "kk": "мақалада", "en": "in the article"}
_RANGE = re.compile(r"\s*\(\d+(?:[.,]\d+)?\s*[-–]\s*\d+(?:[.,]\d+)?\)")


def _detail(detail: str, locale: Locale) -> str:
    """Диапазон уже назван в тексте правила; голое число поясняем."""
    detail = _RANGE.sub("", detail).strip()
    if re.fullmatch(r"\d+(?:[.,]\d+)?", detail):
        return f"{_IN_ARTICLE[locale]}: {detail}"
    return detail


_TAIL = {
    "ru": "Срок на исправления - 5 рабочих дней.",
    "kk": "Түзетуге 5 жұмыс күні беріледі.",
    "en": "You have 5 working days to make corrections.",
}


def draft(findings: list[Finding], references: list[RefResult], locale: Locale, ruleset: RuleSet) -> str | None:
    lines: list[str] = []
    for f in findings:
        if f.level == "hint" or not ruleset.has(f.rule_id):
            continue
        rule = ruleset.get(f.rule_id)
        line = ruleset.text(f.rule_id, locale)
        # Детали правил кода нейтральны (числа); свободный текст модели только по-русски.
        if f.detail and (rule.kind == "code" or locale == "ru"):
            detail = _detail(f.detail, locale)
            if detail:
                line += f" ({detail})"
        lines.append(line)
    for r in references:
        if r.status == "mismatch":
            lines.append(_MISMATCH[locale].format(n=r.index))
    if not lines:
        return None
    body = "\n".join(f"{n}. {text}" for n, text in enumerate(lines, start=1))
    return f"{_HEAD[locale]}\n\n{body}\n\n{_TAIL[locale]}"
