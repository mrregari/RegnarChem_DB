from __future__ import annotations

from collections import defaultdict
from collections.abc import Iterable, Mapping
from typing import Any
import math


class GameReactionGraph:
    """Read-only SS14 reaction graph, isolated by fork lineage."""

    MAX_DEPTH = 5
    MAX_NODES = 250

    def __init__(
        self,
        reagents: Iterable[Any],
        reactions: Iterable[Any],
        sources: Iterable[Any] = (),
        source: str | None = None,
    ) -> None:
        self.source = None if source in (None, "", "all") else source
        self._sources = {
            str(getattr(row, "key", "")): row
            for row in sources
            if getattr(row, "key", None)
        }
        self._lineage = self._build_lineage(self.source)
        self._allowed_sources = set(self._lineage) if self.source else None
        self._reagents: dict[int, Any] = {}
        self._reagents_by_source: dict[tuple[str, str], Any] = {}
        self._recipes: dict[tuple[int, int], dict] = {}
        self._by_product: dict[int, list[dict]] = defaultdict(list)

        for reagent in reagents:
            if not self._visible(reagent):
                continue
            reagent_id = int(reagent.id)
            self._reagents[reagent_id] = reagent
            source_key = self._source_key(reagent)
            upstream_id = str(getattr(reagent, "upstream_id", "") or "")
            if source_key and upstream_id:
                self._reagents_by_source[(source_key, upstream_id)] = reagent

        for reaction in reactions:
            if not self._visible(reaction):
                continue
            reaction_source = self._source_key(reaction)
            products = self._mapping(getattr(reaction, "products", None))
            for product_key, raw_yield in products.items():
                product = self._resolve_reagent(str(product_key), reaction_source)
                if product is None:
                    continue
                descriptor = self._describe(reaction, product, raw_yield, reaction_source)
                key = (int(reaction.id), int(product.id))
                self._recipes[key] = descriptor
                self._by_product[int(product.id)].append(descriptor)

    @staticmethod
    def _mapping(value: Any) -> dict:
        return dict(value) if isinstance(value, Mapping) else {}

    @staticmethod
    def _extra(record: Any) -> dict:
        return GameReactionGraph._mapping(getattr(record, "extra_data", None))

    def _source_key(self, record: Any) -> str:
        relation = getattr(record, "source", None)
        key = getattr(relation, "key", None)
        if key:
            return str(key)
        extra = self._extra(record)
        return str(
            getattr(record, "source_fork", None)
            or extra.get("source")
            or extra.get("sourceFork")
            or ""
        )

    def _build_lineage(self, selected: str | None) -> list[str]:
        if not selected:
            return []
        lineage: list[str] = []
        seen: set[str] = set()
        cursor = selected
        while cursor and cursor not in seen:
            seen.add(cursor)
            lineage.append(cursor)
            row = self._sources.get(cursor)
            cursor = str(getattr(row, "parent_key", None) or "") if row else ""
        if "vanilla" in self._sources and "vanilla" not in seen:
            lineage.append("vanilla")
        return lineage

    def _visible(self, record: Any) -> bool:
        if getattr(record, "status", "published") != "published":
            return False
        source_key = self._source_key(record)
        if self._allowed_sources is not None:
            extra = self._extra(record)
            also_in = extra.get("also_in", extra.get("alsoIn", []))
            also_in = also_in if isinstance(also_in, list) else []
            if source_key not in self._allowed_sources and self.source not in also_in:
                return False
            fork_status = self._mapping(getattr(record, "fork_status", None))
            if not fork_status:
                fork_status = self._mapping(extra.get("fork_status", extra.get("forkStatus")))
            if fork_status.get(self.source) == "blocked":
                return False
        return True

    def _resolve_reagent(self, upstream_id: str, preferred_source: str = "") -> Any | None:
        if upstream_id.isdigit():
            direct = self._reagents.get(int(upstream_id))
            if direct is not None:
                return direct
        source_order: list[str] = []
        if preferred_source:
            source_order.append(preferred_source)
            row = self._sources.get(preferred_source)
            cursor = getattr(row, "parent_key", None) if row else None
            seen = set(source_order)
            while cursor and cursor not in seen:
                cursor_key = str(cursor)
                source_order.append(cursor_key)
                seen.add(cursor_key)
                parent = self._sources.get(cursor_key)
                cursor = getattr(parent, "parent_key", None) if parent else None
        if "vanilla" not in source_order:
            source_order.append("vanilla")
        for source_key in source_order:
            row = self._reagents_by_source.get((source_key, upstream_id))
            if row is not None:
                return row
        # When no fork registry metadata is available, retain the first matching
        # prototype rather than silently dropping a known edge.
        for (candidate_source, candidate_id), row in self._reagents_by_source.items():
            if candidate_id == upstream_id:
                return row
        return None

    @staticmethod
    def _positive(value: Any) -> bool:
        try:
            number = float(value)
        except (TypeError, ValueError):
            return False
        return math.isfinite(number) and number > 0

    def _input_rows(self, reaction: Any, source_key: str) -> list[dict]:
        rows: list[dict] = []
        ingredients = self._mapping(getattr(reaction, "ingredients", None))
        for upstream_id, spec in ingredients.items():
            if isinstance(spec, Mapping):
                amount = spec.get("amount")
                role = "catalyst" if spec.get("catalyst") is True else "ingredient"
            else:
                amount = spec
                role = "ingredient"
            item = self._resolve_reagent(str(upstream_id), source_key)
            available = item is not None and self._positive(amount)
            rows.append({
                "id": int(item.id) if item is not None else None,
                "name": str(getattr(item, "name", None) or "Недоступный реагент"),
                "role": role,
                "amount": float(amount) if self._positive(amount) else None,
                "available": available,
            })

        extra = self._extra(reaction)
        catalysts = self._mapping(extra.get("catalysts"))
        for upstream_id, raw_amount in catalysts.items():
            item = self._resolve_reagent(str(upstream_id), source_key)
            available = item is not None and self._positive(raw_amount)
            rows.append({
                "id": int(item.id) if item is not None else None,
                "name": str(getattr(item, "name", None) or "Недоступный реагент"),
                "role": "catalyst",
                "amount": float(raw_amount) if self._positive(raw_amount) else None,
                "available": available,
            })
        return rows

    def _describe(self, reaction: Any, product: Any, raw_yield: Any, source_key: str) -> dict:
        inputs = self._input_rows(reaction, source_key)
        extra = self._extra(reaction)
        raw_conditions: dict[str, Any] = {}
        for source_name, target_name in (("minTemp", "min_temp"), ("maxTemp", "max_temp")):
            value = extra.get(source_name)
            if value is not None:
                try:
                    numeric = float(value)
                except (TypeError, ValueError):
                    continue
                if math.isfinite(numeric):
                    raw_conditions[target_name] = numeric
        mixer = extra.get("mixer", [])
        if isinstance(mixer, str):
            mixer = [mixer]
        if isinstance(mixer, list):
            mixer = [value for value in mixer if isinstance(value, str)]
            if mixer:
                raw_conditions["mixer"] = mixer
        fork_status = self._mapping(getattr(reaction, "fork_status", None))
        if not fork_status:
            fork_status = self._mapping(extra.get("fork_status", extra.get("forkStatus")))
        modified = bool(self.source and fork_status.get(self.source) == "modified")
        yield_amount = float(raw_yield) if self._positive(raw_yield) else None
        valid = yield_amount is not None and bool(inputs) and all(row["available"] for row in inputs)
        state = "modified" if modified else ("available" if valid else "unavailable")
        return {
            "id": int(reaction.id),
            "name": str(getattr(reaction, "name", None) or getattr(reaction, "upstream_id", "")),
            "upstream_id": str(getattr(reaction, "upstream_id", "") or ""),
            "source": source_key,
            "product_id": int(product.id),
            "product": str(product.name),
            "yield": yield_amount,
            "inputs": inputs,
            "conditions": raw_conditions,
            "state": state,
        }

    def reagents(self) -> dict[int, Any]:
        return dict(self._reagents)

    def reagent(self, reagent_id: int) -> Any | None:
        return self._reagents.get(int(reagent_id))

    def recipe(self, reaction_id: int, product_id: int) -> dict | None:
        return self._recipes.get((int(reaction_id), int(product_id)))

    def recipes_for(self, product_id: int) -> list[dict]:
        rows = list(self._by_product.get(int(product_id), []))
        lineage_rank = {key: index for index, key in enumerate(self._lineage)}
        rows.sort(key=lambda row: (
            0 if row["state"] == "available" else 1,
            lineage_rank.get(row["source"], len(lineage_rank) + 1),
            row["id"],
        ))
        return rows

    @staticmethod
    def _contains(query: str, *values: Any) -> bool:
        needle = query.casefold()
        return any(isinstance(value, str) and needle in value.casefold() for value in values)

    def _matches_reagent(self, query: str, reagent_id: int) -> bool:
        item = self.reagent(reagent_id)
        if item is None:
            return False
        extra = self._extra(item)
        return self._contains(
            query,
            getattr(item, "name", None),
            getattr(item, "upstream_id", None),
            extra.get("name"),
            extra.get("nameRu"),
        )

    def search(self, query: str = "", by: str = "all") -> list[dict]:
        query = query.strip()
        if by not in {"all", "ingredient", "product"}:
            by = "all"
        rows = []
        for recipe in self._recipes.values():
            matched = not query
            if query and by != "ingredient":
                matched = self._matches_reagent(query, recipe["product_id"])
                if by == "all" and not matched:
                    matched = self._contains(query, recipe["name"], recipe["upstream_id"])
            if query and not matched and by != "product":
                matched = any(
                    item["id"] is not None and self._matches_reagent(query, item["id"])
                    for item in recipe["inputs"]
                )
            if matched:
                rows.append(recipe)
        rows.sort(key=lambda row: (row["product"].casefold(), row["id"]))
        return rows

    def tree(
        self,
        target: int,
        recipe_id: int | None = None,
        max_depth: int = MAX_DEPTH,
        max_nodes: int = MAX_NODES,
    ) -> dict:
        max_depth = max(0, min(self.MAX_DEPTH, int(max_depth)))
        max_nodes = max(1, min(self.MAX_NODES, int(max_nodes)))
        rows: list[dict] = []
        truncated = False

        def walk(reagent_id: int, depth: int, path: set[int], incoming: dict | None = None, explicit: int | None = None) -> None:
            nonlocal truncated
            if len(rows) >= max_nodes:
                truncated = True
                return
            item = self.reagent(reagent_id)
            if item is None:
                return
            alternatives = self.recipes_for(reagent_id)
            recipe = self.recipe(explicit, reagent_id) if explicit is not None else (alternatives[0] if alternatives else None)
            if recipe is None:
                kind = "missing"
                extra = self._extra(item)
                if any(extra.get(key) for key in ("isDispenser", "isBase", "obtainSources")):
                    kind = "obtainable"
            else:
                kind = recipe["state"]
            if reagent_id in path:
                kind = "cycle"
            elif kind == "available":
                kind = "limit" if depth >= max_depth else "recipe"

            rows.append({
                "id": reagent_id,
                "name": str(getattr(item, "name", "")),
                "depth": depth,
                "kind": kind,
                "role": incoming.get("role") if incoming else None,
                "amount": incoming.get("amount") if incoming else None,
                "recipe": recipe,
                "alternatives": len(alternatives),
            })
            if kind != "recipe" or recipe is None:
                return
            next_path = set(path)
            next_path.add(reagent_id)
            for child in recipe["inputs"]:
                if len(rows) >= max_nodes:
                    truncated = True
                    break
                if child["id"] is not None:
                    walk(child["id"], depth + 1, next_path, child)

        walk(int(target), 0, set(), None, int(recipe_id) if recipe_id is not None else None)
        return {"rows": rows, "truncated": truncated}
