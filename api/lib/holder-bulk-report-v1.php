<?php
declare(strict_types=1);
require_once __DIR__.'/holder-scan-v1.php';

/** Load the snapshot's member and candidate wallet inventory without writes. */
function holder_bulk_candidates(PDO $db): array {
    $users=$db->query('SELECT discord_id,username FROM tbl_users ORDER BY discord_id LIMIT 10001')->fetchAll(PDO::FETCH_ASSOC);
    if(count($users)>10000)throw new RuntimeException('member_limit_exceeded');
    $map=[];foreach($users as $u){$id=(string)$u['discord_id'];if(!preg_match('/\A[0-9]{17,20}\z/D',$id))continue;$map[$id]=['user_id'=>$id,'username'=>(string)($u['username']??''),'wallets'=>[],'ambiguous_wallets'=>[]];}
    $q=$db->query("SELECT user_id,wallet,'legacy_unproved' AS source FROM tbl_holder_verifications WHERE wallet IS NOT NULL AND TRIM(wallet)<>'' UNION ALL SELECT user_id,wallet,'proved_preview' AS source FROM tbl_holder_wallet_links_v1");
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){$id=(string)$r['user_id'];$wallet=(string)$r['wallet'];if(!isset($map[$id]))continue;if(!isset($map[$id]['wallets'][$wallet])||$r['source']==='proved_preview')$map[$id]['wallets'][$wallet]=$r['source'];}
    $owners=[];foreach($map as $id=>$member)foreach(array_keys($member['wallets']) as $wallet)$owners[$wallet][$id]=true;
    foreach($map as $id=>&$member)foreach(array_keys($member['wallets']) as $wallet)if(count($owners[$wallet])>1)$member['ambiguous_wallets'][]=$wallet;
    unset($member);return array_values($map);
}

/** Build a report-only observation. Provider failures cannot produce zero counts. */
function holder_bulk_observe(array $member,callable $scan,string $collection): array {
    if(!in_array($collection,['both','genesis','vip'],true))throw new InvalidArgumentException('invalid_collection');
    $out=['user_id'=>$member['user_id'],'username'=>$member['username'],'state'=>'no_wallet','wallets'=>0,'complete'=>0,'unknown'=>0,'ambiguous'=>0,'legacy_unproved'=>0,'proved_preview'=>0,'counts'=>null];$counts=['genesis'=>0,'vip'=>0];
    $ambiguous=array_fill_keys($member['ambiguous_wallets']??[],true);
    foreach($member['wallets'] as $wallet=>$source){$out['wallets']++;$out[$source]++;if(isset($ambiguous[$wallet])){$out['unknown']++;$out['ambiguous']++;continue;}try{$result=$scan($wallet);}catch(Throwable $e){$result=['complete'=>false];}if(($result['complete']??false)!==true||!isset($result['counts']['genesis'],$result['counts']['vip'])){$out['unknown']++;continue;}$out['complete']++;foreach($counts as $kind=>$_)$counts[$kind]+=$result['counts'][$kind];}
    if($out['wallets']===0)return $out;
    if($out['unknown']>0){$out['state']='unknown';return $out;}
    $out['state']='provider_reported';$out['counts']=$collection==='both'?$counts:[$collection=>$counts[$collection]];return $out;
}
