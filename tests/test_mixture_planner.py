from types import SimpleNamespace

import pytest

from app.services.mixture_planner import MixturePlanner


def source(key, parent=None):
    return SimpleNamespace(key=key, parent_key=parent)


def reagent(reagent_id, source_key="vanilla", *, dispenser=False, effects="", extra=None):
    return SimpleNamespace(
        id=reagent_id, upstream_id=f"R{reagent_id}", name=f"Reagent {reagent_id}",
        source=SimpleNamespace(key=source_key), is_dispenser=dispenser,
        effects=effects, extra_data=extra or {}, status="published", fork_status={},
    )


def reaction(reaction_id, product, ingredients, *, source_key="vanilla", yield_amount=1, extra=None):
    return SimpleNamespace(
        id=reaction_id, upstream_id=f"RX{reaction_id}", name=f"Recipe {reaction_id}",
        source=SimpleNamespace(key=source_key), products={f"R{product}": yield_amount},
        ingredients=ingredients, extra_data=extra or {}, status="published", fork_status={},
    )


def test_plan_scales_consumed_inputs_but_not_catalysts():
    reagents = [
        reagent(1, dispenser=False),
        reagent(2, dispenser=True),
        reagent(3, dispenser=True),
    ]
    reactions = [reaction(1, 1, {
        "R2": {"amount": 2, "catalyst": False},
        "R3": {"amount": 3, "catalyst": True},
    }, yield_amount=2, extra={"minTemp": 300, "mixer": ["Heater"]})]
    planner = MixturePlanner(reagents, reactions, [source("vanilla")])
    result = planner.plan([{"reagent_id": 1, "ratio": 1}], total_volume=4)
    assert result["components"][0]["amount"] == 4
    assert result["components"][0]["tree"]["children"][0]["amount"] == 4
    assert result["components"][0]["tree"]["catalysts"][0]["amount"] == 3
    assert result["base_ingredients"][0]["amount"] == 4
    assert result["catalyst_requirements"][0]["amount"] == 3
    assert result["catalyst_base_ingredients"] == []
    assert result["components"][0]["tree"]["requirements"] == {"min_temp": 300.0, "mixer": ["Heater"]}


def test_planner_selects_lower_cost_alternative_and_reports_cycles():
    reagents = [
        reagent(1), reagent(2), reagent(3, dispenser=True),
    ]
    reactions = [
        reaction(1, 1, {"R2": {"amount": 1}}),
        reaction(2, 1, {"R3": {"amount": 1}}),
        reaction(3, 2, {"R1": {"amount": 1}}),
    ]
    planner = MixturePlanner(reagents, reactions, [source("vanilla")])
    result = planner.plan([{"reagent_id": 1, "ratio": 1}], total_volume=2)
    tree = result["components"][0]["tree"]
    assert tree["recipe"] == "Recipe 2"
    assert tree["alternatives"] == 1
    cycle_planner = MixturePlanner(reagents[:2], [reactions[0], reactions[2]], [source("vanilla")])
    cycle = cycle_planner.plan([{"reagent_id": 1, "ratio": 1}], total_volume=2)
    assert any("цикл" in warning.casefold() for warning in cycle["warnings"])


def test_planner_validates_targets_volume_and_ratios():
    planner = MixturePlanner([reagent(1)], [], [source("vanilla")])
    with pytest.raises(ValueError):
        planner.plan([], total_volume=1)
    with pytest.raises(ValueError):
        planner.plan([{"reagent_id": 1, "ratio": 1}], total_volume=0)
    with pytest.raises(ValueError):
        planner.plan([{"reagent_id": 1, "ratio": 0}], total_volume=1)
    with pytest.raises(ValueError):
        planner.plan([{"reagent_id": 2, "ratio": 1}], total_volume=1)


def test_modified_fork_recipe_is_not_used_for_exact_plan():
    from types import SimpleNamespace

    reagents = [reagent(1, source_key="fork"), reagent(2, source_key="fork", dispenser=True)]
    recipes = [reaction(1, 1, {"R2": {"amount": 1}}, source_key="fork", extra={"minTemp": 300})]
    recipes[0].fork_status = {"fork": "modified"}
    planner = MixturePlanner(reagents, recipes, [source("vanilla"), source("fork", "vanilla")], "fork")
    result = planner.plan([{"reagent_id": 1, "ratio": 1}], total_volume=2)
    assert result["components"][0]["tree"]["kind"] == "missing"
    assert any("не найден рецепт" in warning.casefold() for warning in result["warnings"])
