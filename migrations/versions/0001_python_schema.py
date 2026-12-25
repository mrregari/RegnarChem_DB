"""Initial Python schema.

Revision ID: 0001_python_schema
Revises:
Create Date: 2026-12-25
"""
from alembic import op
import sqlalchemy as sa

revision = "0001_python_schema"
down_revision = None
branch_labels = None
depends_on = None


def upgrade() -> None:
    op.create_table(
        "game_sources",
        sa.Column("id", sa.Integer(), nullable=False),
        sa.Column("key", sa.String(length=80), nullable=False),
        sa.Column("name", sa.String(length=160), nullable=False),
        sa.Column("color", sa.String(length=16), nullable=True),
        sa.Column("parent_key", sa.String(length=80), nullable=True),
        sa.Column("extra_data", sa.JSON(), nullable=False),
        sa.Column("is_active", sa.Boolean(), nullable=False),
        sa.PrimaryKeyConstraint("id"),
        sa.UniqueConstraint("key"),
    )
    op.create_index("ix_game_sources_parent_key", "game_sources", ["parent_key"], unique=False)

    op.create_table(
        "reagents",
        sa.Column("id", sa.Integer(), nullable=False),
        sa.Column("source_id", sa.Integer(), nullable=False),
        sa.Column("upstream_id", sa.String(length=255), nullable=False),
        sa.Column("name", sa.String(length=255), nullable=False),
        sa.Column("name_ru", sa.String(length=255), nullable=True),
        sa.Column("category", sa.String(length=120), nullable=True),
        sa.Column("description", sa.Text(), nullable=True),
        sa.Column("color", sa.String(length=16), nullable=True),
        sa.Column("effects", sa.Text(), nullable=True),
        sa.Column("is_base", sa.Boolean(), nullable=False),
        sa.Column("is_dispenser", sa.Boolean(), nullable=False),
        sa.Column("extra_data", sa.JSON(), nullable=False),
        sa.ForeignKeyConstraint(["source_id"], ["game_sources.id"]),
        sa.PrimaryKeyConstraint("id"),
        sa.UniqueConstraint("source_id", "upstream_id", name="uq_reagent_source_upstream"),
    )
    op.create_index("ix_reagents_source_id", "reagents", ["source_id"], unique=False)
    op.create_index("ix_reagents_name", "reagents", ["name"], unique=False)
    op.create_index("ix_reagents_category", "reagents", ["category"], unique=False)

    op.create_table(
        "reactions",
        sa.Column("id", sa.Integer(), nullable=False),
        sa.Column("source_id", sa.Integer(), nullable=False),
        sa.Column("upstream_id", sa.String(length=255), nullable=False),
        sa.Column("name", sa.String(length=255), nullable=False),
        sa.Column("ingredients", sa.JSON(), nullable=False),
        sa.Column("products", sa.JSON(), nullable=False),
        sa.Column("min_temp", sa.Float(), nullable=True),
        sa.Column("max_temp", sa.Float(), nullable=True),
        sa.Column("mixers", sa.JSON(), nullable=False),
        sa.Column("effects", sa.Text(), nullable=True),
        sa.Column("extra_data", sa.JSON(), nullable=False),
        sa.ForeignKeyConstraint(["source_id"], ["game_sources.id"]),
        sa.PrimaryKeyConstraint("id"),
        sa.UniqueConstraint("source_id", "upstream_id", name="uq_reaction_source_upstream"),
    )
    op.create_index("ix_reactions_source_id", "reactions", ["source_id"], unique=False)

    op.create_table(
        "catalog_snapshots",
        sa.Column("id", sa.Integer(), nullable=False),
        sa.Column("schema_version", sa.String(length=32), nullable=False),
        sa.Column("generated_at", sa.String(length=40), nullable=True),
        sa.Column("payload", sa.JSON(), nullable=False),
        sa.Column("updated_at", sa.DateTime(timezone=True), nullable=False),
        sa.PrimaryKeyConstraint("id"),
    )

    op.create_table(
        "ratings",
        sa.Column("id", sa.Integer(), nullable=False),
        sa.Column("target_type", sa.String(length=40), nullable=False),
        sa.Column("target_id", sa.String(length=120), nullable=False),
        sa.Column("device_hash", sa.String(length=64), nullable=False),
        sa.Column("value", sa.Integer(), nullable=False),
        sa.Column("created_at", sa.DateTime(timezone=True), nullable=False),
        sa.PrimaryKeyConstraint("id"),
        sa.UniqueConstraint("target_type", "target_id", "device_hash", name="uq_rating_device_target"),
    )


def downgrade() -> None:
    op.drop_table("ratings")
    op.drop_table("catalog_snapshots")
    op.drop_index("ix_reactions_source_id", table_name="reactions")
    op.drop_table("reactions")
    op.drop_index("ix_reagents_category", table_name="reagents")
    op.drop_index("ix_reagents_name", table_name="reagents")
    op.drop_index("ix_reagents_source_id", table_name="reagents")
    op.drop_table("reagents")
    op.drop_index("ix_game_sources_parent_key", table_name="game_sources")
    op.drop_table("game_sources")
