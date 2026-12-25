from math import ceil

from flask import Blueprint, abort, render_template, request
from sqlalchemy.orm import joinedload

from ...models import GameSource, Reaction, Reagent
from ...services.effect_presenter import for_reagent as present_effects
from ...services.reaction_graph import GameReactionGraph

chemistry_bp = Blueprint("chemistry", __name__, url_prefix="/chemistry")


def _catalog(source_key: str | None = None):
    sources = GameSource.query.filter_by(is_active=True).order_by(GameSource.name).all()
    known = {item.key for item in sources}
    selected = source_key if source_key in known else None
    reagents = (
        Reagent.query.join(GameSource)
        .filter(GameSource.is_active.is_(True))
        .options(joinedload(Reagent.source))
        .all()
    )
    reactions = (
        Reaction.query.join(GameSource)
        .filter(GameSource.is_active.is_(True))
        .options(joinedload(Reaction.source))
        .all()
    )
    return sources, selected, GameReactionGraph(reagents, reactions, sources=sources, source=selected)


def _page(rows, page, per_page):
    total = len(rows)
    pages = max(1, ceil(total / per_page))
    page = max(1, min(int(page or 1), pages))
    start = (page - 1) * per_page
    return rows[start:start + per_page], page, pages, total


@chemistry_bp.get("/", strict_slashes=False)
def index():
    query = request.args.get("q", "").strip()[:100]
    source_key = request.args.get("source", "").strip()[:80]
    sources, selected_source, graph = _catalog(source_key or None)
    rows = list(graph.reagents().values())
    if query:
        needle = query.casefold()
        rows = [
            item for item in rows
            if any(
                needle in str(value or "").casefold()
                for value in (
                    item.name, item.name_ru, item.upstream_id,
                    item.description, item.effects,
                )
            )
        ]
    rows.sort(key=lambda item: (str(item.name).casefold(), int(item.id)))
    page_rows, page, pages, total = _page(rows, request.args.get("page", 1, type=int), 60)
    return render_template(
        "chemistry/index.html",
        reagents=page_rows,
        sources=sources,
        query=query,
        selected_source=selected_source or "",
        page=page,
        pages=pages,
        total=total,
    )


@chemistry_bp.get("/reactions")
def reactions():
    query = request.args.get("q", "").strip()[:100]
    by = request.args.get("by", "all")
    if by not in {"all", "product", "ingredient"}:
        by = "all"
    source_key = request.args.get("source", "").strip()[:80]
    sources, selected_source, graph = _catalog(source_key or None)
    rows = graph.search(query, by)
    page_rows, page, pages, total = _page(rows, request.args.get("page", 1, type=int), 30)
    return render_template(
        "chemistry/reactions.html",
        reactions=page_rows,
        sources=sources,
        query=query,
        by=by,
        selected_source=selected_source or "",
        page=page,
        pages=pages,
        total=total,
    )


@chemistry_bp.get("/<int:reagent_id>")
def detail(reagent_id: int):
    source_key = request.args.get("source", "").strip()[:80]
    sources, selected_source, graph = _catalog(source_key or None)
    reagent = graph.reagent(reagent_id)
    if reagent is None:
        abort(404)
    extra = reagent.extra_data if isinstance(reagent.extra_data, dict) else {}
    recipes = graph.recipes_for(reagent_id)
    tree = graph.tree(reagent_id)
    return render_template(
        "chemistry/detail.html",
        reagent=reagent,
        extra=extra,
        effect_data=present_effects(reagent, {
            item.upstream_id: item.name
            for item in graph.reagents().values()
            if item.upstream_id
        }),
        recipes=recipes,
        tree=tree,
        sources=sources,
        selected_source=selected_source or "",
    )
