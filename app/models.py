from datetime import datetime, timezone
from sqlalchemy import UniqueConstraint
from . import db

class GameSource(db.Model):
    __tablename__ = "game_sources"
    id = db.Column(db.Integer, primary_key=True)
    key = db.Column(db.String(80), nullable=False, unique=True)
    name = db.Column(db.String(120), nullable=False)
    is_active = db.Column(db.Boolean, nullable=False, default=True)

class Reagent(db.Model):
    __tablename__ = "reagents"
    __table_args__ = (UniqueConstraint("source_id", "upstream_id", name="uq_reagent_source_upstream"),)
    id = db.Column(db.Integer, primary_key=True)
    source_id = db.Column(db.Integer, db.ForeignKey("game_sources.id"), nullable=False, index=True)
    upstream_id = db.Column(db.String(255), nullable=False)
    name = db.Column(db.String(255), nullable=False, index=True)
    description = db.Column(db.Text)
    color = db.Column(db.String(7))
    effects = db.Column(db.Text)
    extra_data = db.Column(db.JSON, nullable=False, default=dict)
    source = db.relationship(GameSource, backref="reagents")

class Reaction(db.Model):
    __tablename__ = "reactions"
    __table_args__ = (UniqueConstraint("source_id", "upstream_id", name="uq_reaction_source_upstream"),)
    id = db.Column(db.Integer, primary_key=True)
    source_id = db.Column(db.Integer, db.ForeignKey("game_sources.id"), nullable=False, index=True)
    upstream_id = db.Column(db.String(255), nullable=False)
    name = db.Column(db.String(255), nullable=False)
    product_reagent_id = db.Column(db.Integer, db.ForeignKey("reagents.id"), nullable=False)
    product_amount = db.Column(db.Float, nullable=False)
    ingredients = db.Column(db.JSON, nullable=False, default=dict)
    extra_data = db.Column(db.JSON, nullable=False, default=dict)
    source = db.relationship(GameSource, backref="reactions")
    product = db.relationship(Reagent)

class Rating(db.Model):
    __tablename__ = "ratings"
    __table_args__ = (UniqueConstraint("target_type", "target_id", "device_hash", name="uq_rating_device_target"),)
    id = db.Column(db.Integer, primary_key=True)
    target_type = db.Column(db.String(40), nullable=False)
    target_id = db.Column(db.String(120), nullable=False)
    device_hash = db.Column(db.String(64), nullable=False)
    value = db.Column(db.Integer, nullable=False)
    created_at = db.Column(db.DateTime, nullable=False, default=lambda: datetime.now(timezone.utc))
