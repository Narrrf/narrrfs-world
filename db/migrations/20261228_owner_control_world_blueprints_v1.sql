-- Owner Control 3D World, Enemy AI & ABC Glyph Foundry V1 (blueprint_schema_v1).
-- Note: apply-migration-manifest.sh owns the enclosing BEGIN IMMEDIATE / COMMIT.
CREATE TABLE tbl_threejs_world_blueprints (
    row_id INTEGER PRIMARY KEY AUTOINCREMENT,
    blueprint_id TEXT NOT NULL UNIQUE,
    parent_level_id TEXT NOT NULL,
    display_title TEXT NOT NULL,
    schema_version TEXT NOT NULL DEFAULT 'blueprint_schema_v1',
    blueprint_json TEXT NOT NULL,
    enemy_standard_count INTEGER NOT NULL DEFAULT 0 CHECK (enemy_standard_count >= 0 AND enemy_standard_count <= 16),
    enemy_premium_count INTEGER NOT NULL DEFAULT 0 CHECK (enemy_premium_count >= 0 AND enemy_premium_count <= 1),
    glyph_count INTEGER NOT NULL DEFAULT 0 CHECK (glyph_count >= 0 AND glyph_count <= 24),
    is_published INTEGER NOT NULL DEFAULT 0 CHECK (is_published IN (0, 1)),
    sort_order INTEGER NOT NULL DEFAULT 0,
    created_by TEXT NOT NULL,
    updated_by TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_threejs_world_blueprints_live
    ON tbl_threejs_world_blueprints (parent_level_id, is_published, sort_order, row_id);

CREATE TABLE tbl_owner_world_blueprints_audit (
    audit_id INTEGER PRIMARY KEY AUTOINCREMENT,
    actor_subject TEXT NOT NULL,
    row_id INTEGER NOT NULL,
    blueprint_id TEXT NOT NULL,
    action TEXT NOT NULL CHECK (action IN ('created', 'updated', 'published', 'unpublished')),
    before_json TEXT NOT NULL DEFAULT '{}',
    after_json TEXT NOT NULL,
    request_hash TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TRIGGER owner_world_blueprints_audit_no_update
BEFORE UPDATE ON tbl_owner_world_blueprints_audit BEGIN SELECT RAISE(ABORT, 'immutable audit'); END;
CREATE TRIGGER owner_world_blueprints_audit_no_delete
BEFORE DELETE ON tbl_owner_world_blueprints_audit BEGIN SELECT RAISE(ABORT, 'immutable audit'); END;

CREATE TABLE tbl_owner_world_blueprints_receipts (
    actor_subject TEXT NOT NULL,
    idempotency_key_hash TEXT NOT NULL,
    request_hash TEXT NOT NULL,
    audit_id INTEGER NOT NULL REFERENCES tbl_owner_world_blueprints_audit(audit_id),
    row_id INTEGER NOT NULL,
    expires_at TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (actor_subject, idempotency_key_hash)
);
CREATE TRIGGER owner_world_blueprints_receipts_no_update
BEFORE UPDATE ON tbl_owner_world_blueprints_receipts BEGIN SELECT RAISE(ABORT, 'immutable receipt'); END;
CREATE TRIGGER owner_world_blueprints_receipts_no_delete
BEFORE DELETE ON tbl_owner_world_blueprints_receipts BEGIN SELECT RAISE(ABORT, 'immutable receipt'); END;
