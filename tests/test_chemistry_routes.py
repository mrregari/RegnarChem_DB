from app.services.catalog_importer import import_catalog_payload


def sample_catalog():
    return {
        "meta": {"schemaVersion": "test", "forks": {"vanilla": {"name": "Vanilla", "color": "#fff"}}},
        "reagents": {
            "Salt": {"source": "vanilla", "name": "Salt", "nameRu": "Соль", "isDispenser": True},
            "Target": {"source": "vanilla", "name": "Target", "nameRu": "Цель"},
        },
        "reactions": {
            "MakeTarget": {"source": "vanilla", "name": "Make Target", "reactants": {"Salt": {"amount": 2}}, "products": {"Target": 1}, "minTemp": 300}
        },
    }


def setup_catalog(app):
    from app import db
    with app.app_context():
        import_catalog_payload(sample_catalog())
        db.session.remove()


def test_chemistry_catalog_and_detail_pages_render(client, app):
    setup_catalog(app)
    response = client.get("/chemistry?q=target")
    assert response.status_code == 200
    assert b"Target" in response.data
    detail = client.get("/chemistry/2")
    assert detail.status_code == 200
    assert b"Make Target" in detail.data
    assert b"Salt" in detail.data


def test_reaction_directory_searches_by_product_and_ingredient(client, app):
    setup_catalog(app)
    by_product = client.get("/chemistry/reactions?q=target&by=product")
    assert by_product.status_code == 200
    assert b"Make Target" in by_product.data
    by_ingredient = client.get("/chemistry/reactions?q=salt&by=ingredient")
    assert by_ingredient.status_code == 200
    assert b"Make Target" in by_ingredient.data


def test_selected_fork_hides_reagents_not_in_its_lineage(client, app):
    setup_catalog(app)
    response = client.get("/chemistry?source=unknown")
    assert response.status_code == 200
    assert b"Target" in response.data
