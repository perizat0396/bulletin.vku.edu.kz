"""Загрузка перечня правил журнала из rules/vestnik-rules.yml."""
from dataclasses import dataclass
from pathlib import Path

import yaml

DEFAULT_PATH = Path(__file__).resolve().parent.parent / "rules" / "vestnik-rules.yml"


@dataclass(frozen=True)
class Rule:
    id: str
    kind: str  # "code" | "llm"
    level: str  # "critical" | "warning" | "hint"
    text: dict
    source: str


@dataclass(frozen=True)
class RuleSet:
    version: str
    rules: dict

    def get(self, rule_id: str) -> Rule:
        return self.rules[rule_id]

    def has(self, rule_id: str) -> bool:
        return rule_id in self.rules

    def text(self, rule_id: str, locale: str = "ru") -> str:
        r = self.rules[rule_id]
        return r.text.get(locale) or r.text["ru"]

    def llm_rules(self) -> list:
        return [r for r in self.rules.values() if r.kind == "llm"]


def load(path: Path | None = None) -> RuleSet:
    data = yaml.safe_load((path or DEFAULT_PATH).read_text(encoding="utf-8"))
    rules = {}
    for item in data["rules"]:
        r = Rule(item["id"], item["kind"], item["level"], item["text"], item["source"])
        if r.id in rules:
            raise ValueError(f"duplicate rule id {r.id}")
        if r.kind not in ("code", "llm") or r.level not in ("critical", "warning", "hint"):
            raise ValueError(f"bad rule {r.id}")
        if set(r.text) != {"ru", "kk", "en"}:
            raise ValueError(f"rule {r.id} needs ru, kk and en text")
        rules[r.id] = r
    return RuleSet(version=str(data["version"]), rules=rules)
