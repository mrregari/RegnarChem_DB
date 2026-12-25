from flask import Blueprint, render_template, request
from sqlalchemy.orm import joinedload

from ...models import GameSource, Reaction, Reagent
from ...services.mixture_planner import MixturePlanner

mixture_bp = Blueprint("mixture", __name__, url_prefix="/mixture-builder")


def _catalog(source_key: str | None):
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
    return sources, selected, reagents, reactions


@mixture_bp.route("/", methods=["GET", "POST"], strict_slashes=False)
def index():
    source_value = request.values.get("source", "").strip()[:80]
    sources, selected_source, reagents, reactions = _catalog(source_value or None)
    planner = MixturePlanner(reagents, reactions, sources=sources, source=selected_source)
    visible_reagents = list(planner.graph.reagents().values())
    visible_reagents.sort(key=lambda item: (str(item.name).casefold(), int(item.id)))

    result = None
    error = None
    form_targets = []
    total_volume = request.values.get("total_volume", "100")
    dose_volume = request.values.get("dose_volume", "")
    if request.method == "POST":
        ids = request.form.getlist("reagent_id")
        ratios = request.form.getlist("ratio")
        try:
            if len(ids) == 0 or len(ids) > 20 or len(ids) != len(ratios):
                raise ValueError("Добавьте от 1 до 20 целевых реагентов.")
            form_targets = [
                {"reagent_id": int(reagent_id), "ratio": float(ratio)}
                for reagent_id, ratio in zip(ids, ratios)
            ]
            volume = float(total_volume)
            dose = float(dose_volume) if dose_volume.strip() else None
            if volume > 100000:
                raise ValueError("Общий объём не должен превышать 100000 игровых единиц.")
            if dose is not None and (dose <= 0 or dose > volume):
                raise ValueError("Объём порции должен быть больше нуля и не превышать общий объём.")
            result = planner.plan(form_targets, volume, dose)
        except (ValueError, TypeError, OverflowError) as exc:
            error = str(exc) or "Не удалось построить план смеси. Проверьте введённые значения."
    else:
        form_targets = [{"reagent_id": "", "ratio": "1"}]

    return render_template(
        "mixture/index.html",
        sources=sources,
        selected_source=selected_source or "",
        reagents=visible_reagents,
        result=result,
        error=error,
        form_targets=form_targets,
        total_volume=total_volume,
        dose_volume=dose_volume,
    ), (400 if error else 200)
