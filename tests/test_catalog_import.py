from app import db
from app.models import CatalogSnapshot, GameSource, Reaction, Reagent
from app.services.catalog_importer import import_catalog_payload


def sample_catalog():
    return {
        "meta": {
            "schemaVersion": "test-1",
            "generated": "2026-12-25T00:00:00Z",
            "forks": {
                "vanilla": {"name": "Vanilla", "color": "#00aa00"},
                "testfork": {"name": "Test Fork", "color": "#aa0000", "parent": "vanilla"},
            },
        },
        "reagents": {
            "Water": {"id": "Water", "source": "vanilla", "name": "Water", "desc": "Base liquid", "isBase": True},
            "WaterFork": {"id": "Water", "source": "testfork", "name": "Fork Water", "desc": "Different fork value"},
        },
        "reactions": {
            "WaterBreakdown": {
                "id": "WaterBreakdown", "source": "vanilla",
                "reactants": {"Water": {"amount": 10, "catalyst": False}},
                "products": {"Hydrogen": 2, "Oxygen": 1},
                "minTemp": 280, "maxTemp": 350, "mixer": ["Heater"],
            }
        },
        "plants": {"kept": True},
    }


def test_catalog_import_keeps_fork_specific_rows_and_all_products(app):
    with app.app_context():
        result = import_catalog_payload(sample_catalog())
        assert result == {"sources": 2, "reagents": 2, "reactions": 1}
        rows = Reagent.query.join(GameSource).order_by(GameSource.key).all()
        assert [(row.source.key, row.upstream_id, row.name) for row in rows] == [
            ("testfork", "WaterFork", "Fork Water"),
            ("vanilla", "Water", "Water"),
        ]
        reaction = Reaction.query.one()
        assert reaction.products == {"Hydrogen": 2, "Oxygen": 1}
        assert reaction.ingredients["Water"]["amount"] == 10
        snapshot = db.session.get(CatalogSnapshot, 1)
        assert snapshot.payload["plants"] == {"kept": True}


def test_catalog_import_is_idempotent_and_removes_stale_rows(app):
    with app.app_context():
        payload = sample_catalog()
        import_catalog_payload(payload)
        payload["reagents"].pop("WaterFork")
        payload["meta"]["forks"].pop("testfork")
        import_catalog_payload(payload)
        assert Reagent.query.count() == 1
        assert Reaction.query.count() == 1
        assert GameSource.query.filter_by(key="vanilla").count() == 1


def test_invalid_empty_catalog_does_not_replace_snapshot(app):
    with app.app_context():
        import_catalog_payload(sample_catalog())
        try:
            import_catalog_payload({"meta": {"forks": {}}, "reagents": {}, "reactions": {}})
        except ValueError:
            pass
        else:
            raise AssertionError("empty catalog should be rejected")
        assert Reagent.query.count() == 2
        assert db.session.get(CatalogSnapshot, 1).schema_version == "test-1"
