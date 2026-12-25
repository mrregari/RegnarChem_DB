from types import SimpleNamespace

from app.services.reaction_graph import GameReactionGraph


def source(source_id, key, parent=None):
    return SimpleNamespace(id=source_id, key=key, parent_key=parent)


def reagent(reagent_id, upstream_id=None, source_key="vanilla", **kwargs):
    return SimpleNamespace(
        id=reagent_id,
        upstream_id=upstream_id or f"R{reagent_id}",
        name=kwargs.pop("name", f"Item {reagent_id}"),
        source=SimpleNamespace(key=source_key),
        extra_data=kwargs.pop("extra_data", {}),
        status=kwargs.pop("status", "published"),
        fork_status=kwargs.pop("fork_status", {}),
        **kwargs,
    )


def reaction(reaction_id, product, ingredients, source_key="vanilla", **kwargs):
    return SimpleNamespace(
        id=reaction_id,
        upstream_id=f"Recipe{reaction_id}",
        name=f"Recipe {reaction_id}",
        source=SimpleNamespace(key=source_key),
        products={str(product): kwargs.pop("yield_amount", 1)},
        ingredients=ingredients,
        extra_data=kwargs.pop("extra_data", {}),
        status=kwargs.pop("status", "published"),
        fork_status=kwargs.pop("fork_status", {}),
        **kwargs,
    )


def test_shared_subtree_is_not_a_cycle():
    items = [reagent(i) for i in range(1, 5)]
    recipes = [
        reaction(1, 1, {"R2": {"amount": 1}, "R3": {"amount": 1}}),
        reaction(2, 2, {"R4": {"amount": 1}}),
        reaction(3, 3, {"R4": {"amount": 1}}),
    ]
    graph = GameReactionGraph(items, recipes)
    rows = graph.tree(1)["rows"]
    assert [row["id"] for row in rows] == [1, 2, 4, 3, 4]
    assert [row["depth"] for row in rows] == [0, 1, 2, 1, 2]
    assert "cycle" not in [row["kind"] for row in rows]


def test_cycles_depth_and_node_budget_are_bounded():
    items = [reagent(1), reagent(2)]
    recipes = [reaction(1, 1, {"R2": {"amount": 1}}), reaction(2, 2, {"R1": {"amount": 1}})]
    graph = GameReactionGraph(items, recipes)
    assert [row["kind"] for row in graph.tree(1)["rows"]] == ["recipe", "recipe", "cycle"]
    assert [row["kind"] for row in graph.tree(1, max_depth=1)["rows"]] == ["recipe", "limit"]
    result = graph.tree(1, max_nodes=1)
    assert len(result["rows"]) == 1
    assert result["truncated"] is True


def test_lineage_visibility_blocking_and_modified_state():
    sources = [source(1, "vanilla"), source(2, "fork", "vanilla")]
    items = [
        reagent(1, source_key="fork"),
        reagent(2, source_key="fork", fork_status={"fork": "blocked"}, name="PRIVATE"),
        reagent(3, source_key="vanilla", name="Visible Parent"),
        reagent(4, source_key="fork"),
    ]
    recipes = [
        reaction(1, 1, {"R2": {"amount": 1}}, source_key="fork"),
        reaction(2, 1, {"R4": {"amount": 1}}, source_key="fork", fork_status={"fork": "modified"}),
        reaction(3, 1, {"R4": {"amount": 1}}, source_key="fork", fork_status={"fork": "blocked"}),
        reaction(4, 1, {"R4": {"amount": 1}}, source_key="fork", status="draft"),
    ]
    graph = GameReactionGraph(items, recipes, sources=sources, source="fork")
    assert [row["id"] for row in graph.recipes_for(1)] == [2, 1]
    assert [row["kind"] for row in graph.tree(1, 1)["rows"]] == ["unavailable"]
    assert [row["kind"] for row in graph.tree(1, 2)["rows"]] == ["modified"]
    assert graph.search("PRIVATE", "ingredient") == []
    assert graph.search("PRIVATE", "all") == []
    assert graph.recipe(3, 1) is None
    assert graph.reagent(3).name == "Visible Parent"


def test_alternatives_multiyield_catalyst_and_conditions():
    sources = [source(1, "vanilla"), source(2, "fork", "vanilla")]
    items = [
        reagent(1, source_key="fork", name="Target"),
        reagent(2, source_key="vanilla", name="Ingredient"),
        reagent(3, source_key="vanilla", name="Dispenser", extra_data={"isDispenser": True}),
        reagent(4, source_key="fork", name="Byproduct"),
    ]
    recipes = [
        reaction(1, 1, {"R2": {"amount": 1}}, yield_amount=0),
        reaction(2, 1, {"R2": {"amount": 1}}, source_key="vanilla"),
        reaction(3, 1, {"R2": {"amount": 1}, "R3": {"amount": 2, "catalyst": True}}, source_key="fork", extra_data={"minTemp": 300, "mixer": ["ExampleMixer"]}),
    ]
    # Add a second product to the same reaction to ensure one recipe can be indexed twice.
    recipes[2].products["R4"] = 0.5
    graph = GameReactionGraph(items, recipes, sources=sources, source="fork")
    assert [row["id"] for row in graph.recipes_for(1)] == [3, 2, 1]
    assert graph.recipe(3, 4)["yield"] == 0.5
    rows = graph.tree(1)["rows"]
    assert [row["id"] for row in rows] == [1, 2, 3]
    assert rows[2]["role"] == "catalyst"
    assert rows[2]["kind"] == "obtainable"
    assert rows[2]["amount"] == 2.0
    assert rows[0]["recipe"]["conditions"] == {"min_temp": 300.0, "mixer": ["ExampleMixer"]}
    assert [row["id"] for row in graph.tree(1, recipe_id=2)["rows"]] == [1, 2]


def test_literal_case_insensitive_search_by_output_and_input():
    items = [
        reagent(1, name="Цель", extra_data={"name": "Target"}),
        reagent(2, name="Компонент", extra_data={"name": "Ingredient [A]"}),
    ]
    graph = GameReactionGraph(items, [reaction(1, 1, {"R2": {"amount": 1}})])
    assert [row["id"] for row in graph.search("ЦЕЛЬ", "product")] == [1]
    assert [row["id"] for row in graph.search("ingredient [a]", "ingredient")] == [1]
    assert graph.search("target", "ingredient") == []
    assert graph.search("%", "all") == []
