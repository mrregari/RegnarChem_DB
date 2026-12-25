from types import SimpleNamespace

from app.services.mixture_dose import MixtureDose


def reagent(reagent_id, effects, extra_data, **kwargs):
    return SimpleNamespace(
        id=reagent_id,
        name=kwargs.get("name", f"Fixture {reagent_id}"),
        effects=effects,
        extra_data=extra_data,
        fork_status=kwargs.get("fork_status", {}),
        source=SimpleNamespace(key=kwargs.get("source", "vanilla")),
    )


def test_dose_uses_ratios_and_excludes_conditional_or_other_path_effects():
    a = reagent(
        1,
        "[Bloodstream] Heals Brute 2; [Bloodstream] Deals Poison 1; "
        "[Bloodstream] Heals Burn 5 (if MetabolizerTypeCondition); [Digestion] Heals Burn 4",
        {"metabolismPaths": ["Bloodstream", "Digestion"], "metabolismRate": 0.5, "overdose": 4},
    )
    b = reagent(2, "[Bloodstream] Heals Brute 1", {"metabolismPaths": ["Bloodstream"]})
    result = MixtureDose.estimate(
        [{"reagent_id": 1, "ratio": 3}, {"reagent_id": 2, "ratio": 1}], {1: a, 2: b}, 4, "vanilla"
    )
    assert [row["amount"] for row in result["components"]] == [3.0, 1.0]
    assert result["components"][0]["cycles"] == 6.0
    assert len(result["components"][0]["excluded_effects"]) == 2
    assert result["components"][0]["thresholds"]["overdose"]["reached"] is False
    summary = {row["kind"]: row["amount"] for row in result["summary"][0]["effects"]}
    assert summary == {"healing": 14.0, "damage": 6.0}


def test_modified_fork_does_not_invent_numerical_effects():
    item = reagent(
        1, "[Bloodstream] Heals Brute 2", {"metabolismPaths": ["Bloodstream"]},
        fork_status={"fork": "modified"}, source="fork",
    )
    result = MixtureDose.estimate([{"reagent_id": 1, "ratio": 1}], {1: item}, 5, "fork")
    assert result["components"][0]["rate"] is None
    assert result["summary"] == []
    assert len(result["components"][0]["excluded_effects"]) == 1
