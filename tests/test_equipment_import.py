import pytest

from app import db
from app.models import EquipmentItem, EquipmentSnapshot, GameSource
from app.services.equipment_importer import import_equipment_payload


def payload():
    items = [
        {"source_fork": "vanilla", "source_name": "Vanilla", "prototype_id": "ItemA", "name": "Предмет A", "category": "equipment", "components": {"Item": {"size": "Small"}}},
        {"source_fork": "fork", "source_name": "Fork", "prototype_id": "ItemA", "name": "Предмет A Fork", "category": "equipment", "components": {"Item": {"size": "Large"}}},
    ]
    return {
        "schema_version": 1,
        "generated_at": "2026-12-25T00:00:00Z",
        "items": items,
        "reports": [
            {"fork": "vanilla", "name": "Vanilla", "files": 1, "items": 1, "failed_files": 0, "truncated": False},
            {"fork": "fork", "name": "Fork", "files": 1, "items": 1, "failed_files": 0, "truncated": False},
        ],
    }


def test_equipment_import_preserves_fork_variants_and_is_idempotent(app):
    with app.app_context():
        result = import_equipment_payload(payload(), {"vanilla", "fork"})
        assert result["sources"] == 2
        assert result["items"] == 2
        assert EquipmentItem.query.count() == 2
        assert EquipmentItem.query.filter_by(prototype_id="ItemA").count() == 2
        assert len({row.content_hash for row in EquipmentItem.query.all()}) == 2
        assert db.session.get(EquipmentSnapshot, 1).payload["generated_at"] == "2026-12-25T00:00:00Z"
        import_equipment_payload(payload(), {"vanilla", "fork"})
        assert EquipmentItem.query.count() == 2


def test_equipment_import_refuses_partial_reports_and_bad_duplicates(app):
    with app.app_context():
        broken = payload()
        broken["reports"][1]["failed_files"] = 1
        with pytest.raises(ValueError):
            import_equipment_payload(broken, {"vanilla", "fork"})
        duplicated = payload()
        duplicated["items"].append(dict(duplicated["items"][0]))
        with pytest.raises(ValueError):
            import_equipment_payload(duplicated, {"vanilla", "fork"})
        assert EquipmentItem.query.count() == 0


def test_equipment_import_removes_stale_items_only_after_complete_export(app):
    with app.app_context():
        first = payload()
        import_equipment_payload(first, {"vanilla", "fork"})
        second = payload()
        second["items"] = second["items"][:1]
        second["reports"][1]["items"] = 0
        import_equipment_payload(second, {"vanilla", "fork"})
        assert EquipmentItem.query.count() == 1
        assert EquipmentItem.query.filter_by(source_fork="vanilla").count() == 1
        assert GameSource.query.filter_by(key="fork").one().is_active is True
