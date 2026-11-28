-- Owner-only Store catalog, Genetic catalog studio, and Player gift audit/receipts.
-- Note: apply-migration-manifest.sh owns the enclosing BEGIN IMMEDIATE / COMMIT.
CREATE TABLE tbl_owner_store_catalog_audit (
    audit_id INTEGER PRIMARY KEY AUTOINCREMENT,
    actor_subject TEXT NOT NULL,
    item_id INTEGER NOT NULL,
    action TEXT NOT NULL CHECK (action IN ('created', 'updated', 'toggled')),
    before_json TEXT NOT NULL DEFAULT '{}',
    after_json TEXT NOT NULL,
    request_hash TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TRIGGER owner_store_catalog_audit_no_update
BEFORE UPDATE ON tbl_owner_store_catalog_audit BEGIN SELECT RAISE(ABORT, 'immutable audit'); END;
CREATE TRIGGER owner_store_catalog_audit_no_delete
BEFORE DELETE ON tbl_owner_store_catalog_audit BEGIN SELECT RAISE(ABORT, 'immutable audit'); END;

CREATE TABLE tbl_owner_store_catalog_receipts (
    actor_subject TEXT NOT NULL,
    idempotency_key_hash TEXT NOT NULL,
    request_hash TEXT NOT NULL,
    audit_id INTEGER NOT NULL REFERENCES tbl_owner_store_catalog_audit(audit_id),
    item_id INTEGER NOT NULL,
    expires_at TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (actor_subject, idempotency_key_hash)
);
CREATE TRIGGER owner_store_catalog_receipts_no_update
BEFORE UPDATE ON tbl_owner_store_catalog_receipts BEGIN SELECT RAISE(ABORT, 'immutable receipt'); END;
CREATE TRIGGER owner_store_catalog_receipts_no_delete
BEFORE DELETE ON tbl_owner_store_catalog_receipts BEGIN SELECT RAISE(ABORT, 'immutable receipt'); END;

CREATE TABLE tbl_owner_genetic_catalog_audit (
    audit_id INTEGER PRIMARY KEY AUTOINCREMENT,
    actor_subject TEXT NOT NULL,
    catalog_id INTEGER NOT NULL,
    action TEXT NOT NULL CHECK (action IN ('created', 'updated', 'toggled')),
    before_json TEXT NOT NULL DEFAULT '{}',
    after_json TEXT NOT NULL,
    request_hash TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TRIGGER owner_genetic_catalog_audit_no_update
BEFORE UPDATE ON tbl_owner_genetic_catalog_audit BEGIN SELECT RAISE(ABORT, 'immutable audit'); END;
CREATE TRIGGER owner_genetic_catalog_audit_no_delete
BEFORE DELETE ON tbl_owner_genetic_catalog_audit BEGIN SELECT RAISE(ABORT, 'immutable audit'); END;

CREATE TABLE tbl_owner_genetic_catalog_receipts (
    actor_subject TEXT NOT NULL,
    idempotency_key_hash TEXT NOT NULL,
    request_hash TEXT NOT NULL,
    audit_id INTEGER NOT NULL REFERENCES tbl_owner_genetic_catalog_audit(audit_id),
    catalog_id INTEGER NOT NULL,
    expires_at TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (actor_subject, idempotency_key_hash)
);
CREATE TRIGGER owner_genetic_catalog_receipts_no_update
BEFORE UPDATE ON tbl_owner_genetic_catalog_receipts BEGIN SELECT RAISE(ABORT, 'immutable receipt'); END;
CREATE TRIGGER owner_genetic_catalog_receipts_no_delete
BEFORE DELETE ON tbl_owner_genetic_catalog_receipts BEGIN SELECT RAISE(ABORT, 'immutable receipt'); END;

CREATE TABLE tbl_owner_player_gift_audit (
    audit_id INTEGER PRIMARY KEY AUTOINCREMENT,
    actor_subject TEXT NOT NULL,
    target_user_id TEXT NOT NULL,
    gift_kind TEXT NOT NULL CHECK (gift_kind IN ('store_item', 'genetic_item')),
    action TEXT NOT NULL CHECK (action IN ('add', 'remove')),
    reference_id INTEGER NOT NULL CHECK (reference_id > 0),
    genetic_item_id INTEGER NULL,
    signed_amount INTEGER NOT NULL CHECK (signed_amount <> 0),
    before_value INTEGER NOT NULL,
    after_value INTEGER NOT NULL,
    reason TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TRIGGER owner_player_gift_audit_no_update
BEFORE UPDATE ON tbl_owner_player_gift_audit BEGIN SELECT RAISE(ABORT, 'immutable audit'); END;
CREATE TRIGGER owner_player_gift_audit_no_delete
BEFORE DELETE ON tbl_owner_player_gift_audit BEGIN SELECT RAISE(ABORT, 'immutable audit'); END;

CREATE TABLE tbl_owner_player_gift_receipts (
    actor_subject TEXT NOT NULL,
    idempotency_key_hash TEXT NOT NULL,
    request_hash TEXT NOT NULL,
    audit_id INTEGER NOT NULL REFERENCES tbl_owner_player_gift_audit(audit_id),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (actor_subject, idempotency_key_hash)
);
CREATE TRIGGER owner_player_gift_receipts_no_update
BEFORE UPDATE ON tbl_owner_player_gift_receipts BEGIN SELECT RAISE(ABORT, 'immutable receipt'); END;
CREATE TRIGGER owner_player_gift_receipts_no_delete
BEFORE DELETE ON tbl_owner_player_gift_receipts BEGIN SELECT RAISE(ABORT, 'immutable receipt'); END;
