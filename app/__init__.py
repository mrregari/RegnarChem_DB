import os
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
    app.register_blueprint(chemistry_bp)
    app.register_blueprint(feedback_bp)

    @app.cli.command("init-db")
    def init_db():
        """Создать таблицы новой Python-версии."""
        db.create_all()
        print("База данных инициализирована.")

    @app.get("/")
    def index():
        return render_template("index.html")

    @app.get("/health")
    def health():
        return {"status": "ok"}

    return app
