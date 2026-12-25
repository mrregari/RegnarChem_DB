import json
import os
from pathlib import Path

import click
from flask import Flask, render_template
from flask_sqlalchemy import SQLAlchemy

db = SQLAlchemy()


def create_app(test_config=None):
    app = Flask(__name__)
    app.config.update(
        SECRET_KEY=os.getenv("SECRET_KEY", "local-dev-key-change-me"),
        SQLALCHEMY_DATABASE_URI=os.getenv("DATABASE_URL", "sqlite:///regnarchem.db"),
        SQLALCHEMY_TRACK_MODIFICATIONS=False,
        DEVICE_TOKEN_SECRET=os.getenv("DEVICE_TOKEN_SECRET", os.getenv("SECRET_KEY", "local-dev-key-change-me")),
        DEBUG=os.getenv("FLASK_DEBUG", "0") == "1",
    )
    if test_config:
        app.config.update(test_config)
    db.init_app(app)

    from . import models  # noqa: F401
    from .modules.chemistry.routes import chemistry_bp
    from .modules.feedback.routes import feedback_bp
    from .modules.mixture.routes import mixture_bp
    from .modules.equipment.routes import equipment_bp
    app.register_blueprint(chemistry_bp)
    app.register_blueprint(feedback_bp)
    app.register_blueprint(mixture_bp)
    app.register_blueprint(equipment_bp)

    @app.cli.command("db-upgrade")
    def db_upgrade():
        """Применить все миграции схемы базы данных."""
        from .services.migration_runner import upgrade_database
        try:
            upgrade_database(app)
        except Exception as exc:
            raise click.ClickException(f"Не удалось обновить схему БД: {exc}") from exc
        click.echo("Миграции базы данных применены.")

    @app.cli.command("init-db")
    def init_db():
        """Совместимый псевдоним команды db-upgrade."""
        from .services.migration_runner import upgrade_database
        try:
            upgrade_database(app)
        except Exception as exc:
            raise click.ClickException(f"Не удалось инициализировать БД: {exc}") from exc
        click.echo("База данных инициализирована.")

    @app.cli.command("import-equipment")
    @click.argument("equipment_path", required=False, type=click.Path(path_type=Path))
    def import_equipment_command(equipment_path=None):
        """Импортировать полный data/equipment-items.json в БД."""
        from .services.equipment_importer import import_equipment_payload

        path = equipment_path or (Path(app.root_path).parent / "data" / "equipment-items.json")
        if not path.is_file():
            raise click.ClickException(f"Файл каталога экипировки не найден: {path}")
        try:
            with path.open("r", encoding="utf-8") as handle:
                payload = json.load(handle)
            result = import_equipment_payload(payload)
        except (OSError, json.JSONDecodeError, ValueError, RuntimeError) as exc:
            raise click.ClickException(str(exc)) from exc
        click.echo(
            f"Импортировано: {result['items']} предметов из {result['sources']} форков; "
            f"добавлено {result['inserted']}, обновлено {result['updated']}, удалено {result['removed']}."
        )

    @app.cli.command("import-catalog")
    @click.argument("catalog_path", required=False, type=click.Path(path_type=Path))
    def import_catalog_command(catalog_path=None):
        """Импортировать data/catalog.json в базу данных."""
        from .services.catalog_importer import import_catalog_payload

        path = catalog_path or (Path(app.root_path).parent / "data" / "catalog.json")
        if not path.is_file():
            raise click.ClickException(f"Файл каталога не найден: {path}")
        try:
            with path.open("r", encoding="utf-8") as handle:
                payload = json.load(handle)
            result = import_catalog_payload(payload)
        except (OSError, json.JSONDecodeError, ValueError) as exc:
            raise click.ClickException(str(exc)) from exc
        click.echo(
            f"Импорт завершён: {result['sources']} источников, "
            f"{result['reagents']} реагентов, {result['reactions']} реакций."
        )

    @app.get("/")
    def index():
        return render_template("index.html")

    @app.get("/health")
    def health():
        return {"status": "ok"}

    return app
