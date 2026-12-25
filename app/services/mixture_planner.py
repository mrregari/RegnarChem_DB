from __future__ import annotations

from collections import defaultdict
from collections.abc import Iterable, Mapping
import math
from typing import Any

from .mixture_dose import MixtureDose
from .reaction_graph import GameReactionGraph


class MixturePlanner:
    MAX_DEPTH = 18
    MAX_NODES = 1200

    def __init__(
        self,
        reagents: Iterable[Any],
        reactions: Iterable[Any],
        sources: Iterable[Any] = (),
        source: str | None = None,
    ) -> None:
        self.graph = GameReactionGraph(reagents, reactions, sources=sources, source=source)
        self.source = None if source in (None, "", "all") else source
        self._nodes = 0
        self._processed_catalysts: set[int] = set()
        self._dispenser_ids = {
            str(getattr(item, "upstream_id", ""))
            for item in self.graph.reagents().values()
            if self._is_dispenser(item)
        }

    @staticmethod
    def _extra(record: Any) -> dict:
        value = getattr(record, "extra_data", None)
        return dict(value) if isinstance(value, Mapping) else {}

    @classmethod
    def _is_dispenser(cls, reagent: Any) -> bool:
        return bool(
            getattr(reagent, "is_dispenser", False)
            or cls._extra(reagent).get("isDispenser", False)
        )

    @staticmethod
    def _amount(value: Any) -> float | None:
        try:
            amount = float(value)
        except (TypeError, ValueError):
            return None
        return amount if math.isfinite(amount) and amount > 0 else None

    def plan(self, targets: list[dict], total_volume: float, dose_volume: float | None = None) -> dict:
        if not targets:
            raise ValueError("Добавьте хотя бы один целевой реагент.")
        total_volume = float(total_volume)
        if not math.isfinite(total_volume) or total_volume <= 0:
            raise ValueError("Общий объём должен быть положительным числом.")
        normalized: list[dict] = []
        ratio_total = 0.0
        for target in targets:
            reagent_id = int(target["reagent_id"])
            if self.graph.reagent(reagent_id) is None:
                raise ValueError("Один из целевых реагентов недоступен в выбранном форке.")
            ratio = self._amount(target.get("ratio"))
            if ratio is None:
                raise ValueError("Пропорции должны быть положительными числами.")
            normalized.append({"reagent_id": reagent_id, "ratio": ratio})
            ratio_total += ratio
        if not math.isfinite(ratio_total) or ratio_total <= 0:
            raise ValueError("Сумма пропорций должна быть больше нуля.")

        components = []
        base_totals: dict[int, float] = defaultdict(float)
        catalyst_base_totals: dict[int, float] = defaultdict(float)
        catalyst_requirements: dict[int, float] = {}
        self._processed_catalysts = set()
        warnings: list[str] = []
        for target in normalized:
            reagent = self.graph.reagent(target["reagent_id"])
            assert reagent is not None
            amount = total_volume * target["ratio"] / ratio_total
            self._nodes = 0
            node = self._expand(reagent, amount, set(), 0)
            components.append({
                "reagent_id": int(reagent.id),
                "name": str(reagent.name),
                "ratio": target["ratio"],
                "amount": round(amount, 4),
                "tree": node,
            })
            self._collect_totals(node, base_totals, catalyst_base_totals, catalyst_requirements, warnings)

        base = self._format_totals(base_totals)
        catalyst_base = self._format_totals(catalyst_base_totals)
        catalyst_list = self._format_totals(catalyst_requirements)
        dose_amount = dose_volume if dose_volume is not None else min(10.0, total_volume)
        dose = MixtureDose.estimate(normalized, self.graph.reagents(), dose_amount, self.source)
        return {
            "source": self.source or "all",
            "total_volume": round(total_volume, 4),
            "dose": dose,
            "components": components,
            "base_ingredients": base,
            "catalyst_requirements": catalyst_list,
            "catalyst_base_ingredients": catalyst_base,
            "warnings": list(dict.fromkeys(warnings)),
        }

    def _expand(self, reagent: Any, amount: float, stack: set[int], depth: int) -> dict:
        self._nodes += 1
        reagent_id = int(reagent.id)
        if depth >= self.MAX_DEPTH or self._nodes > self.MAX_NODES:
            return self._leaf(reagent, amount, "limit")
        if reagent_id in stack:
            return self._leaf(reagent, amount, "cycle")
        upstream_id = str(getattr(reagent, "upstream_id", "") or "")
        if upstream_id and upstream_id in self._dispenser_ids:
            return self._leaf(reagent, amount, "dispenser")

        candidates = self.graph.recipes_for(reagent_id)
        if not candidates:
            return self._leaf(reagent, amount, "missing")

        next_stack = set(stack)
        next_stack.add(reagent_id)
        plans = []
        for recipe in candidates:
            if recipe["state"] not in {"available", "modified"} or not recipe["inputs"]:
                continue
            if any(not entry["available"] or self._amount(entry["amount"]) is None for entry in recipe["inputs"]):
                continue
            product_amount = self._amount(recipe["yield"])
            if product_amount is None:
                continue
            children = []
            catalysts = []
            score = 0.0
            valid = True
            for entry in recipe["inputs"]:
                input_amount = self._amount(entry["amount"])
                input_item = self.graph.reagent(int(entry["id"])) if entry["id"] is not None else None
                if input_item is None or input_amount is None:
                    valid = False
                    break
                needed = input_amount if entry["role"] == "catalyst" else amount * input_amount / product_amount
                child = self._expand(input_item, needed, next_stack, depth + 1)
                if entry["role"] == "catalyst":
                    catalysts.append(child)
                else:
                    children.append(child)
                score += self._score(child)
            if valid and children:
                plans.append({"score": score, "recipe": recipe, "children": children, "catalysts": catalysts})

        if not plans:
            return self._leaf(reagent, amount, "missing")
        plans.sort(key=lambda plan: plan["score"])
        chosen = plans[0]
        recipe = chosen["recipe"]
        return {
            "reagent_id": reagent_id,
            "name": str(reagent.name),
            "amount": round(amount, 4),
            "kind": "reaction",
            "recipe": recipe["name"],
            "source": recipe["source"],
            "requirements": recipe["conditions"],
            "product_amount": product_amount,
            "children": chosen["children"],
            "catalysts": chosen["catalysts"],
            "alternatives": max(0, len(plans) - 1),
        }

    @staticmethod
    def _leaf(reagent: Any, amount: float, kind: str) -> dict:
        return {
            "reagent_id": int(reagent.id),
            "name": str(reagent.name),
            "amount": round(amount, 4),
            "kind": kind,
            "children": [],
        }

    @classmethod
    def _score(cls, node: dict) -> float:
        if node["kind"] == "dispenser":
            return 0.0
        if node["kind"] != "reaction":
            return 1_000_000.0
        score = 1.0
        score += sum(cls._score(child) for child in node["children"])
        score += sum(cls._score(catalyst) for catalyst in node.get("catalysts", []))
        return score

    def _format_totals(self, totals: Mapping[int, float]) -> list[dict]:
        rows = []
        for reagent_id, amount in totals.items():
            reagent = self.graph.reagent(int(reagent_id))
            upstream_id = str(getattr(reagent, "upstream_id", "") or "") if reagent is not None else ""
            rows.append({
                "reagent_id": int(reagent_id),
                "name": str(getattr(reagent, "name", None) or "Неизвестный реагент"),
                "amount": round(float(amount), 4),
                "available_in_dispenser": upstream_id in self._dispenser_ids,
            })
        rows.sort(key=lambda row: row["name"].casefold())
        return rows

    def _collect_totals(
        self,
        node: dict,
        base_totals: dict[int, float],
        catalyst_base_totals: dict[int, float],
        catalyst_requirements: dict[int, float],
        warnings: list[str],
    ) -> None:
        if node["kind"] == "dispenser":
            reagent_id = int(node["reagent_id"])
            base_totals[reagent_id] += float(node["amount"])
            return
        if node["kind"] != "reaction":
            warnings.append(self._warning(node, catalyst=False))
            return
        for child in node["children"]:
            self._collect_totals(child, base_totals, catalyst_base_totals, catalyst_requirements, warnings)
        for catalyst in node.get("catalysts", []):
            reagent_id = int(catalyst["reagent_id"])
            catalyst_requirements[reagent_id] = max(catalyst_requirements.get(reagent_id, 0), float(catalyst["amount"]))
            if reagent_id not in self._processed_catalysts:
                self._processed_catalysts.add(reagent_id)
                self._collect_catalyst_supply(catalyst, catalyst_base_totals, catalyst_requirements, warnings)

    def _collect_catalyst_supply(
        self,
        node: dict,
        catalyst_base_totals: dict[int, float],
        catalyst_requirements: dict[int, float],
        warnings: list[str],
    ) -> None:
        if node["kind"] == "dispenser":
            return
        if node["kind"] != "reaction":
            warnings.append(self._warning(node, catalyst=True))
            return
        for child in node["children"]:
            if child["kind"] == "dispenser":
                reagent_id = int(child["reagent_id"])
                catalyst_base_totals[reagent_id] += float(child["amount"])
            else:
                self._collect_catalyst_supply(child, catalyst_base_totals, catalyst_requirements, warnings)
        for nested in node.get("catalysts", []):
            reagent_id = int(nested["reagent_id"])
            catalyst_requirements[reagent_id] = max(catalyst_requirements.get(reagent_id, 0), float(nested["amount"]))
            if reagent_id not in self._processed_catalysts:
                self._processed_catalysts.add(reagent_id)
                self._collect_catalyst_supply(nested, catalyst_base_totals, catalyst_requirements, warnings)

    @staticmethod
    def _warning(node: dict, catalyst: bool) -> str:
        name = node["name"]
        if node["kind"] == "cycle":
            return (f"Цикл при получении катализатора {name}." if catalyst
                    else f"Обнаружен цикл рецептов: {name}. Ветка оставлена нераскрытой.")
        if node["kind"] == "limit":
            return (f"Достигнут лимит дерева при получении катализатора {name}." if catalyst
                    else f"Достигнут лимит глубины или размера дерева: {name}.")
        return (f"Не найден рецепт катализатора или он отсутствует в раздатчиках: {name}." if catalyst
                else f"Не найден рецепт или реагент отсутствует в раздатчиках: {name}.")
