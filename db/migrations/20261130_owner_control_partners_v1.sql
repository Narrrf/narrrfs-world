-- Owner Control Partner Management V1. The manifest runner owns the transaction.
ALTER TABLE tbl_partners ADD COLUMN owner_revision INTEGER NOT NULL DEFAULT 1;

CREATE TABLE tbl_owner_partner_audit (
    audit_id INTEGER PRIMARY KEY AUTOINCREMENT,
    partner_id INTEGER NOT NULL REFERENCES tbl_partners(id),
    actor_subject TEXT NOT NULL,
    operation TEXT NOT NULL CHECK (operation IN ('create', 'update', 'toggle', 'media_upload')),
    before_json TEXT,
    after_json TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TRIGGER owner_partner_audit_no_update
BEFORE UPDATE ON tbl_owner_partner_audit BEGIN SELECT RAISE(ABORT, 'immutable audit'); END;
CREATE TRIGGER owner_partner_audit_no_delete
BEFORE DELETE ON tbl_owner_partner_audit BEGIN SELECT RAISE(ABORT, 'immutable audit'); END;

CREATE TABLE tbl_owner_partner_receipts (
    actor_subject TEXT NOT NULL,
    idempotency_key_hash TEXT NOT NULL,
    request_hash TEXT NOT NULL,
    audit_id INTEGER NOT NULL REFERENCES tbl_owner_partner_audit(audit_id),
    partner_id INTEGER NOT NULL REFERENCES tbl_partners(id),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (actor_subject, idempotency_key_hash)
);
CREATE TRIGGER owner_partner_receipts_no_update
BEFORE UPDATE ON tbl_owner_partner_receipts BEGIN SELECT RAISE(ABORT, 'immutable receipt'); END;
CREATE TRIGGER owner_partner_receipts_no_delete
BEFORE DELETE ON tbl_owner_partner_receipts BEGIN SELECT RAISE(ABORT, 'immutable receipt'); END;
