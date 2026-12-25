-- Applied by the manifest runner inside its BEGIN IMMEDIATE transaction.
CREATE TABLE IF NOT EXISTS tbl_genesis_freezer_closures_v1 (
    stake_id INTEGER PRIMARY KEY,
    user_id TEXT NOT NULL,
    wallet TEXT NOT NULL,
    token_id TEXT NOT NULL,
    unpaid_since TEXT NOT NULL,
    evidence_slot INTEGER NOT NULL CHECK(evidence_slot > 0),
    evidence_source TEXT NOT NULL CHECK(evidence_source IN ('mpl_core_finalized','spl_finalized')),
    closed_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TRIGGER IF NOT EXISTS genesis_freezer_closures_v1_no_update
BEFORE UPDATE ON tbl_genesis_freezer_closures_v1 BEGIN SELECT RAISE(ABORT,'immutable_freezer_closure'); END;
CREATE TRIGGER IF NOT EXISTS genesis_freezer_closures_v1_no_delete
BEFORE DELETE ON tbl_genesis_freezer_closures_v1 BEGIN SELECT RAISE(ABORT,'immutable_freezer_closure'); END;
