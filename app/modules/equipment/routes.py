from math import ceil

from flask import Blueprint, abort, render_template, request
from sqlalchemy import or_
from sqlalchemy.orm import joinedload

from ... import db
from ...models import EquipmentItem, GameSource


equipment_bp = Blueprint("equipment", __name__, url_prefix="/equipment")


def _sources(source_key: str | None):
    sources = GameSource.query.filter_by(is_active=True).order_by(GameSource.name).all()
    by_key = {source.key: source for source in sources}
    selected = source_key if source_key in by_key else None
    lineage = []
    cursor = selected
    seen = set()
    while cursor and cursor not in seen:
        seen.add(cursor)
        lineage.append(cursor)
        parent = by_key.get(cursor)
        cursor = parent.parent_key if parent else None
    if "vanilla" in by_key and "vanilla" not in seen:
        lineage.append("vanilla")
    return sources, selected, lineage


@equipment_bp.get("/", strict_slashes=False)
def index():
    query_text = request.args.get("q", "").strip()[:100]
    source_key = request.args.get("source", "").strip()[:80]
    category = request.args.get("category", "").strip()[:50]
    sources, selected_source, lineage = _sources(source_key or None)

    active_source_keys = [item.key for item in sources]
    base = EquipmentItem.query.filter(EquipmentItem.source_fork.in_(active_source_keys))
    if lineage:
        base = base.filter(EquipmentItem.source_fork.in_(lineage))
    available_categories = [
        row[0] for row in base.with_entities(EquipmentItem.category)
        .distinct().order_by(EquipmentItem.category).all()
    ]
    if category in available_categories:
        base = base.filter(EquipmentItem.category == category)
    else:
        category = ""
    if query_text:
        pattern = f"%{query_text}%"
        base = base.filter(or_(
            EquipmentItem.name.ilike(pattern),
            EquipmentItem.name_en.ilike(pattern),
            EquipmentItem.prototype_id.ilike(pattern),
            EquipmentItem.description.ilike(pattern),
        ))

    # The current exported dataset is about 20k compact records. Grouping after
    # one eager query keeps this deterministic across SQLite/MySQL and avoids
    # subtle differences in window-function handling.
    if lineage:
        source_rank = {key: index for index, key in enumerate(lineage)}
    else:
        source_rank = {}
    records = (
        base.options(joinedload(EquipmentItem.source))
        .order_by(EquipmentItem.name.asc(), EquipmentItem.prototype_id.asc(), EquipmentItem.id.asc())
        .all()
    )
    grouped_cards = {}
    for item in records:
        # Null hashes must never collapse unrelated legacy or manually-added rows.
        identity = (
            (item.prototype_id, item.content_hash)
            if item.content_hash
            else (item.prototype_id, f"unhashed:{item.id}")
        )
        card = grouped_cards.get(identity)
        if card is None:
            grouped_cards[identity] = {"item": item, "copies": 1}
            continue
        card["copies"] += 1
        current_rank = source_rank.get(card["item"].source_fork, len(source_rank))
        candidate_rank = source_rank.get(item.source_fork, len(source_rank))
        if candidate_rank < current_rank:
            card["item"] = item

    cards = sorted(
        grouped_cards.values(),
        key=lambda card: (str(card["item"].name).casefold(), card["item"].prototype_id),
    )
    total = len(cards)
    pages = max(1, ceil(total / 50))
    page = max(1, min(request.args.get("page", 1, type=int), pages))
    cards = cards[(page - 1) * 50:page * 50]
    return render_template(
        "equipment/index.html",
        cards=cards,
        sources=sources,
        _debug_raw_count=len(records),
        _debug_group_count=len(grouped_cards),
        selected_source=selected_source or "",
        categories=available_categories,
        selected_category=category,
        query=query_text,
        total=total,
        page=page,
        pages=pages,
    )


@equipment_bp.get("/<int:item_id>")
def detail(item_id: int):
    source_key = request.args.get("source", "").strip()[:80]
    sources, selected_source, lineage = _sources(source_key or None)
    item = EquipmentItem.query.options(joinedload(EquipmentItem.source)).get_or_404(item_id)
    if lineage and item.source_fork not in lineage:
        abort(404)
    components = item.components if isinstance(item.components, dict) else {}
    return render_template(
        "equipment/detail.html",
        item=item,
        components=components,
        component_names=sorted(components),
        sources=sources,
        selected_source=selected_source or "",
    )
