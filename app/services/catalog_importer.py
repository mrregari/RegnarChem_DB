from __future__ import annotations

from datetime import datetime, timezone
from typing import Any

from sqlalchemy import delete, select

from .. import db
from ..models import CatalogSnapshot, GameSource, Reaction, Reagent


def _mapping(value: Any, label: str) -> dict:
    if not isinstance(value, dict):
        raise ValueError(f"{label} must be a JSON object")
    return value


def _source_key(item: dict) -> str:
    value = item.get("source") or "vanilla"
    if not isinstance(value, str) or not value.strip():
        raise ValueError("Catalog entry has an invalid source id")
    return value.strip()


def import_catalog_payload(payload: dict) -> dict[str, int]:
    """Idempotently replace chemistry rows while preserving the original export."""
    _mapping(payload, "catalog")
    meta = _mapping(payload.get("meta"), "meta")
    reagent_data = _mapping(payload.get("reagents"), "reagents")
    reaction_data = _mapping(payload.get("reactions"), "reactions")
    fork_meta = _mapping(meta.get("forks", {}), "meta.forks")
    if not reagent_data:
        raise ValueError("Catalog contains no reagents; refusing to replace the current dataset")

    for upstream_id, item in reagent_data.items():
        if not isinstance(upstream_id, str) or not isinstance(item, dict):
            raise ValueError("Reagent entries must be objects keyed by prototype id")
    for upstream_id, item in reaction_data.items():
        if not isinstance(upstream_id, str) or not isinstance(item, dict):
            raise ValueError("Reaction entries must be objects keyed by prototype id")

    source_keys = {_source_key(item) for item in reagent_data.values()}
    source_keys.update(_source_key(item) for item in reaction_data.values())
    source_keys.update(str(key) for key in fork_meta)
    source_keys.add("vanilla")

    try:
        existing_sources = {
            source.key: source
            for source in db.session.execute(select(GameSource)).scalars().all()
        }
        source_by_key: dict[str, GameSource] = {}
        for key in sorted(source_keys):
            info = fork_meta.get(key, {})
            if not isinstance(info, dict):
                info = {}
            source = existing_sources.get(key)
            if source is None:
                source = GameSource(key=key, name=str(info.get("name") or key))
                db.session.add(source)
            source.name = str(info.get("name") or key)[:160]
            source.color = str(info.get("color") or "")[:16] or None
            source.parent_key = str(info.get("parent") or info.get("parent_fork") or "")[:80] or None
            source.extra_data = info
            source.is_active = True
            source_by_key[key] = source

        db.session.flush()
        source_ids = {key: source.id for key, source in source_by_key.items()}

        existing_reagents = db.session.execute(select(Reagent)).scalars().all()
        reagent_by_key = {(row.source_id, row.upstream_id): row for row in existing_reagents}
        expected_reagents: dict[int, set[str]] = {source_id: set() for source_id in source_ids.values()}
        for upstream_id, item in reagent_data.items():
            key = _source_key(item)
            source_id = source_ids[key]
            expected_reagents[source_id].add(upstream_id)
            row = reagent_by_key.get((source_id, upstream_id))
            if row is None:
                row = Reagent(source_id=source_id, upstream_id=upstream_id, name=upstream_id)
                db.session.add(row)
            row.name = str(item.get("name") or upstream_id)[:255]
            row.name_ru = str(item.get("nameRu") or "")[:255] or None
            row.category = str(item.get("category") or item.get("group") or "")[:120] or None
            row.description = str(item.get("desc") or "") or None
            row.color = str(item.get("color") or "")[:16] or None
            row.effects = str(item.get("effects") or "") or None
            row.is_base = bool(item.get("isBase", False))
            row.is_dispenser = bool(item.get("isDispenser", False))
            row.extra_data = item

        existing_reactions = db.session.execute(select(Reaction)).scalars().all()
        reaction_by_key = {(row.source_id, row.upstream_id): row for row in existing_reactions}
        expected_reactions: dict[int, set[str]] = {source_id: set() for source_id in source_ids.values()}
        for upstream_id, item in reaction_data.items():
            key = _source_key(item)
            source_id = source_ids[key]
            expected_reactions[source_id].add(upstream_id)
            row = reaction_by_key.get((source_id, upstream_id))
            if row is None:
                row = Reaction(source_id=source_id, upstream_id=upstream_id, name=upstream_id)
                db.session.add(row)
            row.name = str(item.get("name") or upstream_id)[:255]
            reactants = item.get("reactants") or {}
            products = item.get("products") or {}
            row.ingredients = reactants if isinstance(reactants, dict) else {}
            row.products = products if isinstance(products, dict) else {}
            row.min_temp = item.get("minTemp")
            row.max_temp = item.get("maxTemp")
            mixers = item.get("mixer") or []
            row.mixers = mixers if isinstance(mixers, list) else [str(mixers)]
            row.effects = str(item.get("effects") or "") or None
            row.extra_data = item

        active_source_ids = set(source_ids.values())
        for key, source in existing_sources.items():
            if key not in source_by_key:
                source.is_active = False
        stale_reagent_ids = [
            row.id for row in existing_reagents
            if row.source_id not in active_source_ids
            or row.upstream_id not in expected_reagents.get(row.source_id, set())
        ]
        if stale_reagent_ids:
            db.session.execute(delete(Reagent).where(Reagent.id.in_(stale_reagent_ids)))
        stale_reaction_ids = [
            row.id for row in existing_reactions
            if row.source_id not in active_source_ids
            or row.upstream_id not in expected_reactions.get(row.source_id, set())
        ]
        if stale_reaction_ids:
            db.session.execute(delete(Reaction).where(Reaction.id.in_(stale_reaction_ids)))

        snapshot = db.session.get(CatalogSnapshot, 1)
        if snapshot is None:
            snapshot = CatalogSnapshot(id=1, schema_version=str(meta.get("schemaVersion") or "unknown"), payload=payload)
            db.session.add(snapshot)
        snapshot.schema_version = str(meta.get("schemaVersion") or "unknown")[:32]
        snapshot.generated_at = str(meta.get("generated") or "")[:40] or None
        snapshot.payload = payload
        snapshot.updated_at = datetime.now(timezone.utc)
        db.session.commit()
    except Exception:
        db.session.rollback()
        raise

    return {"sources": len(source_keys), "reagents": len(reagent_data), "reactions": len(reaction_data)}
