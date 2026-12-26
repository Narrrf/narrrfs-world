<?php
/** Disposable PHP proof for finalized ownership parsing and atomic closure.
 * The companion Python suite exercises the actual claim endpoint and races.
 */
require_once __DIR__.'/api/config/database.php';
require_once __DIR__.'/api/lib/genesis-freezer-ownership-v1.php';
$path=tempnam(sys_get_temp_dir(),'freezer-proof-');
$checks=0;
function freezer_check($ok,$message) { global $checks; if(!$ok) throw new RuntimeException($message); $checks++; }
try {
    $pdo=new PDO('sqlite:'.$path); $pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    $pdo->exec("CREATE TABLE tbl_genesis_nft_stakes(id INTEGER PRIMARY KEY,user_id TEXT,wallet TEXT,token_id TEXT,collection TEXT,status TEXT,last_claimed_at TEXT,frozen_at TEXT,total_claimed INTEGER,ownership_check_status TEXT,ownership_checked_at TEXT,updated_at TEXT)");
    $pdo->exec(file_get_contents(__DIR__.'/db/migrations/20261227_genesis_freezer_ownership_v1.sql'));
    $wallet='11111111111111111111111111111111'; $mint='11111111111111111111111111111112';
    $stmt=$pdo->prepare("INSERT INTO tbl_genesis_nft_stakes VALUES(1,'fixture',?,?,'genesis','active',NULL,'2026-01-01',777,NULL,NULL,NULL)");$stmt->execute([$wallet,$mint]);
    $rpc=static function($method,$params) {
        if($method==='getSlot') return 100;
        return ['context'=>['slot'=>100],'value'=>['executable'=>false,'owner'=>'CoREENxT6tW1HoK8ypY1SxRMZTcVPm7R94rH4PZNhX7d','data'=>[base64_encode("\x01".str_repeat("\x02",32).str_repeat("\0",9)),'base64']]];
    };
    $proof=freezer_observe_ownership($wallet,$mint,$rpc);
    freezer_check($proof['state']==='moved','finalized Core move');
    $stake=$pdo->query('SELECT * FROM tbl_genesis_nft_stakes')->fetch(PDO::FETCH_ASSOC);
    narrrfs_sqlite_begin_immediate($pdo);freezer_close_moved_stake($pdo,$stake,$proof);narrrfs_sqlite_rollback($pdo);
    freezer_check($pdo->query('SELECT status FROM tbl_genesis_nft_stakes')->fetchColumn()==='active','rollback restores entry');
    freezer_check((int)$pdo->query('SELECT COUNT(*) FROM tbl_genesis_freezer_closures_v1')->fetchColumn()===0,'rollback restores audit');
    narrrfs_sqlite_begin_immediate($pdo);freezer_close_moved_stake($pdo,$stake,$proof);narrrfs_sqlite_commit($pdo);
    freezer_check($pdo->query('SELECT status FROM tbl_genesis_nft_stakes')->fetchColumn()==='closed_owner_changed','closure committed');
    freezer_check((int)$pdo->query('SELECT total_claimed FROM tbl_genesis_nft_stakes')->fetchColumn()===777,'historical payouts preserved');
    freezer_check((int)$pdo->query('SELECT COUNT(*) FROM tbl_genesis_freezer_closures_v1')->fetchColumn()===1,'one audit');
    narrrfs_sqlite_begin_immediate($pdo);
    try {freezer_close_moved_stake($pdo,$stake,$proof);throw new LogicException('replay accepted');}
    catch(RuntimeException $e){freezer_check($e->getMessage()==='stake_changed_retry','replay rejected');}
    finally {narrrfs_sqlite_rollback($pdo);}
    $unknown=freezer_observe_ownership($wallet,$mint,static function(){throw new RuntimeException('fixture outage');});
    freezer_check($unknown['state']==='unknown','provider outage remains unknown');
    echo "PASS PHP Freezer ownership: $checks disposable assertions.\n";
} finally {
    if(isset($pdo)&&narrrfs_sqlite_in_transaction($pdo)) narrrfs_sqlite_rollback($pdo);
    unset($e,$stmt,$pdo); gc_collect_cycles(); if(is_file($path)) unlink($path);
}
