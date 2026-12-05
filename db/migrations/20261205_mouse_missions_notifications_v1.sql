-- LOCAL PREVIEW ONLY. Delivery receipts never credit rewards or release locks.
CREATE TABLE tbl_mouse_mission_outbox (
 outbox_id INTEGER PRIMARY KEY AUTOINCREMENT,
 run_id TEXT NOT NULL REFERENCES tbl_mouse_mission_runs(run_id),
 event TEXT NOT NULL CHECK(event IN ('returned','recalled','failed_transfer')),
 target TEXT NOT NULL CHECK(target IN ('personal','glory')),
 state TEXT NOT NULL DEFAULT 'pending' CHECK(state IN ('pending','leased','sent','failed')),
 attempts INTEGER NOT NULL DEFAULT 0,
 available_at INTEGER NOT NULL,
 lease_token TEXT, lease_until INTEGER,
 message_id TEXT, channel_id TEXT, last_error TEXT,
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(run_id,event,target)
);
CREATE INDEX mouse_missions_outbox_ready ON tbl_mouse_mission_outbox(state,available_at,lease_until);
CREATE INDEX mouse_missions_return_scan ON tbl_mouse_mission_runs(state,ready_at);
