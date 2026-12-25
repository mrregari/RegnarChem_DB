from datetime import datetime, timezone
from sqlalchemy import UniqueConstraint
from . import db


class GameSource(db.Model):
    __tablename__ = "game_sources"

    id = db.Column(db.Integer, primary_key=True)
    key = db.Column(db.String(80), nullable=False, unique=True)
    name = db.Column(db.String(160), nullable=False)
    color = db.Column(db.String(16))
    parent_key = db.Column(db.String(80), index=True)
    extra_data = db.Column(db.JSON, nullable=False, default=dict)
    is_active = db.Column(db.Boolean, nullable=False, default=True)


class Reagent(db.Model):
    __tablename__ = "reagents"
    __table_args__ = (UniqueConstraint("source_id", "upstream_id", name="uq_reagent_source_upstream"),)

    id = db.Column(db.Integer, primary_key=True)
    source_id = db.Column(db.Integer, db.ForeignKey("game_sources.id"), nullable=False, index=True)
    upstream_id = db.Column(db.String(255), nullable=False)
    name = db.Column(db.String(255), nullable=False, index=True)
    name_ru = db.Column(db.String(255))
    category = db.Column(db.String(120), index=True)
    description = db.Column(db.Text)
    color = db.Column(db.String(16))
    effects = db.Column(db.Text)
    is_base = db.Column(db.Boolean, nullable=False, default=False)
    is_dispenser = db.Column(db.Boolean, nullable=False, default=False)
    extra_data = db.Column(db.JSON, nullable=False, default=dict)
    source = db.relationship(GameSource, backref="reagents")


class Reaction(db.Model):
    __tablename__ = "reactions"
    __table_args__ = (UniqueConstraint("source_id", "upstream_id", name="uq_reaction_source_upstream"),)

    id = db.Column(db.Integer, primary_key=True)
    source_id = db.Column(db.Integer, db.ForeignKey("game_sources.id"), nullable=False, index=True)
    upstream_id = db.Column(db.String(255), nullable=False)
    name = db.Column(db.String(255), nullable=False)
    ingredients = db.Column(db.JSON, nullable=False, default=dict)
    products = db.Column(db.JSON, nullable=False, default=dict)
    min_temp = db.Column(db.Float)
    max_temp = db.Column(db.Float)
    mixers = db.Column(db.JSON, nullable=False, default=list)
    effects = db.Column(db.Text)
    extra_data = db.Column(db.JSON, nullable=False, default=dict)
    source = db.relationship(GameSource, backref="reactions")


class CatalogSnapshot(db.Model):
    """Полный исходный экспорт: сохраняет поля, которые ещё не нормализованы в таблицы."""
    __tablename__ = "catalog_snapshots"

    id = db.Column(db.Integer, primary_key=True)
    schema_version = db.Column(db.String(32), nullable=False)
    generated_at = db.Column(db.String(40))
    payload = db.Column(db.JSON, nullable=False)
    updated_at = db.Column(db.DateTime, nullable=False, default=lambda: datetime.now(timezone.utc))


class Rating(db.Model):
    __tablename__ = "ratings"
    __table_args__ = (UniqueConstraint("target_type", "target_id", "device_hash", name="uq_rating_device_target"),)

    id = db.Column(db.Integer, primary_key=True)
    target_type = db.Column(db.String(40), nullable=False)
    target_id = db.Column(db.String(120), nullable=False)
    device_hash = db.Column(db.String(64), nullable=False)
    value = db.Column(db.Integer, nullable=False)
    created_at = db.Column(db.DateTime, nullable=False, default=lambda: datetime.now(timezone.utc))


class EquipmentItem(db.Model):
    __tablename__ = "equipment_items"
    __table_args__ = (UniqueConstraint("source_fork", "prototype_id", name="uq_equipment_fork_prototype"),)

    id = db.Column(db.Integer, primary_key=True)
    source_fork = db.Column(db.String(80), db.ForeignKey("game_sources.key"), nullable=False, index=True)
    source_name = db.Column(db.String(255))
    prototype_id = db.Column(db.String(255), nullable=False)
    name = db.Column(db.String(255), nullable=False, index=True)
    name_en = db.Column(db.String(255))
    description = db.Column(db.Text)
    lang = db.Column(db.String(8))
    content_hash = db.Column(db.String(40), index=True)
    category = db.Column(db.String(50), nullable=False, default="equipment", index=True)
    prototype_type = db.Column(db.String(50), nullable=False, default="entity")
    parent_ids = db.Column(db.JSON, nullable=False, default=list)
    sprite_path = db.Column(db.String(500))
    slots = db.Column(db.JSON, nullable=False, default=list)
    tags = db.Column(db.JSON, nullable=False, default=list)
    components = db.Column(db.JSON, nullable=False, default=dict)
    source_file = db.Column(db.String(500))
    source_url = db.Column(db.Text)
    created_at = db.Column(db.DateTime, nullable=False, default=lambda: datetime.now(timezone.utc))
    updated_at = db.Column(db.DateTime, nullable=False, default=lambda: datetime.now(timezone.utc), onupdate=lambda: datetime.now(timezone.utc))
    source = db.relationship(GameSource, backref="equipment_items")


class EquipmentSnapshot(db.Model):
    __tablename__ = "equipment_snapshots"

    id = db.Column(db.Integer, primary_key=True)
    schema_version = db.Column(db.Integer, nullable=False)
    generated_at = db.Column(db.String(40))
    payload = db.Column(db.JSON, nullable=False)
    updated_at = db.Column(db.DateTime, nullable=False, default=lambda: datetime.now(timezone.utc))
