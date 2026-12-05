<?php
declare(strict_types=1);
/** Durable notification/aggregate tests. Only a disposable sandbox copy is writable. */
require_once __DIR__.'/api/lib/mouse-missions-outbox-v1.php';
$source=getenv('NARRRFS_TEST_DB_SOURCE');if(!$source||!is_file($source))throw new RuntimeException('Explicit prepared sandbox source required.');
$file=tempnam(sys_get_temp_dir(),'mission-outbox-');copy($source,$file);$db=mm_open($file);$n=0;$user='1999999999999999999';
function outbox_check(bool $ok,string $label): void{global $n;$n++;if(!$ok)throw new RuntimeException('FAIL '.$label);}
function outbox_reject(callable $fn,string $code):void{try{$fn();}catch(MouseMissionError $e){outbox_check($e->publicCode===$code,'expected '.$code);return;}throw new RuntimeException('Expected '.$code);}
function outbox_depart(string $token,int $now):array{global $db,$user;$version=(int)mm_one($db,'SELECT version FROM tbl_mouse_mission_levels WHERE level_id=1')['version'];return mm_depart($db,$user,['action'=>'depart','idempotency_key'=>bin2hex(random_bytes(16)),'level_id'=>1,'version'=>$version,'days'=>1,'tokens'=>[$token],'equipment'=>[]],$now);}
try{
    $db->exec('DELETE FROM tbl_mouse_mission_outbox;DELETE FROM tbl_mouse_mission_mouse_locks;DELETE FROM tbl_mouse_mission_item_locks;DELETE FROM tbl_mouse_mission_receipts;DELETE FROM tbl_mouse_mission_runs;DELETE FROM tbl_mouse_mission_audit');
    mm_rows($db,"DELETE FROM tbl_user_scores WHERE user_id=? AND game='mouse_missions'",[$user]);
    $c=mm_default_level('Alien Planet');$c['active']=true;$c['entry_cost']=0;$c['recall_cost']=0;$c['reward_min']=100;$c['reward_max']=100;$c['loot']=[];$c['encounters'][0]['hp']=1;$c['encounters']=[$c['encounters'][0]];
    mm_rows($db,'UPDATE tbl_mouse_mission_levels SET config_json=? WHERE level_id=1',[mm_json($c)]);
    $now=time();$a=outbox_depart('preview-mouse-1',$now);$total=mm_balance($db,$user)['total'];
    outbox_check(mm_outbox_lease($db,['personal','glory'],10,$now)===[],'future adventures cannot notify');
    outbox_check(mm_stats($db,$now,$user)['victories']===0,'future wins not leaked into stats');
    $batch=mm_outbox_lease($db,['personal','glory'],10,$now+86401);outbox_check(count($batch)===2,'winner queued personal and glory without page view');
    outbox_check($batch[0]['reward_claimed']===false&&$batch[0]['reward']===null,'unclaimed notifications do not claim payment');
    outbox_check(mm_outbox_lease($db,['personal','glory'],10,$now+86401)===[],'leased jobs not handed out twice');
    outbox_check(mm_balance($db,$user)['total']===$total,'notification discovery does not pay rewards');
    $dm=array_values(array_filter($batch,fn($j)=>$j['target']==='personal'))[0];$glory=array_values(array_filter($batch,fn($j)=>$j['target']==='glory'))[0];
    $ack=['action'=>'sent','outbox_id'=>$dm['outbox_id'],'lease_token'=>$dm['lease_token'],'channel_id'=>'111111111111111111','message_id'=>'222222222222222222'];
    mm_outbox_ack($db,$ack,$now+86402);outbox_check(mm_outbox_ack($db,$ack,$now+86403)['replayed'],'delivery ack replay safe');
    outbox_reject(fn()=>mm_outbox_ack($db,array_replace($ack,['message_id'=>'333333333333333333']),$now+86403),'acknowledgement_conflict');
    mm_outbox_ack($db,['action'=>'retry','outbox_id'=>$glory['outbox_id'],'lease_token'=>$glory['lease_token'],'error_code'=>'discord_unavailable','retry_after'=>60],$now+86402);
    outbox_check(mm_outbox_lease($db,['glory'],10,$now+86420)===[],'retry delay respected');
    $retry=mm_outbox_lease($db,['glory'],10,$now+86463)[0];outbox_check($retry['attempts']===2&&$retry['lease_token']!==$glory['lease_token'],'retry uses new fenced lease');
    outbox_reject(fn()=>mm_outbox_ack($db,['action'=>'sent','outbox_id'=>$glory['outbox_id'],'lease_token'=>$glory['lease_token'],'channel_id'=>'111111111111111111','message_id'=>'222222222222222222'],$now+86464),'lease_conflict');
    $reclaimed=mm_outbox_lease($db,['glory'],10,$now+86600)[0];outbox_check($reclaimed['attempts']===3,'crashed worker lease reclaimed');
    mm_outbox_ack($db,['action'=>'sent','outbox_id'=>$reclaimed['outbox_id'],'lease_token'=>$reclaimed['lease_token'],'channel_id'=>'111111111111111111','message_id'=>'333333333333333333'],$now+86601);
    mm_finish($db,$user,['action'=>'claim','run_id'=>$a['run_id'],'idempotency_key'=>bin2hex(random_bytes(16))],$now+86602);
    outbox_check(mm_outbox_lease($db,['personal','glory'],10,$now+86603)===[],'claim does not duplicate return announcement');
    outbox_check(mm_stats($db,$now+86603,$user)['earned']===100,'personal stats count paid rewards');
    $public=mm_community($db,$now+86603);outbox_check($public['stats']['victories']===1&&$public['stats']['participants']===1,'community counts actual returned crews');
    outbox_check($public['heroes'][0]['credited_dspoinc']===100,'glory board shows credited amount after claim');
    outbox_check(!str_contains(mm_json($public),'wallet')&&!str_contains(mm_json($public),$user),'public board excludes wallet and account ID');
    $b=outbox_depart('preview-mouse-2',$now);mm_finish($db,$user,['action'=>'recall','run_id'=>$b['run_id'],'idempotency_key'=>bin2hex(random_bytes(16))],$now+1);
    $recall=mm_outbox_lease($db,['personal','glory'],10,$now+2);outbox_check(count($recall)===1&&$recall[0]['event']==='recalled'&&$recall[0]['target']==='personal','recall sends only personal closure');
    mm_outbox_ack($db,['action'=>'failed','outbox_id'=>$recall[0]['outbox_id'],'lease_token'=>$recall[0]['lease_token'],'error_code'=>'direct_messages_closed'],$now+3);
    $cRun=outbox_depart('preview-mouse-3',$now);mm_rows($db,"UPDATE tbl_nft_ownership SET wallet='preview-transfer-test' WHERE token_id='preview-mouse-3'");
    $transfer=mm_outbox_lease($db,['personal','glory'],10,$now+4);outbox_check(count($transfer)===1&&$transfer[0]['event']==='failed_transfer','transfer failure notified without glory');
    outbox_check(mm_stats($db,$now+90000,$user)['returned']===1,'recall and transfer not counted as battle victories');
    mm_outbox_ack($db,['action'=>'failed','outbox_id'=>$transfer[0]['outbox_id'],'lease_token'=>$transfer[0]['lease_token'],'error_code'=>'direct_messages_closed'],$now+5);
    $d=outbox_depart('preview-mouse-4',$now);$leased=mm_outbox_lease($db,['personal','glory'],10,$now+86401);
    mm_rows($db,"UPDATE tbl_nft_ownership SET wallet='preview-transfer-test' WHERE token_id='preview-mouse-4'");
    $afterTransfer=mm_outbox_lease($db,['personal','glory'],10,$now+86402);outbox_check(count($afterTransfer)===1&&$afterTransfer[0]['event']==='failed_transfer','pending victory invalidated after observed transfer');
    $old=mm_one($db,"SELECT COUNT(*) AS n FROM tbl_mouse_mission_outbox WHERE run_id=? AND event='returned' AND state='failed'",[$d['run_id']]);outbox_check((int)$old['n']===2,'both stale return targets invalidated');
    outbox_check(mm_one($db,'PRAGMA integrity_check')['integrity_check']==='ok','outbox fixture integrity');
    echo "PASS Mouse Missions notifications/statistics: $n assertions. No Discord connection.\n";
}finally{unset($e);$db=null;gc_collect_cycles();unlink($file);}
