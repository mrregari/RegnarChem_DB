from flask import template_rendered

from app import db
from app.models import EquipmentItem, GameSource
from app.services.equipment_importer import import_equipment_payload


def seed_equipment(app):
    payload = {
        "schema_version": 1,
        "generated_at": "2026-12-25T00:00:00Z",
        "items": [
            {"source_fork": "vanilla", "source_name": "Vanilla", "prototype_id": "ArmorVest", "name": "Бронежилет", "category": "armor", "components": {"Armor": {"modifiers": [{"type": "Blunt", "value": 0.5}]}}},
            {"source_fork": "fork", "source_name": "Test Fork", "prototype_id": "ArmorVest", "name": "Бронежилет Mk II", "category": "armor", "components": {"Armor": {"modifiers": [{"type": "Blunt", "value": 0.3}]}}},
            {"source_fork": "vanilla", "source_name": "Vanilla", "prototype_id": "Crowbar", "name": "Монтировка", "category": "tools", "components": {"Item": {"size": "Small"}}},
            {"source_fork": "other", "source_name": "Other Fork", "prototype_id": "Sword", "name": "Меч", "category": "weapons", "components": {"MeleeWeapon": {"damage": 10}}},
        ],
        "reports": [
            {"fork": "vanilla", "name": "Vanilla", "files": 1, "items": 2, "failed_files": 0, "truncated": False},
            {"fork": "fork", "name": "Test Fork", "files": 1, "items": 1, "failed_files": 0, "truncated": False},
            {"fork": "other", "name": "Other Fork", "files": 1, "items": 1, "failed_files": 0, "truncated": False},
        ],
    }
    with app.app_context():
        import_equipment_payload(payload, {"vanilla", "fork", "other"})
        db.session.remove()


def test_equipment_directory_and_detail_render(client, app):
    seed_equipment(app)
    response = client.get("/equipment")
    assert response.status_code == 200
    assert "Бронежилет".encode() in response.data
    detail = client.get("/equipment/1")
    assert detail.status_code == 200
    assert "Armor".encode() in detail.data


def test_equipment_source_filter_shows_fork_lineage_only(client, app):
    seed_equipment(app)
    response = client.get("/equipment?source=fork")
    assert response.status_code == 200
    assert "Бронежилет Mk II".encode() in response.data
    assert "Монтировка".encode() in response.data
    assert "Меч".encode() not in response.data


def test_equipment_directory_collapses_equal_content_across_forks(client, app):
    payload = {
        "schema_version": 1,
        "generated_at": "2026-12-25T00:00:00Z",
        "items": [
            {"source_fork": "vanilla", "source_name": "Vanilla", "prototype_id": "Same", "name": "Same Item", "components": {"Item": {"size": "Small"}}},
            {"source_fork": "fork", "source_name": "Fork", "prototype_id": "Same", "name": "Same Item", "components": {"Item": {"size": "Small"}}},
        ],
        "reports": [
            {"fork": "vanilla", "name": "Vanilla", "files": 1, "items": 1, "failed_files": 0, "truncated": False},
            {"fork": "fork", "name": "Fork", "files": 1, "items": 1, "failed_files": 0, "truncated": False},
        ],
    }
    # The app fixture already provides an application context. Import and
    # request must share it, just as a normal Flask request does.
    import_equipment_payload(payload, {"vanilla", "fork"})
    rows = EquipmentItem.query.order_by(EquipmentItem.source_fork).all()
    assert len(rows) == 2
    assert rows[0].content_hash == rows[1].content_hash
    assert {row.source_fork for row in rows} == {"vanilla", "fork"}
    assert GameSource.query.filter_by(is_active=True).count() == 2
    assert EquipmentItem.query.join(GameSource).filter(GameSource.is_active.is_(True)).count() == 2

    rendered = {}
    def capture(sender, template, context, **extra):
        if template.name == "equipment/index.html":
            rendered.update(context)

    template_rendered.connect(capture, app)
    try:
        response = client.get("/equipment")
    finally:
        template_rendered.disconnect(capture, app)
    assert response.status_code == 200
    assert rendered.get("_debug_raw_count") == 2, rendered
    assert rendered.get("_debug_group_count") == 1, rendered
    assert rendered.get("total") == 1, rendered
    assert len(rendered.get("cards", [])) == 1, rendered
    assert rendered["cards"][0]["copies"] == 2, rendered
    assert "совпадает в 2 форках".encode() in response.data
    assert response.data.count("Same Item".encode()) == 1
