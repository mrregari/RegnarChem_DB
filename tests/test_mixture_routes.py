from app.services.catalog_importer import import_catalog_payload


def setup_catalog(app):
    from app import db
    payload = {
        "meta": {"schemaVersion": "test", "forks": {"vanilla": {"name": "Vanilla"}}},
        "reagents": {
            "Salt": {"source": "vanilla", "name": "Salt", "isDispenser": True},
            "Target": {"source": "vanilla", "name": "Target"},
        },
        "reactions": {
            "MakeTarget": {"source": "vanilla", "name": "Make Target", "reactants": {"Salt": {"amount": 2}}, "products": {"Target": 1}}
        },
    }
    with app.app_context():
        import_catalog_payload(payload)
        db.session.remove()


def test_mixture_builder_calculates_base_ingredients(client, app):
    setup_catalog(app)
    response = client.post("/mixture-builder/", data={
        "source": "vanilla", "total_volume": "4", "dose_volume": "1",
        "reagent_id": "2", "ratio": "1",
    })
    assert response.status_code == 200
    assert "План на 4.0".encode() in response.data
    assert b"Salt" in response.data
    assert b"8.0" in response.data


def test_mixture_builder_rejects_bad_target_ratio(client, app):
    setup_catalog(app)
    response = client.post("/mixture-builder/", data={
        "source": "vanilla", "total_volume": "4",
        "reagent_id": "2", "ratio": "0",
    })
    assert response.status_code == 400
    assert "Пропорции".encode() in response.data
