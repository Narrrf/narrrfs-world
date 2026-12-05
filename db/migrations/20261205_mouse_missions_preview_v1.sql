-- LOCAL PREVIEW ONLY. Not registered in the production manifest until release review.
-- Mission records are durable. Reservations are explicit and released only by a
-- terminal transition, never simply because a timer or a Discord process stopped.
CREATE TABLE tbl_mouse_mission_levels (
 level_id INTEGER PRIMARY KEY AUTOINCREMENT, background TEXT NOT NULL UNIQUE,
 version INTEGER NOT NULL DEFAULT 1, config_json TEXT NOT NULL,
 updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE tbl_mouse_mission_runs (
 run_id TEXT PRIMARY KEY, user_id TEXT NOT NULL, level_id INTEGER NOT NULL,
 state TEXT NOT NULL CHECK(state IN ('travelling','won','defeated','recalled','failed_transfer','claimed')),
 started_at INTEGER NOT NULL, ready_at INTEGER NOT NULL,
 snapshot_json TEXT NOT NULL, result_json TEXT NOT NULL,
 reward_json TEXT NOT NULL, claimed_at INTEGER,
 FOREIGN KEY(level_id) REFERENCES tbl_mouse_mission_levels(level_id)
);
CREATE INDEX mouse_missions_user_history ON tbl_mouse_mission_runs(user_id,started_at DESC);
CREATE TABLE tbl_mouse_mission_mouse_locks (
 token_id TEXT NOT NULL, collection TEXT NOT NULL, user_id TEXT NOT NULL,
 wallet TEXT NOT NULL, ownership_id INTEGER NOT NULL, run_id TEXT NOT NULL,
 PRIMARY KEY(token_id,collection), FOREIGN KEY(run_id) REFERENCES tbl_mouse_mission_runs(run_id)
);
CREATE TABLE tbl_mouse_mission_item_locks (
 kind TEXT NOT NULL CHECK(kind IN ('store','genetic')), resource_id INTEGER NOT NULL,
 user_id TEXT NOT NULL, quantity INTEGER NOT NULL CHECK(quantity>0), run_id TEXT NOT NULL,
 PRIMARY KEY(kind,resource_id,run_id), FOREIGN KEY(run_id) REFERENCES tbl_mouse_mission_runs(run_id)
);
CREATE INDEX mouse_missions_item_reservations ON tbl_mouse_mission_item_locks(kind,resource_id);
CREATE TABLE tbl_mouse_mission_audit (
 audit_id INTEGER PRIMARY KEY, actor TEXT NOT NULL, action TEXT NOT NULL,
 target TEXT NOT NULL, detail_json TEXT NOT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE tbl_mouse_mission_receipts (
 actor TEXT NOT NULL, request_key TEXT NOT NULL, request_hash TEXT NOT NULL,
 response_json TEXT NOT NULL, PRIMARY KEY(actor,request_key)
);
-- DB guards protect against callers that have not yet adopted a friendly
-- availability check. They run in the caller's transaction and abort it.
CREATE TRIGGER mouse_missions_fight_insert BEFORE INSERT ON tbl_mousefight_participants
WHEN EXISTS(SELECT 1 FROM tbl_mouse_mission_mouse_locks WHERE token_id=NEW.token_id AND collection=LOWER(NEW.collection))
BEGIN SELECT RAISE(ABORT,'mouse_reserved_on_mission'); END;
CREATE TRIGGER mouse_missions_fight_update BEFORE UPDATE OF token_id,collection,fight_id ON tbl_mousefight_participants
WHEN EXISTS(SELECT 1 FROM tbl_mouse_mission_mouse_locks WHERE token_id=NEW.token_id AND collection=LOWER(NEW.collection))
BEGIN SELECT RAISE(ABORT,'mouse_reserved_on_mission'); END;
CREATE TRIGGER mouse_missions_fight_reactivate BEFORE UPDATE OF status ON tbl_mousefights
WHEN NEW.status IN ('waiting','active') AND EXISTS(
 SELECT 1 FROM tbl_mousefight_participants p JOIN tbl_mouse_mission_mouse_locks l
 ON l.token_id=p.token_id AND l.collection=LOWER(p.collection) WHERE p.fight_id=NEW.fight_id)
BEGIN SELECT RAISE(ABORT,'mouse_reserved_on_mission'); END;
-- Old snapshots must not reintroduce Genetic support already committed to a crew.
-- Current bot snapshots store support under mouseProfile.geneticSupport.items.
CREATE TRIGGER mouse_missions_support_insert BEFORE INSERT ON tbl_mousefight_participants
WHEN json_valid(NEW.snapshot_json) AND EXISTS(
 SELECT 1 FROM json_each(NEW.snapshot_json,'$.mouseProfile.geneticSupport.items') j
 JOIN tbl_mouse_mission_item_locks l ON l.kind='genetic'
 AND l.resource_id=CAST(COALESCE(json_extract(j.value,'$.genetic_item_id'),json_extract(j.value,'$.geneticItemId')) AS INTEGER))
BEGIN SELECT RAISE(ABORT,'genetic_support_reserved_on_mission'); END;
CREATE TRIGGER mouse_missions_support_update BEFORE UPDATE OF snapshot_json ON tbl_mousefight_participants
WHEN json_valid(NEW.snapshot_json) AND EXISTS(
 SELECT 1 FROM json_each(NEW.snapshot_json,'$.mouseProfile.geneticSupport.items') j
 JOIN tbl_mouse_mission_item_locks l ON l.kind='genetic'
 AND l.resource_id=CAST(COALESCE(json_extract(j.value,'$.genetic_item_id'),json_extract(j.value,'$.geneticItemId')) AS INTEGER))
BEGIN SELECT RAISE(ABORT,'genetic_support_reserved_on_mission'); END;
CREATE TRIGGER mouse_missions_store_update BEFORE UPDATE OF quantity,user_id,item_id ON tbl_user_inventory
WHEN EXISTS(SELECT 1 FROM tbl_mouse_mission_item_locks WHERE kind='store' AND resource_id=OLD.inventory_id)
AND (NEW.user_id<>OLD.user_id OR NEW.item_id<>OLD.item_id OR NEW.quantity <
 (SELECT COALESCE(SUM(quantity),0) FROM tbl_mouse_mission_item_locks WHERE kind='store' AND resource_id=OLD.inventory_id))
BEGIN SELECT RAISE(ABORT,'inventory_reserved_on_mission'); END;
CREATE TRIGGER mouse_missions_store_delete BEFORE DELETE ON tbl_user_inventory
WHEN EXISTS(SELECT 1 FROM tbl_mouse_mission_item_locks WHERE kind='store' AND resource_id=OLD.inventory_id)
BEGIN SELECT RAISE(ABORT,'inventory_reserved_on_mission'); END;
CREATE TRIGGER mouse_missions_genetic_update BEFORE UPDATE ON tbl_user_genetic_items
WHEN EXISTS(SELECT 1 FROM tbl_mouse_mission_item_locks WHERE kind='genetic' AND resource_id=OLD.genetic_item_id)
AND (NEW.user_id<>OLD.user_id OR NEW.is_listed_for_sale<>0 OR NEW.current_level<>OLD.current_level
 OR NEW.upgrade_status<>OLD.upgrade_status OR NEW.catalog_id<>OLD.catalog_id)
BEGIN SELECT RAISE(ABORT,'genetic_item_reserved_on_mission'); END;
CREATE TRIGGER mouse_missions_genetic_delete BEFORE DELETE ON tbl_user_genetic_items
WHEN EXISTS(SELECT 1 FROM tbl_mouse_mission_item_locks WHERE kind='genetic' AND resource_id=OLD.genetic_item_id)
BEGIN SELECT RAISE(ABORT,'genetic_item_reserved_on_mission'); END;
-- Observed ownership changes invalidate the whole crew, even if a mouse later
-- returns. Chain events not recorded locally still require a production watcher.
CREATE TRIGGER mouse_missions_ownership_update AFTER UPDATE OF wallet,user_id,is_verified,token_id,collection ON tbl_nft_ownership
WHEN NEW.wallet IS NOT OLD.wallet OR NEW.user_id IS NOT OLD.user_id OR NEW.is_verified<>1
 OR NEW.token_id IS NOT OLD.token_id OR NEW.collection IS NOT OLD.collection
BEGIN
 UPDATE tbl_mouse_mission_runs SET state='failed_transfer',reward_json='[]'
 WHERE state IN ('travelling','won','defeated') AND run_id IN
 (SELECT run_id FROM tbl_mouse_mission_mouse_locks WHERE ownership_id=OLD.ownership_id);
 INSERT INTO tbl_mouse_mission_audit(actor,action,target,detail_json)
 SELECT 'ownership_guard','failed_transfer',run_id,'{}' FROM tbl_mouse_mission_mouse_locks WHERE ownership_id=OLD.ownership_id;
 DELETE FROM tbl_mouse_mission_item_locks WHERE run_id IN (SELECT run_id FROM tbl_mouse_mission_mouse_locks WHERE ownership_id=OLD.ownership_id);
 DELETE FROM tbl_mouse_mission_mouse_locks WHERE run_id IN (SELECT run_id FROM tbl_mouse_mission_runs WHERE state='failed_transfer');
END;
CREATE TRIGGER mouse_missions_ownership_delete BEFORE DELETE ON tbl_nft_ownership
BEGIN
 UPDATE tbl_mouse_mission_runs SET state='failed_transfer',reward_json='[]'
 WHERE state IN ('travelling','won','defeated') AND run_id IN
 (SELECT run_id FROM tbl_mouse_mission_mouse_locks WHERE ownership_id=OLD.ownership_id);
 INSERT INTO tbl_mouse_mission_audit(actor,action,target,detail_json)
 SELECT 'ownership_guard','failed_transfer',run_id,'{}' FROM tbl_mouse_mission_mouse_locks WHERE ownership_id=OLD.ownership_id;
 DELETE FROM tbl_mouse_mission_item_locks WHERE run_id IN (SELECT run_id FROM tbl_mouse_mission_mouse_locks WHERE ownership_id=OLD.ownership_id);
 DELETE FROM tbl_mouse_mission_mouse_locks WHERE run_id IN (SELECT run_id FROM tbl_mouse_mission_runs WHERE state='failed_transfer');
END;
