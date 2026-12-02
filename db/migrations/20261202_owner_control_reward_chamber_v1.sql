-- Owner Control Reward Chamber configuration/review audit and replay receipts.
-- The existing reward-box tables remain authoritative for player openings.
-- apply-migration-manifest.sh owns the enclosing BEGIN IMMEDIATE / COMMIT.
CREATE TABLE tbl_owner_reward_chamber_audit (
    audit_id INTEGER PRIMARY KEY AUTOINCREMENT,
    actor_subject TEXT NOT NULL,
    action TEXT NOT NULL CHECK (action IN ('box_saved', 'pool_saved', 'pool_toggled', 'claim_approved', 'claim_rejected')),
    target_kind TEXT NOT NULL CHECK (target_kind IN ('box', 'pool_row', 'claim')),
    target_id INTEGER NOT NULL,
    before_json TEXT NOT NULL DEFAULT '{}',
    after_json TEXT NOT NULL,
    request_hash TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TRIGGER owner_reward_chamber_audit_no_update
BEFORE UPDATE ON tbl_owner_reward_chamber_audit BEGIN SELECT RAISE(ABORT, 'immutable audit'); END;
CREATE TRIGGER owner_reward_chamber_audit_no_delete
BEFORE DELETE ON tbl_owner_reward_chamber_audit BEGIN SELECT RAISE(ABORT, 'immutable audit'); END;

CREATE TABLE tbl_owner_reward_chamber_receipts (
    actor_subject TEXT NOT NULL,
    operation TEXT NOT NULL,
    idempotency_key_hash TEXT NOT NULL,
    request_hash TEXT NOT NULL,
    audit_id INTEGER NOT NULL REFERENCES tbl_owner_reward_chamber_audit(audit_id),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (actor_subject, operation, idempotency_key_hash)
);
CREATE TRIGGER owner_reward_chamber_receipts_no_update
BEFORE UPDATE ON tbl_owner_reward_chamber_receipts BEGIN SELECT RAISE(ABORT, 'immutable receipt'); END;
CREATE TRIGGER owner_reward_chamber_receipts_no_delete
BEFORE DELETE ON tbl_owner_reward_chamber_receipts BEGIN SELECT RAISE(ABORT, 'immutable receipt'); END;
