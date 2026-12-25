from __future__ import annotations

from datetime import datetime, timezone
from hashlib import sha1
from importlib.util import module_from_spec, spec_from_file_location
import json
from pathlib import Path
import re
from typing import Any

from sqlalchemy import delete, select

from .. import db
from ..models import EquipmentItem, EquipmentSnapshot, GameSource


def load_fork_registry() -> dict:
    """Load the shared source registry used by both Python extractors."""
    registry_path = Path(__file__).resolve().parents[2] / "tools" / "extractors" / "config.py"
    spec = spec_from_file_location("regnarchem_fork_registry", registry_path)
    if spec is None or spec.loader is None:
        raise RuntimeError(f"Не удалось загрузить реестр форков: {registry_path}")
    module = module_from_spec(spec)
    spec.loader.exec_module(module)
    registry = getattr(module, "FORK_REGISTRY", None)
    if not isinstance(registry, dict) or not registry:
        raise RuntimeError("Реестр FORK_REGISTRY пуст или повреждён")
    return registry


def expected_fork_ids() -> set[str]:
    return set(load_fork_registry())


def _canonical(value: Any) -> Any:
    if isinstance(value, dict):
        return {key: _canonical(value[key]) for key in sorted(value)}
    if isinstance(value, list):
        return [_canonical(item) for item in value]
    return value


def _prune(value: Any, rules: dict, depth: int) -> Any:
    if isinstance(value, str):
        return value[: int(rules.get("max_string", 300))]
    if not isinstance(value, (dict, list)):
        return value
    if depth >= int(rules.get("max_depth", 6)):
        return []
    if isinstance(value, list):
        return [_prune(item, rules, depth + 1) for item in value[: int(rules.get("max_list", 24))]]
    patterns = [re.compile(pattern, re.I) for pattern in rules.get("drop_key_patterns", [])]
    drop_keys = set(rules.get("drop_keys", []))
    return {
        key: _prune(item, rules, depth + 1)
        for key, item in value.items()
        if key not in drop_keys and not any(pattern.search(str(key)) for pattern in patterns)
    }


def compact_components(value: Any, rules: dict) -> dict:
    if not isinstance(value, dict):
        return {}
    result = {}
    for component, spec in rules.get("components", {}).items():
        data = value.get(component)
        if not isinstance(data, dict):
            continue
        only = spec.get("only") if isinstance(spec, dict) else None
        if isinstance(only, list):
            data = {key: child for key, child in data.items() if key in only}
        layers = data.get("layers")
        if isinstance(layers, list):
            keep = set(rules.get("layer_keys", []))
            data = {**data, "layers": [
                {key: child for key, child in layer.items() if key in keep}
                for layer in layers if isinstance(layer, dict)
            ]}
        pruned = _prune(data, rules, 0)
        result[component] = pruned if isinstance(pruned, dict) else {}
    return result


def _prepare(item: dict, rules: dict) -> dict:
    source_fork = item.get("source_fork")
    prototype_id = item.get("prototype_id")
    name = item.get("name")
    if not all(isinstance(value, str) and value.strip() for value in (source_fork, prototype_id, name)):
        raise ValueError("Каждая запись должна иметь source_fork, prototype_id и name")
    limits = {"source_fork": 80, "prototype_id": 255, "name": 255, "category": 50}
    for key, limit in limits.items():
        value = item.get(key, "equipment" if key == "category" else None)
        if not isinstance(value, str) or not value.strip() or len(value) > limit:
            raise ValueError(f"Некорректное поле {key} у {prototype_id}")
    for key, limit in {"source_name": 255, "name_en": 255, "lang": 8, "prototype_type": 50, "sprite_path": 500, "source_file": 500}.items():
        if item.get(key) is not None and (not isinstance(item[key], str) or len(item[key]) > limit):
            raise ValueError(f"Некорректное поле {key} у {prototype_id}")
    if item.get("source_url") is not None and (
        not isinstance(item["source_url"], str)
        or not item["source_url"].startswith("https://raw.githubusercontent.com/")
    ):
        raise ValueError(f"Недопустимый source_url у {prototype_id}")

    prepared = dict(item)
    for key in ("parent_ids", "slots", "tags"):
        value = prepared.get(key) or []
        if not isinstance(value, list):
            raise ValueError(f"Поле {key} должно быть списком у {prototype_id}")
        prepared[key] = sorted({str(entry) for entry in value if isinstance(entry, (str, int))})
    components = prepared.get("components") or {}
    if not isinstance(components, dict):
        raise ValueError(f"Поле components должно быть объектом у {prototype_id}")
    prepared["components"] = compact_components(components, rules)
    parts = {
        "name": prepared["name"],
        "name_en": prepared.get("name_en") or "",
        "description": prepared.get("description") or "",
        "category": prepared.get("category") or "equipment",
        "sprite_path": prepared.get("sprite_path") or "",
        "slots": prepared["slots"],
        "tags": prepared["tags"],
        "components": _canonical(prepared["components"]),
    }
    canonical_json = json.dumps(parts, ensure_ascii=False, separators=(",", ":"), allow_nan=False)
    prepared["content_hash"] = sha1(canonical_json.encode("utf-8")).hexdigest()
    return prepared


def validate_equipment_payload(payload: dict, expected_forks: set[str]) -> tuple[list[dict], dict[str, dict]]:
    if not isinstance(payload, dict) or not isinstance(payload.get("items"), list):
        raise ValueError("Ожидается equipment JSON с массивом items")
    reports = payload.get("reports")
    if not isinstance(reports, list):
        raise ValueError("Нет полного массива отчётов по форкам")
    report_by_fork: dict[str, dict] = {}
    for report in reports:
        if not isinstance(report, dict) or not isinstance(report.get("fork"), str) or not report["fork"]:
            raise ValueError("Некорректный отчёт по форку")
        fork = report["fork"]
        if fork in report_by_fork:
            raise ValueError(f"Повторный отчёт форка {fork}")
        report_by_fork[fork] = report
        if report.get("error") or report.get("truncated") is not False:
            raise ValueError(f"Выгрузка форка {fork} неполная")
        if type(report.get("failed_files")) is not int or report["failed_files"] != 0:
            raise ValueError(f"Форк {fork}: есть ошибки чтения файлов")
        if type(report.get("files")) is not int or report["files"] <= 0:
            raise ValueError(f"Форк {fork}: нет проверенных файлов")
        if type(report.get("items")) is not int or report["items"] < 0:
            raise ValueError(f"Форк {fork}: некорректное число предметов")
    missing = expected_forks - set(report_by_fork)
    unexpected = set(report_by_fork) - expected_forks
    if missing or unexpected:
        raise ValueError(f"Неполный список форков. Отсутствуют: {sorted(missing)}; лишние: {sorted(unexpected)}")

    counts = {fork: 0 for fork in expected_forks}
    seen: set[tuple[str, str]] = set()
    items: list[dict] = []
    for item in payload["items"]:
        if not isinstance(item, dict):
            raise ValueError("Элемент экипировки должен быть объектом")
        prepared = item
        fork = prepared.get("source_fork")
        prototype_id = prepared.get("prototype_id")
        if not isinstance(fork, str) or not isinstance(prototype_id, str) or not prototype_id.strip():
            raise ValueError("У записи должны быть текстовые source_fork и prototype_id")
        if fork not in expected_forks:
            raise ValueError(f"Неизвестный source_fork у записи {prototype_id}")
        identity = (fork, prototype_id)
        if identity in seen:
            raise ValueError(f"Дубликат source_fork + prototype_id: {fork}/{prototype_id}")
        seen.add(identity)
        counts[fork] += 1
        items.append(prepared)
    for fork, report in report_by_fork.items():
        if report.get("items") != counts[fork]:
            raise ValueError(f"Форк {fork}: число предметов в отчёте не совпадает с экспортом")
    if not items:
        raise ValueError("Экспорт не содержит предметов; импорт отменён")
    return items, report_by_fork


def import_equipment_payload(payload: dict, expected_forks: set[str] | None = None) -> dict[str, int]:
    registry = load_fork_registry() if expected_forks is None else {}
    expected_forks = expected_forks or set(registry)
    items, reports = validate_equipment_payload(payload, expected_forks)
    rules_path = Path(__file__).resolve().parents[2] / "data" / "equipment-components.json"
    rules = json.loads(rules_path.read_text(encoding="utf-8"))
    prepared_items = [_prepare(item, rules) for item in items]
    source_names = {fork: str(report.get("name") or fork)[:255] for fork, report in reports.items()}

    try:
        existing_sources = {
            source.key: source for source in db.session.execute(select(GameSource)).scalars().all()
        }
        source_by_key = {}
        for fork, report in reports.items():
            source = existing_sources.get(fork)
            if source is None:
                source = GameSource(key=fork, name=source_names[fork])
                db.session.add(source)
            config = registry.get(fork, {})
            source.name = source_names[fork] or str(config.get("name") or fork)
            source.color = str(config.get("color") or source.color or "")[:16] or None
            source.parent_key = str(config.get("parent_fork") or source.parent_key or "")[:80] or None
            source.is_active = True
            source.extra_data = {
                **(source.extra_data or {}),
                "equipment_report": report,
                "repo": config.get("repo"),
                "branch": config.get("branch") or "master",
            }
            source_by_key[fork] = source
        db.session.flush()

        existing_rows = db.session.execute(select(EquipmentItem)).scalars().all()
        by_identity = {(row.source_fork, row.prototype_id): row for row in existing_rows}
        identities = set()
        inserted = updated = 0
        for item in prepared_items:
            fork, prototype_id = item["source_fork"], item["prototype_id"]
            identities.add((fork, prototype_id))
            row = by_identity.get((fork, prototype_id))
            if row is None:
                row = EquipmentItem(source_fork=fork, prototype_id=prototype_id)
                db.session.add(row)
                inserted += 1
            else:
                updated += 1
            for field in (
                "source_name", "name", "name_en", "description", "lang", "content_hash",
                "category", "prototype_type", "parent_ids", "sprite_path", "slots", "tags",
                "components", "source_file", "source_url",
            ):
                value = item.get(field)
                if field in {"parent_ids", "slots", "tags"}:
                    value = value or []
                elif field == "components":
                    value = value or {}
                elif field == "category":
                    value = value or "equipment"
                elif field == "prototype_type":
                    value = value or "entity"
                setattr(row, field, value)
            row.source_fork = fork
            row.source_name = row.source_name or source_names[fork]
            row.updated_at = datetime.now(timezone.utc)

        stale_ids = [
            row.id for row in existing_rows
            if row.source_fork in reports and (row.source_fork, row.prototype_id) not in identities
        ]
        if stale_ids:
            db.session.execute(delete(EquipmentItem).where(EquipmentItem.id.in_(stale_ids)))

        snapshot = db.session.get(EquipmentSnapshot, 1)
        if snapshot is None:
            snapshot = EquipmentSnapshot(id=1, schema_version=int(payload.get("schema_version") or 1), payload=payload)
            db.session.add(snapshot)
        snapshot.schema_version = int(payload.get("schema_version") or 1)
        snapshot.generated_at = str(payload.get("generated_at") or "")[:40] or None
        snapshot.payload = payload
        snapshot.updated_at = datetime.now(timezone.utc)
        db.session.commit()
    except Exception:
        db.session.rollback()
        raise

    return {"sources": len(reports), "items": len(prepared_items), "inserted": inserted, "updated": updated, "removed": len(stale_ids)}
