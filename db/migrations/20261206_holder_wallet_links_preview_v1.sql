-- Local fixture migration. Not registered in the production manifest.
-- A wallet cannot be linked to two members by this new proof system.
CREATE TABLE IF NOT EXISTS tbl_holder_wallet_links_v1 (
  wallet TEXT PRIMARY KEY NOT NULL,
  user_id TEXT NOT NULL,
  verified_at INTEGER NOT NULL,
  proof_method TEXT NOT NULL CHECK (proof_method IN ('message_ed25519')),
  revision INTEGER NOT NULL DEFAULT 1
);
CREATE INDEX IF NOT EXISTS idx_holder_wallet_links_v1_user ON tbl_holder_wallet_links_v1(user_id);
CREATE TABLE IF NOT EXISTS tbl_holder_wallet_link_audit_v1 (
  audit_id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id TEXT NOT NULL,
  wallet TEXT NOT NULL,
  action TEXT NOT NULL CHECK (action IN ('linked','reverified')),
  created_at INTEGER NOT NULL
);
CREATE TABLE IF NOT EXISTS tbl_holder_wallet_scans_v1 (
  scan_id TEXT PRIMARY KEY NOT NULL,
  user_id TEXT NOT NULL,
  wallet TEXT NOT NULL,
  link_revision INTEGER NOT NULL,
  observed_at INTEGER NOT NULL,
  state TEXT NOT NULL CHECK(state IN ('complete','unknown')),
  assurance TEXT NOT NULL DEFAULT 'unknown' CHECK(assurance IN ('unknown','verified','provider_reported')),
  genesis_count INTEGER,
  vip_count INTEGER,
  CHECK((state='unknown' AND genesis_count IS NULL AND vip_count IS NULL) OR
        (state='complete' AND genesis_count >= 0 AND vip_count >= 0))
);
CREATE INDEX IF NOT EXISTS idx_holder_wallet_scans_v1_user ON tbl_holder_wallet_scans_v1(user_id,observed_at DESC);
