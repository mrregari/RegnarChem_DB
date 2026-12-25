from math import ceil

from flask import Blueprint, abort, render_template, request
from sqlalchemy import and_, case, func, or_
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

    base = EquipmentItem.query.join(GameSource).filter(GameSource.is_active.is_(True))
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

    if lineage:
        order_rank = case(
            {key: index for index, key in enumerate(lineage)},
            value=EquipmentItem.source_fork,
            else_=len(lineage),
        )
    else:
        order_rank = EquipmentItem.source_fork.asc()
    # Group count is calculated independently from representative-row ranking.
    # This avoids relying on window COUNT behavior across SQLite/MySQL versions.
    grouped = base.with_entities(
        EquipmentItem.prototype_id.label("prototype_id"),
        EquipmentItem.content_hash.label("content_hash"),
        func.count(EquipmentItem.id).label("copy_count"),
    ).group_by(
        EquipmentItem.prototype_id,
        EquipmentItem.content_hash,
    ).subquery()
    ranked = base.with_entities(
        EquipmentItem.id.label("item_id"),
        EquipmentItem.prototype_id.label("prototype_id"),
        EquipmentItem.content_hash.label("content_hash"),
        func.row_number().over(
            partition_by=(EquipmentItem.prototype_id, EquipmentItem.content_hash),
            order_by=(order_rank, EquipmentItem.id.asc()),
        ).label("position"),
    ).subquery()
    cards_query = (
        db.session.query(EquipmentItem, grouped.c.copy_count)
        .join(ranked, EquipmentItem.id == ranked.c.item_id)
        .join(grouped, and_(
            grouped.c.prototype_id == ranked.c.prototype_id,
            grouped.c.content_hash == ranked.c.content_hash,
        ))
        .options(joinedload(EquipmentItem.source))
        .filter(ranked.c.position == 1)
        .order_by(EquipmentItem.name.asc(), EquipmentItem.prototype_id.asc())
    )
    total = cards_query.count()
    pages = max(1, ceil(total / 50))
    page = max(1, min(request.args.get("page", 1, type=int), pages))
    records = cards_query.offset((page - 1) * 50).limit(50).all()
    cards = [{"item": item, "copies": copies} for item, copies in records]
    return render_template(
        "equipment/index.html",
        cards=cards,
        sources=sources,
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
