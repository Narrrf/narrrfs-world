<?php
declare(strict_types=1);
// Disposable in-memory fixture: exercise the actual endpoint functions inside
// the same BEGIN IMMEDIATE boundary used by the HTTP entry point.
define('MOUSEFIGHT_ECONOMY_LIBRARY_ONLY', true);
require __DIR__ . '/api/discord/mousefight-economy.php';
function check_pvp(bool $ok, string $label): void { if (!$ok) throw new RuntimeException($label); }
function fixture_pvp(string $metadata = '{}', string $mode = 'pvp_challenge', string $path = ':memory:'): SQLite3 {
    $db = new SQLite3($path); $db->enableExceptions(true); $db->busyTimeout(5000);
    $db->exec("CREATE TABLE tbl_mousefights (fight_id TEXT PRIMARY KEY,created_by_user_id TEXT,challenged_user_id TEXT,status TEXT,mode TEXT,wager_dspoinc INTEGER,recovery_minutes INTEGER,metadata_json TEXT,created_at TEXT,ended_at TEXT);
       CREATE TABLE tbl_mousefight_participants (id INTEGER PRIMARY KEY,fight_id TEXT);
       CREATE TABLE tbl_mousefight_rounds (id INTEGER PRIMARY KEY,fight_id TEXT);
       CREATE TABLE tbl_mousefight_dspoinc_pvp_settlements (id INTEGER PRIMARY KEY,fight_id TEXT);
       CREATE TABLE tbl_mousefight_dspoinc_stakes (stake_id INTEGER PRIMARY KEY,fight_id TEXT,user_id TEXT,username TEXT,participant_role TEXT,amount INTEGER,status TEXT,refunded_at TEXT,refund_score_id INTEGER,refund_adjustment_id INTEGER,updated_at TEXT);
       CREATE TABLE tbl_user_scores (score_id INTEGER PRIMARY KEY,user_id TEXT,game TEXT,score INTEGER,timestamp TEXT,source TEXT);
       CREATE TABLE tbl_score_adjustments (id INTEGER PRIMARY KEY,user_id TEXT,admin_id TEXT,amount INTEGER,action TEXT,reason TEXT,timestamp TEXT);
       INSERT INTO tbl_mousefight_participants VALUES (1,'fight');
       INSERT INTO tbl_mousefight_dspoinc_stakes VALUES (1,'fight','creator','Creator','challenger',100,'staked',NULL,NULL,NULL,NULL);");
    $st=$db->prepare("INSERT INTO tbl_mousefights VALUES('fight','creator','opponent','waiting',:mode,100,0,:meta,'2000-01-01 00:00:00',NULL)");
    $st->bindValue(':mode',$mode); $st->bindValue(':meta',$metadata); $st->execute();
    return $db;
}
function act_pvp(SQLite3 $db, string $kind, string $actor='creator', string $intent='cancel', bool $mod=false): array {
    $db->exec('BEGIN IMMEDIATE');
    try {
        if ($kind === 'expire') $result = mousefight_economy_pvp_expire_waiting($db,['fight_id'=>'fight']);
        elseif ($kind === 'accept') $result = mousefight_economy_pvp_accept_settle($db,[
            'fight_id'=>'fight', 'winner_user_id'=>'creator', 'participant'=>[
                'user_id'=>'opponent','token_id'=>'fixture-opponent','collection'=>'genesis',
                'snapshot_json'=>'{}','max_inventory_items'=>0
            ]
        ]);
        else $result = mousefight_economy_pvp_cancel($db,['fight_id'=>'fight','actor_user_id'=>$actor,'actor_is_moderator'=>$mod,'cancel_intent'=>$intent]);
        $db->exec('COMMIT'); return $result;
    } catch (Throwable $e) { $db->exec('ROLLBACK'); throw $e; }
}
if (($argv[1] ?? '') === '--create-fixture') {
    fixture_pvp('{}', 'pvp_challenge', $argv[2])->close(); exit;
}
if (($argv[1] ?? '') === '--race-worker') {
    $db = new SQLite3($argv[2]); $db->enableExceptions(true); $db->busyTimeout(5000);
    file_put_contents($argv[4] . '.' . $argv[3] . '.ready', 'ready');
    $deadline = microtime(true) + 10;
    while (!file_exists($argv[4]) && microtime(true) < $deadline) usleep(10000);
    if (!file_exists($argv[4])) { echo 'barrier_timeout'; exit(2); }
    try { act_pvp($db,$argv[3]); echo 'success'; }
    catch (Throwable $e) { echo 'refused:' . $e->getMessage(); }
    $db->close(); exit;
}
foreach ([['creator','cancel',false,true],['opponent','cancel',false,false],['moderator','cancel',true,true],
          ['opponent','decline',false,true],['creator','decline',false,false],['moderator','decline',true,false],
          ['stranger','cancel',false,false]] as [$actor,$intent,$mod,$allowed]) {
    $db=fixture_pvp(); $succeeded=false;
    try { act_pvp($db,'cancel',$actor,$intent,$mod); $succeeded=true; } catch (Throwable $e) {}
    check_pvp($succeeded===$allowed,"wrong authorization: $actor $intent");
    check_pvp((int)$db->querySingle('SELECT COUNT(*) FROM tbl_user_scores')===($allowed?1:0),'refund count mismatch');
}
$db=fixture_pvp(); $db->exec('BEGIN IMMEDIATE');
try {
    mousefight_economy_pvp_cancel($db,['fight_id'=>'fight','actor_user_id'=>'creator']);
    throw new RuntimeException('unexpected success');
} catch (Throwable $e) {
    $db->exec('ROLLBACK');
    check_pvp($e->getMessage()!=='unexpected success','missing intent accepted');
}
check_pvp((int)$db->querySingle('SELECT COUNT(*) FROM tbl_user_scores')===0,'missing intent refunded');
foreach (['{"league_matchmaking":true}', '{"league_matchmaking":1}', '{bad'] as $metadata) {
    $db=fixture_pvp($metadata); try { act_pvp($db,'cancel'); throw new RuntimeException('unexpected success'); }
    catch (Throwable $e) { check_pvp($e->getMessage()!=='unexpected success','unsafe metadata accepted'); }
    check_pvp((int)$db->querySingle('SELECT COUNT(*) FROM tbl_user_scores')===0,'unsafe metadata refunded');
}
foreach (['{"league_matchmaking":true}', '{"league_matchmaking":1}'] as $metadata) {
    $db=fixture_pvp($metadata);
    try { act_pvp($db,'expire'); throw new RuntimeException('unexpected success'); }
    catch (Throwable $e) { check_pvp($e->getMessage()!=='unexpected success','League expiry accepted'); }
    check_pvp((int)$db->querySingle('SELECT COUNT(*) FROM tbl_user_scores')===0,'League expiry refunded');
}
foreach (['round','settlement','second_participant','event'] as $blocked) {
    $db=fixture_pvp('{}', $blocked === 'event' ? 'admin_bracket_event' : 'pvp_challenge');
    if ($blocked === 'round') $db->exec("INSERT INTO tbl_mousefight_rounds VALUES (1,'fight')");
    if ($blocked === 'settlement') $db->exec("INSERT INTO tbl_mousefight_dspoinc_pvp_settlements VALUES (1,'fight')");
    if ($blocked === 'second_participant') $db->exec("INSERT INTO tbl_mousefight_participants VALUES (2,'fight')");
    try { act_pvp($db,'expire'); throw new RuntimeException('unexpected success'); }
    catch (Throwable $e) { check_pvp($e->getMessage()!=='unexpected success',"unsafe expiry accepted: $blocked"); }
    check_pvp((int)$db->querySingle('SELECT COUNT(*) FROM tbl_user_scores')===0,'unsafe expiry refunded');
}
$db=fixture_pvp(); $result=act_pvp($db,'expire'); check_pvp($result['refund_total']===100,'expiry refund');
$repeat=act_pvp($db,'expire'); check_pvp($repeat['already_expired']===true,'expiry replay');
check_pvp((int)$db->querySingle('SELECT COUNT(*) FROM tbl_user_scores')===1,'duplicate expiry refund');
$db=fixture_pvp(); $db->exec("UPDATE tbl_mousefight_dspoinc_stakes SET status='refunded' WHERE stake_id=1");
$already=act_pvp($db,'cancel'); check_pvp($already['refund_total']===0,'already-refunded stake paid twice');
check_pvp((int)$db->querySingle('SELECT COUNT(*) FROM tbl_user_scores')===0,'already-refunded score created');
$db=fixture_pvp(); $db->exec("CREATE TRIGGER deny_audit BEFORE INSERT ON tbl_score_adjustments BEGIN SELECT RAISE(ABORT,'fixture failure'); END");
try { act_pvp($db,'cancel'); throw new RuntimeException('unexpected success'); } catch (Throwable $e) { check_pvp($e->getMessage()!=='unexpected success','rollback not triggered'); }
check_pvp((int)$db->querySingle('SELECT COUNT(*) FROM tbl_user_scores')===0,'partial refund');
check_pvp($db->querySingle('SELECT status FROM tbl_mousefights')==='waiting','partial cancellation');
echo "PASS: PVP cancellation roles, League guard, expiry replay and rollback on disposable SQLite\n";
