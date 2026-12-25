from __future__ import annotations

from collections import defaultdict
from collections.abc import Mapping
import math
import re
from typing import Any


PATH_LABELS = {
    "Digestion": "В желудке",
    "Bloodstream": "В крови",
    "Respiration": "При вдыхании",
    "Drink": "Как напиток",
    "Food": "Как еда",
    "Alcohol": "Как алкоголь",
    "Medicine": "Как лекарство",
    "Poison": "Как яд",
    "Narcotic": "Как наркотик",
    "Gas": "Как газ",
    "Metabolites": "Метаболиты",
    "Cryogenic": "Криогенный обмен",
}
DAMAGE_LABELS = {
    "Blunt": "тупой урон", "Slash": "режущий урон", "Piercing": "колющий урон",
    "Brute": "физический урон", "Burn": "ожоги", "Heat": "тепловой урон",
    "Cold": "холодовой урон", "Shock": "электрический урон", "Poison": "токсины",
    "Caustic": "едкий урон", "Asphyxiation": "удушье", "Bloodloss": "кровопотеря",
    "Radiation": "радиация", "Cellular": "клеточный урон", "Genetic": "генетический урон",
    "Structural": "структурный урон", "Airloss": "нехватка воздуха", "Dehydration": "обезвоживание",
}
EFFECT_PATTERN = re.compile(r"^(Heals|Deals)\\s+([A-Za-z]+)\\s+(-?[0-9]+(?:\\.[0-9]+)?)(?:\\s*\\(even\\))?$", re.IGNORECASE)


def _mapping(value: Any) -> dict:
    return dict(value) if isinstance(value, Mapping) else {}


def _extra(reagent: Any) -> dict:
    return _mapping(getattr(reagent, "extra_data", None))


def _fork_status(reagent: Any) -> dict:
    value = _mapping(getattr(reagent, "fork_status", None))
    if not value:
        extra = _extra(reagent)
        value = _mapping(extra.get("fork_status", extra.get("forkStatus")))
    return value


def _number(value: Any) -> float | None:
    try:
        result = float(value)
    except (TypeError, ValueError):
        return None
    return result if math.isfinite(result) else None


def _parse_effect(raw: str) -> dict | None:
    line = " ".join(raw.strip().split()).strip(" ;·•\\t\\r\\n")
    if not line:
        return None
    path = None
    match = re.match(r"^\\[([^\\]]+)\\]\\s*(.*)$", line)
    if match:
        path, line = match.group(1), match.group(2).strip()
    line = re.sub(r"^Effect:\\s*", "", line, flags=re.IGNORECASE)
    line = re.sub(r"\\s*\\[(?:Touch|Digestion)\\]\\s*$", "", line, flags=re.IGNORECASE)
    chance = None
    match = re.search(r"\\s*@\\s*([0-9.]+)\\s*%\\s*$", line)
    if match:
        chance = f"шанс {float(match.group(1)):g}%"
        line = line[:match.start()].strip()
    conditions: list[str] = []
    match = re.search(r"\\s*\\(if\\s+(.+)\\)\\s*$", line, flags=re.IGNORECASE)
    if match:
        conditions = [part.strip() for part in match.group(1).split(",") if part.strip()]
        line = line[:match.start()].strip()
    effect_match = EFFECT_PATTERN.fullmatch(line)
    if not effect_match:
        return None
    mode, effect_type, amount = effect_match.groups()
    numeric = _number(amount)
    if numeric is None:
        return None
    label = DAMAGE_LABELS.get(effect_type, effect_type)
    kind = "healing" if mode.casefold() == "heals" else "damage"
    verb = "Лечит" if kind == "healing" else "Наносит"
    return {
        "path": path,
        "path_label": PATH_LABELS.get(path, path or "Не указан"),
        "conditions": conditions,
        "chance": chance,
        "detail": {"kind": kind, "type": effect_type, "label": label, "amount": numeric},
        "text": f"{verb}: {label} {numeric:g}",
    }


def _effects_for(reagent: Any) -> list[dict]:
    raw_effects = getattr(reagent, "effects", None) or ""
    if not isinstance(raw_effects, str):
        return []
    return [parsed for raw in re.split(r"[;\\n]+", raw_effects) if (parsed := _parse_effect(raw))]


def _rounded(effects: dict) -> list[dict]:
    return [
        {**row, "amount": round(row["amount"], 4)}
        for row in effects.values()
    ]


class MixtureDose:
    """Approximate dose and effect summary from SS14 gameplay metadata only."""

    @staticmethod
    def estimate(
        targets: list[dict],
        reagents: Mapping[int, Any],
        volume: float,
        source: str | None,
    ) -> dict:
        ratio_total = sum(float(row["ratio"]) for row in targets)
        if not math.isfinite(ratio_total) or ratio_total <= 0:
            raise ValueError("Сумма пропорций должна быть больше нуля.")
        volume = float(volume)
        if not math.isfinite(volume) or volume <= 0:
            raise ValueError("Объём порции должен быть положительным числом.")

        components: list[dict] = []
        groups: dict[str, dict] = defaultdict(dict)
        for target in targets:
            reagent_id = int(target["reagent_id"])
            reagent = reagents.get(reagent_id)
            if reagent is None:
                raise ValueError(f"Реагент {reagent_id} недоступен для оценки порции.")
            amount = volume * (float(target["ratio"]) / ratio_total)
            extra = _extra(reagent)
            paths = [
                path for path in extra.get("metabolismPaths", [])
                if isinstance(path, str) and path
            ] if isinstance(extra.get("metabolismPaths", []), list) else []
            path = paths[0] if paths else None
            raw_rate = extra.get("metabolismRate", 0.5)
            rate_value = _number(raw_rate)
            modified = bool(source and _fork_status(reagent).get(source) == "modified")
            rate = rate_value if path is not None and not modified and rate_value is not None and rate_value > 0 else None
            cycles = amount / rate if rate is not None else None
            if cycles is not None and not math.isfinite(cycles):
                cycles = None
                rate = None

            effects: dict[str, dict] = {}
            excluded: list[dict] = []
            for item in _effects_for(reagent):
                detail = item["detail"]
                if cycles is None or item["path"] != path or item["conditions"] or item["chance"] is not None:
                    excluded.append({
                        "path": item["path_label"],
                        "text": item["text"],
                        "conditions": item["conditions"],
                        "chance": item["chance"],
                    })
                    continue
                value = detail["amount"] * cycles
                if not math.isfinite(value) or value < 0:
                    continue
                key = f"{detail['kind']}|{detail['type']}"
                row = effects.setdefault(key, {
                    "kind": detail["kind"], "type": detail["type"],
                    "label": detail["label"], "amount": 0.0,
                })
                row["amount"] += value
                group_row = groups[path].setdefault(key, {
                    "kind": detail["kind"], "type": detail["type"],
                    "label": detail["label"], "amount": 0.0,
                })
                group_row["amount"] += value

            thresholds = {}
            for key in ("overdose", "criticalOverdose"):
                threshold = _number(extra.get(key))
                if not modified and threshold is not None and threshold > 0:
                    thresholds[key] = {"threshold": threshold, "reached": amount >= threshold}

            components.append({
                "reagent_id": reagent_id,
                "name": getattr(reagent, "name", ""),
                "source": getattr(getattr(reagent, "source", None), "key", None)
                    or getattr(reagent, "source_fork", None),
                "amount": round(amount, 6),
                "path": path,
                "rate": rate,
                "cycles": round(cycles, 4) if cycles is not None else None,
                "effects": _rounded(effects),
                "excluded_effects": excluded,
                "thresholds": thresholds,
                "multiple_paths": len(paths) > 1,
                "modified": modified,
            })

        summary = [
            {"path": path, "effects": _rounded(effects)}
            for path, effects in groups.items() if effects
        ]
        return {"volume": round(volume, 6), "components": components, "summary": summary}
