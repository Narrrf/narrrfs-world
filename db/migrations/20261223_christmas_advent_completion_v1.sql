-- One immutable inventory award per member; the runner owns the transaction.
CREATE TABLE tbl_christmas_advent_2026_completion_receipts (
    user_id TEXT PRIMARY KEY,
    claim_id INTEGER NOT NULL UNIQUE,
    item_id INTEGER NOT NULL CHECK (item_id = 62),
    inventory_id INTEGER NOT NULL,
    inventory_quantity_after INTEGER NOT NULL CHECK (inventory_quantity_after > 0),
    awarded_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (claim_id) REFERENCES tbl_christmas_advent_2026_claims(claim_id)
);
CREATE TRIGGER christmas26_completion_no_update BEFORE UPDATE ON tbl_christmas_advent_2026_completion_receipts BEGIN SELECT RAISE(ABORT, 'completion_receipt_immutable'); END;
CREATE TRIGGER christmas26_completion_no_delete BEFORE DELETE ON tbl_christmas_advent_2026_completion_receipts BEGIN SELECT RAISE(ABORT, 'completion_receipt_immutable'); END;
