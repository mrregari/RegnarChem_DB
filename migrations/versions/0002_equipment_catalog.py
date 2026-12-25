"""Read-only multi-fork equipment catalog.

Revision ID: 0002_equipment_catalog
Revises: 0001_python_schema
Create Date: 2026-12-25
"""
from alembic import op
import sqlalchemy as sa

revision = "0002_equipment_catalog"
down_revision = "0001_python_schema"
branch_labels = None
depends_on = None


def upgrade() -> None:
    op.create_table(
        "equipment_items",
        sa.Column("id", sa.Integer(), nullable=False),
        sa.Column("source_fork", sa.String(length=80), nullable=False),
        sa.Column("source_name", sa.String(length=255), nullable=True),
        sa.Column("prototype_id", sa.String(length=255), nullable=False),
        sa.Column("name", sa.String(length=255), nullable=False),
        sa.Column("name_en", sa.String(length=255), nullable=True),
        sa.Column("description", sa.Text(), nullable=True),
        sa.Column("lang", sa.String(length=8), nullable=True),
        sa.Column("content_hash", sa.String(length=40), nullable=True),
        sa.Column("category", sa.String(length=50), nullable=False),
        sa.Column("prototype_type", sa.String(length=50), nullable=False),
        sa.Column("parent_ids", sa.JSON(), nullable=False),
        sa.Column("sprite_path", sa.String(length=500), nullable=True),
        sa.Column("slots", sa.JSON(), nullable=False),
        sa.Column("tags", sa.JSON(), nullable=False),
        sa.Column("components", sa.JSON(), nullable=False),
        sa.Column("source_file", sa.String(length=500), nullable=True),
        sa.Column("source_url", sa.Text(), nullable=True),
        sa.Column("created_at", sa.DateTime(), nullable=False),
        sa.Column("updated_at", sa.DateTime(), nullable=False),
        sa.ForeignKeyConstraint(["source_fork"], ["game_sources.key"]),
        sa.PrimaryKeyConstraint("id"),
        sa.UniqueConstraint("source_fork", "prototype_id", name="uq_equipment_fork_prototype"),
    )
    op.create_index("ix_equipment_items_source_fork", "equipment_items", ["source_fork"], unique=False)
    op.create_index("ix_equipment_items_name", "equipment_items", ["name"], unique=False)
    op.create_index("ix_equipment_items_content_hash", "equipment_items", ["content_hash"], unique=False)
    op.create_index("ix_equipment_items_category", "equipment_items", ["category"], unique=False)

    op.create_table(
        "equipment_snapshots",
        sa.Column("id", sa.Integer(), nullable=False),
        sa.Column("schema_version", sa.Integer(), nullable=False),
        sa.Column("generated_at", sa.String(length=40), nullable=True),
        sa.Column("payload", sa.JSON(), nullable=False),
        sa.Column("updated_at", sa.DateTime(), nullable=False),
        sa.PrimaryKeyConstraint("id"),
    )


def downgrade() -> None:
    op.drop_table("equipment_snapshots")
    op.drop_index("ix_equipment_items_category", table_name="equipment_items")
    op.drop_index("ix_equipment_items_content_hash", table_name="equipment_items")
    op.drop_index("ix_equipment_items_name", table_name="equipment_items")
    op.drop_index("ix_equipment_items_source_fork", table_name="equipment_items")
    op.drop_table("equipment_items")
