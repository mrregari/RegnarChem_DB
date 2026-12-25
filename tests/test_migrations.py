from sqlalchemy import inspect

from app import db


def test_alembic_initial_migration_creates_expected_schema(app):
    with app.app_context():
        inspector = inspect(db.engine)
        tables = set(inspector.get_table_names())
        assert {
            "alembic_version", "game_sources", "reagents", "reactions",
            "catalog_snapshots", "ratings",
        } <= tables
        reagent_constraints = inspector.get_unique_constraints("reagents")
        assert any(
            constraint["column_names"] == ["source_id", "upstream_id"]
            for constraint in reagent_constraints
        )
