import json
from pathlib import Path

from app import db
from app.models import CatalogSnapshot, GameSource, Reaction, Reagent
from app.services.catalog_importer import import_catalog_payload


def test_committed_legacy_catalog_imports_without_losing_fork_variants(app):
    catalog_path = Path(__file__).resolve().parents[1] / "data" / "catalog.json"
    with catalog_path.open("r", encoding="utf-8") as handle:
        payload = json.load(handle)

    with app.app_context():
        result = import_catalog_payload(payload)
        assert result["sources"] >= 20
        assert result["reagents"] >= 1500
        assert result["reactions"] >= 1200
        assert GameSource.query.filter_by(is_active=True).count() >= 20
        assert Reagent.query.count() == result["reagents"]
        assert Reaction.query.count() == result["reactions"]

        snapshot = db.session.get(CatalogSnapshot, 1)
        assert snapshot is not None
        assert snapshot.payload["meta"]["schemaVersion"] == payload["meta"]["schemaVersion"]
        assert snapshot.payload["plants"] == payload["plants"]

        # The export contains independent records from multiple source forks.
        source_record_count = db.session.query(Reagent.source_id).distinct().count()
        assert source_record_count > 1
