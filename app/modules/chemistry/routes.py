from flask import Blueprint, render_template, request
from sqlalchemy import or_
from ...models import GameSource, Reagent

chemistry_bp = Blueprint("chemistry", __name__, url_prefix="/chemistry")

@chemistry_bp.get("/")
def index():
    query = request.args.get("q", "").strip()[:100]
    source_key = request.args.get("source", "").strip()[:80]
    statement = Reagent.query.join(GameSource).filter(GameSource.is_active.is_(True))
    if query:
        pattern = f"%{query}%"
        statement = statement.filter(or_(Reagent.name.ilike(pattern), Reagent.description.ilike(pattern)))
    if source_key:
        statement = statement.filter(GameSource.key == source_key)
    reagents = statement.order_by(Reagent.name).limit(60).all()
    sources = GameSource.query.filter_by(is_active=True).order_by(GameSource.name).all()
    return render_template("chemistry/index.html", reagents=reagents, sources=sources,
                           query=query, selected_source=source_key)
