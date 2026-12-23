<?php
declare(strict_types=1);
require __DIR__.'/api/lib/christmas-advent-2026-policy-v1.php';
require __DIR__.'/api/lib/christmas-advent-2026-completion-v1.php';
function ck(bool $b, string $msg): void { if (!$b) throw new RuntimeException($msg); }
if (($argv[1] ?? '') === '--worker') {
    $worker = new SQLite3($argv[2], SQLITE3_OPEN_READWRITE); $worker->enableExceptions(true); $worker->busyTimeout(5000);
    $worker->exec('BEGIN IMMEDIATE'); christmas26_completion_grant_locked($worker, '123456789012345678'); $worker->exec('COMMIT'); $worker->close(); exit;
}
$db=new SQLite3(':memory:'); $db->enableExceptions(true);
$db->exec('CREATE TABLE tbl_user_scores(id INTEGER PRIMARY KEY,user_id TEXT,score INTEGER,source TEXT)');
$db->exec('CREATE TABLE tbl_score_adjustments(id INTEGER PRIMARY KEY,user_id TEXT,amount INTEGER,action TEXT)');
$db->exec('CREATE TABLE tbl_christmas_advent_2026_claims(claim_id INTEGER PRIMARY KEY,event_key TEXT,user_id TEXT,actor_user_id TEXT,calendar_date TEXT,day_number INTEGER,reward_dspoinc INTEGER,score_id INTEGER,adjustment_id INTEGER,claimed_at TEXT)');
$db->exec('CREATE TABLE tbl_christmas_advent_2026_claim_receipts(claim_id INTEGER,user_id TEXT,day_number INTEGER,calendar_date TEXT,awarded_dspoinc INTEGER)');
$db->exec('CREATE TABLE tbl_store_items(item_id INTEGER PRIMARY KEY,item_name TEXT,is_active INTEGER,description TEXT,quantity INTEGER)');
$db->exec('CREATE TABLE tbl_user_inventory(inventory_id INTEGER PRIMARY KEY,user_id TEXT,item_id INTEGER,quantity INTEGER,acquired_at TEXT,UNIQUE(user_id,item_id))');
$db->exec(file_get_contents(__DIR__.'/db/migrations/20261223_christmas_advent_completion_v1.sql'));
$db->exec("INSERT INTO tbl_store_items VALUES(62,'Narrrf Genesis NFT Road to 2k',1,'voucher',10)");
$u='123456789012345678';
function addDay(SQLite3 $db,string $u,int $d): void {
 $date=sprintf('2026-12-%02d',$d);
 $db->exec("INSERT INTO tbl_user_scores VALUES($d,'$u',100,'christmas_advent_2026')");
 $db->exec("INSERT INTO tbl_score_adjustments VALUES($d,'$u',100,'add')");
 $db->exec("INSERT INTO tbl_christmas_advent_2026_claims VALUES($d,'christmas_advent_2026','$u','$u','$date',$d,100,$d,$d,'2026-12-24')");
 $db->exec("INSERT INTO tbl_christmas_advent_2026_claim_receipts VALUES($d,'$u',$d,'$date',100)");
}
for($d=1;$d<=23;$d++) addDay($db,$u,$d);
$db->exec('BEGIN IMMEDIATE'); ck(christmas26_completion_grant_locked($db,$u)===null,'23 days must not award'); $db->exec('COMMIT');
ck((int)$db->querySingle('SELECT count(*) FROM tbl_user_inventory')===0,'23 days no inventory');
addDay($db,$u,24);
$path=tempnam(sys_get_temp_dir(),'advent-race-');
$race=new SQLite3($path); $db->backup($race); $race->close();
$workers=[];
for($i=0;$i<2;$i++) { $process=proc_open([PHP_BINARY,__FILE__,'--worker',$path],[1=>['pipe','w'],2=>['pipe','w']],$pipes); if (!is_resource($process)) throw new RuntimeException('worker start failed'); $workers[]=[$process,$pipes]; }
foreach($workers as [$process,$pipes]) { $out=stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]); ck(proc_close($process)===0,'worker failed '.$out.$err); }
$race=new SQLite3($path); ck((int)$race->querySingle('SELECT quantity FROM tbl_user_inventory')===1,'concurrent attempts award once'); ck((int)$race->querySingle('SELECT count(*) FROM tbl_christmas_advent_2026_completion_receipts')===1,'concurrent receipt unique'); $race->close(); unlink($path);
$db->exec('BEGIN IMMEDIATE'); $r=christmas26_completion_grant_locked($db,$u); ck($r['item_id']===62,'24 day award'); $db->exec('ROLLBACK');
ck((int)$db->querySingle('SELECT count(*) FROM tbl_user_inventory')===0,'rollback inventory');
ck((int)$db->querySingle('SELECT count(*) FROM tbl_christmas_advent_2026_completion_receipts')===0,'rollback receipt');
$db->exec('BEGIN IMMEDIATE'); christmas26_completion_grant_locked($db,$u); christmas26_completion_grant_locked($db,$u); $db->exec('COMMIT');
ck((int)$db->querySingle('SELECT quantity FROM tbl_user_inventory')===1,'retry awards once');
ck((int)$db->querySingle('SELECT count(*) FROM tbl_christmas_advent_2026_completion_receipts')===1,'one immutable receipt');
try { $db->exec('DELETE FROM tbl_christmas_advent_2026_completion_receipts'); throw new RuntimeException('receipt deletion accepted'); } catch (Exception $e) { ck(str_contains($e->getMessage(),'completion_receipt_immutable'),'immutable receipt'); }
echo "PASS completion award: 23/24, rollback, replay, immutable receipt\n";
