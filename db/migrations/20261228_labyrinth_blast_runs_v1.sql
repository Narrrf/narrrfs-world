-- Labyrinth Blast run tokens; migration runner provides the transaction.
CREATE TABLE IF NOT EXISTS tbl_labyrinth_blast_runs (
    run_token TEXT PRIMARY KEY,
    discord_id TEXT NOT NULL,
    character_id TEXT,
    started_at INTEGER NOT NULL,
    expires_at INTEGER NOT NULL,
    used_at INTEGER DEFAULT NULL,
    used_score INTEGER DEFAULT NULL
);
CREATE INDEX IF NOT EXISTS idx_labyrinth_runs_user ON tbl_labyrinth_blast_runs(discord_id, started_at);
