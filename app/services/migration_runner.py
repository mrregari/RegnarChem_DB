from pathlib import Path

from alembic import command
from alembic.config import Config

from .. import db


def upgrade_database(app) -> None:
    """Apply all committed Alembic migrations using the application's DB engine."""
    root = Path(app.root_path).parent
    config = Config(str(root / "alembic.ini"))
    config.set_main_option("script_location", str(root / "migrations"))
    with app.app_context():
        with db.engine.begin() as connection:
            config.attributes["connection"] = connection
            command.upgrade(config, "head")
