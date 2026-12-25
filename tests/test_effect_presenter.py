from types import SimpleNamespace

from app.services.effect_presenter import build, for_reagent, parse


def test_translates_metabolic_healing_damage_chance_and_conditions():
    result = parse("[Bloodstream] Deals Poison 0.1 (if Ethanol > 15u, MetabolizerTypeCondition) @4%")
    assert result["section"] == "body"
    assert result["text"] == "Наносит: токсины 0,1"
    assert result["chance"] == "шанс 4%"
    assert result["conditions"] == ["Ethanol больше 15 ед.", "зависит от типа метаболизма"]


def test_translates_multiple_heal_types_and_adds_reagent_name():
    result = parse("[Digestion] Heals Brute 3 (even) Heals Burn 1.25")
    assert result["text"] == "Лечит: физический урон 3 (равномерно), ожоги 1,25"
    added = parse("[Digestion] Adds 0.3u Ethanol", {"Ethanol": "этанол"})
    assert added["text"] == "Добавляет 0,3 ед. этанол"


def test_surface_contact_and_phase_changes():
    surface = parse("Tile: Ignites spilled reagent (x1.35 temperature)")
    assert surface["section"] == "surface"
    assert surface["text"] == "Воспламеняет разлитый реагент. Множитель температуры: ×1,35"
    contact = parse("On touch: Ignites target [Touch]")
    assert contact["section"] == "contact"
    assert contact["text"] == "Поджигает цель"
    phase = parse("Phase change: melts at 273.15K")
    assert phase["section"] == "physics"
    assert phase["text"] == "Плавится при 273,15 K"


def test_unknown_effects_are_preserved_verbatim():
    result = build(["[Bloodstream] Effect: SomeNewMechanic"])
    assert result["sections"][0]["key"] == "unknown"
    assert result["sections"][0]["items"][0]["raw"] == "[Bloodstream] Effect: SomeNewMechanic"


def test_build_deduplicates_and_creates_short_damage_chips():
    result = build([
        "[Digestion] Effect: Satiate",
        "[Digestion] Effect: Satiate",
        "[Bloodstream] Deals Poison 0.1",
        "[Digestion] Heals Burn 3",
        "[Digestion] Adds 0.3u Ethanol",
    ], {"Ethanol": "этанол"})
    assert result["total"] == 4
    chips = [item["chip"] for item in result["summary"]]
    assert "+0,1 Токсины" in chips
    assert "−3 Ожоги" in chips
    assert "+0,3 ед. Этанол" in chips


def test_reagent_effects_merge_verified_text_and_structured_plant_effects():
    reagent = SimpleNamespace(
        extra_data={
            "verifiedMechanics": [{"summary": "[Digestion] Effect: Satiate"}],
            "plantEffects": [{"kind": "PlantAdjustWater", "amount": 2, "tone": "good", "text": "Chance (30%)"}],
        },
        effects="[Bloodstream] Deals Poison 1; Ботаника: old display text",
    )
    result = for_reagent(reagent)
    assert result["total"] == 2
    assert result["plant_effects"][0]["chip"] == "Вода +2 (30%)"
    assert any("токсины 1" in item["text"] for section in result["sections"] for item in section["items"])
