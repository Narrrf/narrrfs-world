<?php
declare(strict_types=1);
require __DIR__.'/api/lib/holder-bulk-report-v1.php';
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db->exec("CREATE TABLE tbl_users(discord_id TEXT,username TEXT);CREATE TABLE tbl_holder_verifications(user_id TEXT,wallet TEXT);CREATE TABLE tbl_holder_wallet_links_v1(user_id TEXT,wallet TEXT);INSERT INTO tbl_users VALUES('111111111111111111','One'),('222222222222222222','Two');INSERT INTO tbl_holder_verifications VALUES('111111111111111111','wallet-a'),('111111111111111111','wallet-a'),('111111111111111111','wallet-b');INSERT INTO tbl_holder_wallet_links_v1 VALUES('111111111111111111','wallet-a');");
$n=0;function bulk_check(bool $ok,string $label):void{global $n;$n++;if(!$ok)throw new RuntimeException('FAIL '.$label);}
$members=holder_bulk_candidates($db);bulk_check(count($members)===2,'all snapshot users included');bulk_check(count($members[0]['wallets'])===2 && $members[0]['wallets']['wallet-a']==='proved_preview','deduplicated and proved label preferred');
$good=fn($w)=>['complete'=>true,'counts'=>['genesis'=>$w==='wallet-a'?2:3,'vip'=>1]];
$r=holder_bulk_observe($members[0],$good,'both');bulk_check($r['counts']===['genesis'=>5,'vip'=>2]&&$r['legacy_unproved']===1,'sum labels and counts');
$r=holder_bulk_observe($members[0],$good,'vip');bulk_check($r['counts']===['vip'=>2],'collection filter');
$r=holder_bulk_observe($members[0],fn($w)=>$w==='wallet-a'?$good($w):['complete'=>false],'both');bulk_check($r['state']==='unknown'&&$r['counts']===null,'partial scan unknown');
bulk_check(holder_bulk_observe($members[1],$good,'both')['state']==='no_wallet','no wallet unknown');
$db->exec("INSERT INTO tbl_holder_verifications VALUES('222222222222222222','wallet-a')");
$ambiguous=holder_bulk_candidates($db);
$r=holder_bulk_observe($ambiguous[0],$good,'both');bulk_check($r['state']==='unknown' && $r['ambiguous']===1 && $r['counts']===null,'shared wallet makes aggregate unknown');
$r=holder_bulk_observe($ambiguous[1],$good,'both');bulk_check($r['state']==='unknown' && $r['ambiguous']===1,'all affected members flagged');
echo "PASS bulk holder report: $n checks; memory DB and mock provider only.\n";
