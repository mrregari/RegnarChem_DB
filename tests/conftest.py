import pytest
from sqlalchemy import inspect

from app import create_app, db
from app.services.migration_runner import upgrade_database


@pytest.fixture()
def app():
    app = create_app({
        "TESTING": True,
        "SECRET_KEY": "test",
        "DEVICE_TOKEN_SECRET": "test-device",
        "SQLALCHEMY_DATABASE_URI": "sqlite://",
    })
    with app.app_context():
        upgrade_database(app)
        yield app
        db.session.remove()
        db.drop_all()
        db.engine.dispose()


@pytest.fixture()
def client(app):
    return app.test_client()
