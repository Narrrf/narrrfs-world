<?php
declare(strict_types=1);
// Reuse the disposable-key Base58 fixture and its independent proof checks.
require __DIR__.'/test-holder-wallet-proof-v1.php';
require __DIR__.'/api/lib/holder-wallet-links-v1.php';
require __DIR__.'/api/lib/holder-sync-service-v1.php';
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec(file_get_contents(__DIR__.'/db/migrations/20261206_holder_wallet_links_preview_v1.sql'));
$checks=0;
function link_check(bool $ok,string $label): void {global $checks;$checks++;if(!$ok)throw new RuntimeException('FAIL '.$label);}
function fixture_link(PDO $db,string $user,string $wallet,string $secret,int $now): array {$session=[];$message=holder_proof_issue($session,$user,$wallet,$now);$signature=bin2hex(sodium_crypto_sign_detached($message,$secret));return holder_link_verified_wallet($db,$session,$user,$wallet,$message,$signature,$now+1);}
$user='1999999999999999999';$other='1888888888888888888';$now=1000000;
link_check(fixture_link($db,$user,$wallet,$secret,$now)['action']==='linked','valid first link');
link_check(fixture_link($db,$user,$wallet,$secret,$now+10)['action']==='reverified','reverification');
try {fixture_link($db,$other,$wallet,$secret,$now+20);throw new RuntimeException('expected conflict');}catch(RuntimeException $e){link_check($e->getMessage()==='wallet_already_linked','cross-member conflict');}
link_check((int)$db->query('SELECT COUNT(*) FROM tbl_holder_wallet_links_v1')->fetchColumn()===1,'one link');
link_check((int)$db->query('SELECT COUNT(*) FROM tbl_holder_wallet_link_audit_v1')->fetchColumn()===2,'audit excludes refused link');
$db->exec("CREATE TRIGGER fixture_fail_audit BEFORE INSERT ON tbl_holder_wallet_link_audit_v1 BEGIN SELECT RAISE(ABORT,'audit failure'); END");
try {fixture_link($db,$user,$wallet,$secret,$now+30);throw new RuntimeException('expected failure');}catch(PDOException $e){link_check(true,'audit failure raised');}
link_check((int)$db->query('SELECT revision FROM tbl_holder_wallet_links_v1')->fetchColumn()===2,'audit failure rolls back link');
$collections=['genesis'=>'genesis-collection','vip'=>'vip-collection'];
$asset=['id'=>'fixture-mint','ownership'=>['owner'=>$wallet],'grouping'=>[['group_key'=>'collection','group_value'=>$collections['genesis'],'verified'=>true]]];
$scan=holder_sync_one($db,$user,$wallet,$collections,fn()=>['items'=>[$asset]],$now+50);
link_check($scan['state']==='complete' && $scan['counts']['genesis']===1,'verified link scanned');
$status=holder_sync_status($db,$user);
link_check(count($status)===1 && $status[0]['state']==='complete','owner status displays last scan');
link_check(holder_sync_status($db,$other)===[],'other user does not see link');
$failed=holder_sync_one($db,$user,$wallet,$collections,function(){throw new RuntimeException('provider timeout');},$now+60);
link_check($failed['state']==='unknown' && $failed['counts']===null,'provider timeout never becomes zero');
link_check(holder_sync_status($db,$user)[0]['state']==='unknown','unknown most recent displayed');
$db->exec('DROP TRIGGER fixture_fail_audit');fixture_link($db,$user,$wallet,$secret,$now+70);
link_check(holder_sync_status($db,$user)[0]['state']===null,'new proof invalidates prior scan');
echo "PASS verified wallet links: $checks checks; memory database only.\n";
