<?php
declare(strict_types=1);
// Disposable SQLite and injected provider/role fixtures only; never use live APIs.
require __DIR__.'/api/lib/genesis-cohort-roles-v1.php';
$n=0;function cohort_role_check(bool $ok,string $label): void {global $n;$n++;if(!$ok)throw new RuntimeException($label);}
$user='111111111111111111';$other='222222222222222222';
$wallet=str_repeat('3',44);$wallet2=str_repeat('4',44);$post=str_repeat('7',44);
$map=genesis_cohort_role_map();$first=array_key_first($map);
$db=new SQLite3(':memory:');$db->exec('CREATE TABLE tbl_holder_wallet_links_v1(user_id TEXT,wallet TEXT,proof_method TEXT,verified_at INTEGER)');
$q=$db->prepare("INSERT INTO tbl_holder_wallet_links_v1 VALUES(?,?,'message_ed25519',1)");
$insert=static function($u,$w)use($q){$q->reset();$q->bindValue(1,$u);$q->bindValue(2,$w);$q->execute();};
$insert($user,$wallet);$insert($user,$wallet2);
$wallets=genesis_cohort_proved_wallets($db,$user);
$asset=static fn($id,$owner,$burnt=false)=>['id'=>$id,'ownership'=>['owner'=>$owner],'burnt'=>$burnt,'grouping'=>[['group_key'=>'collection','group_value'=>'AtJCkW4as31C7cF4zQbZdvTt488ejUuacgynZpohVmML']]];
$calls=[];$grant=static function($action,$id,$role)use(&$calls){$calls[]=[$action,$id,$role];return ['success'=>true];};
$transport=static fn($w)=>['items'=>[$asset($w===$wallet?$first:$post,$w)]];
$result=genesis_cohort_sync($db,$user,$wallets,$transport,$grant);
cohort_role_check($result['success'] && $result['first_1k_count']===1 && $result['post_1k_count']===1,'all registered wallets included');
cohort_role_check(array_column($calls,2)===['1580327799045230592','1581085815830741074'],'only exact cohort roles granted');
cohort_role_check(array_unique(array_column($calls,0))===['add_role'],'website cannot remove roles');
$calls=[];$result=genesis_cohort_sync($db,$user,$wallets,static fn()=>['items'=>[]],$grant);
cohort_role_check($result['success'] && !$result['attempted'] && $calls===[],'complete zero leaves existing roles untouched');
$result=genesis_cohort_sync($db,$user,$wallets,static fn($w)=>$w===$wallet?['items'=>[$asset($first,$w)]]:['error'=>'fixture outage'],$grant);
cohort_role_check(!$result['success'] && $calls===[],'one failed wallet prevents all actions');
$result=genesis_cohort_sync($db,$user,$wallets,static fn($w)=>['items'=>[$asset($post,$w,true)]],$grant);
cohort_role_check($result['success'] && $result['post_1k_count']===0 && $calls===[],'burnt NFTs do not grant roles');
$result=genesis_cohort_sync($db,$user,$wallets,static fn($w)=>['items'=>[$asset($post,'wrong-owner')]],$grant);
cohort_role_check(!$result['success'] && $calls===[],'wrong owner is unknown');
$unverified=$asset($post,$wallet);$unverified['grouping'][0]['verified']=false;
$result=genesis_cohort_sync($db,$user,$wallets,static fn()=>['items'=>[$unverified]],$grant);
cohort_role_check(!$result['success'] && $calls===[],'explicit unverified grouping is unknown');
$insert($other,$wallet);
cohort_role_check(genesis_cohort_proved_wallets($db,$user)===null,'shared wallet refused');
$result=genesis_cohort_sync($db,$user,$wallets,$transport,$grant);
cohort_role_check(!$result['success'] && $calls===[],'changed or ambiguous bindings cannot grant');
$db->exec("DELETE FROM tbl_holder_wallet_links_v1 WHERE user_id='$other'");
$db->exec("UPDATE tbl_holder_wallet_links_v1 SET proof_method='legacy_registered'");
cohort_role_check(genesis_cohort_proved_wallets($db,$user)===null,'legacy registered bindings cannot authorize website grants');
$db->exec("UPDATE tbl_holder_wallet_links_v1 SET proof_method='message_ed25519'");
$emptyDb=new SQLite3(':memory:');
cohort_role_check(genesis_cohort_proved_wallets($emptyDb,$user)===null,'missing proof schema leaves roles unchanged without warnings');
$result=genesis_cohort_sync($db,$user,$wallets,$transport,static fn()=>['success'=>false]);
cohort_role_check(!$result['success'] && count($result['errors'])===2,'Discord failure reported honestly');
try {genesis_cohort_role_map(__DIR__.'/not-a-cohort-fixture.php');cohort_role_check(false,'missing cohort accepted');}
catch(RuntimeException $e){cohort_role_check($e->getMessage()==='cohort_unavailable','missing cohort fails closed');}
$temp=tempnam(sys_get_temp_dir(),'cohort-role-');
try {file_put_contents($temp,'<?php return ["tokens"=>[]];');try{genesis_cohort_role_map($temp);cohort_role_check(false,'empty cohort accepted');}catch(RuntimeException $e){cohort_role_check(true,'empty cohort fails closed');}}
finally {unlink($temp);}
$endpoint=file_get_contents(__DIR__.'/api/user/save-verified-nft-scan.php');
cohort_role_check(strpos($endpoint,'$cohortWallets = genesis_cohort_proved_wallets')<strpos($endpoint,"\$db->exec('BEGIN TRANSACTION')"),'capture associations before browser snapshot writes');
cohort_role_check(!str_contains($endpoint,'SELECT DISTINCT token_id'),'cohort authorization never reads browser-persisted mint list');
echo "PASS cohort role sync: $n checks; disposable DB, mocked provider and Discord only.\n";
