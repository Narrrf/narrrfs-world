<?php
declare(strict_types=1);
require_once __DIR__.'/mouse-missions-v1.php';

/** Enqueue a logical event once, inside the caller's existing transaction.
 * Return is notification of an outcome, never proof that a reward was credited.
 */
function mm_queue_run(PDO $db,array $run,string $event,int $now): void {
    $result=json_decode($run['result_json'],true,512,JSON_THROW_ON_ERROR);
    $targets=['personal'];
    if($event==='returned'&&$result['won'])$targets[]='glory';
    foreach($targets as $target)mm_rows($db,'INSERT OR IGNORE INTO tbl_mouse_mission_outbox(run_id,event,target,available_at) VALUES(?,?,?,?)',[$run['run_id'],$event,$target,$now]);
}

/** Build a small bot-only delivery record from current run state; no wallet or
 * private future combat appears here. Discord formatting remains in its adapter.
 */
function mm_notification(array $run,array $outbox): array {
    $snapshot=json_decode($run['snapshot_json'],true,512,JSON_THROW_ON_ERROR);
    $result=json_decode($run['result_json'],true,512,JSON_THROW_ON_ERROR);
    $reward=$run['state']==='claimed'?json_decode($run['reward_json'],true):null;
    return ['outbox_id'=>(int)$outbox['outbox_id'],'run_id'=>$run['run_id'],'event'=>$outbox['event'],'target'=>$outbox['target'],
        'user_id'=>$run['user_id'],'title'=>$snapshot['config']['title'],'background'=>$snapshot['background'],
        'crew'=>array_map(fn($m)=>$m['custom_name'],$snapshot['crew']),'won'=>(bool)$result['won'],
        'reward_claimed'=>$run['state']==='claimed','reward'=>$reward,'footer'=>'Mouse Missions · Return #'.$outbox['outbox_id'],
        'lease_token'=>$outbox['lease_token'],'lease_until'=>(int)$outbox['lease_until'],'attempts'=>(int)$outbox['attempts']];
}

/** A bounded restart-safe sweep works even when no player opens the website.
 * One worker transaction discovers due returns and claims independent leases.
 * Discord delivery is at-least-once; footer lookup reduces resend duplicates.
 */
function mm_outbox_lease(PDO $db,array $targets,int $limit,int $now): array {
    if(!$targets||array_diff($targets,['personal','glory']))throw new MouseMissionError('invalid_delivery_targets',422);
    $limit=mm_int($limit,'batch_limit',1,20);$db->exec('BEGIN IMMEDIATE');
    try{
        $due=mm_rows($db,"SELECT r.* FROM tbl_mouse_mission_runs r WHERE r.ready_at<=? AND r.state IN ('travelling','won','defeated','claimed') AND NOT EXISTS(SELECT 1 FROM tbl_mouse_mission_outbox o WHERE o.run_id=r.run_id AND o.event='returned' AND o.target='personal') ORDER BY r.ready_at LIMIT 50",[$now]);
        foreach($due as $run){
            if($run['state']!=='claimed'&&!mm_ownership_ok($db,$run)){
                mm_rows($db,"UPDATE tbl_mouse_mission_runs SET state='failed_transfer',reward_json='[]' WHERE run_id=?",[$run['run_id']]);mm_release($db,$run['run_id']);mm_audit($db,'mission_notifier','failed_transfer',$run['run_id']);$run['state']='failed_transfer';mm_queue_run($db,$run,'failed_transfer',$now);
            }else mm_queue_run($db,$run,'returned',$now);
        }
        foreach(mm_rows($db,"SELECT r.* FROM tbl_mouse_mission_runs r WHERE r.state IN ('recalled','failed_transfer') AND NOT EXISTS(SELECT 1 FROM tbl_mouse_mission_outbox o WHERE o.run_id=r.run_id AND o.event=r.state AND o.target='personal') ORDER BY r.started_at LIMIT 50") as $run)mm_queue_run($db,$run,$run['state'],$now);
        // A transfer observed before delivery must not announce a victory.
        mm_rows($db,"UPDATE tbl_mouse_mission_outbox SET state='failed',last_error='ownership_changed',lease_token=NULL,lease_until=NULL WHERE event='returned' AND state IN ('pending','leased') AND run_id IN (SELECT run_id FROM tbl_mouse_mission_runs WHERE state='failed_transfer')");
        mm_rows($db,"UPDATE tbl_mouse_mission_outbox SET state='failed',last_error='retry_limit',lease_token=NULL WHERE attempts>=8 AND (state='pending' OR (state='leased' AND lease_until<=?))",[$now]);
        $marks=implode(',',array_fill(0,count($targets),'?'));
        $rows=mm_rows($db,"SELECT * FROM tbl_mouse_mission_outbox WHERE target IN ($marks) AND attempts<8 AND ((state='pending' AND available_at<=?) OR (state='leased' AND lease_until<=?)) ORDER BY outbox_id LIMIT $limit",[...$targets,$now,$now]);
        $batch=[];
        foreach($rows as $row){
            $token=bin2hex(random_bytes(24));$row['lease_token']=$token;$row['lease_until']=$now+120;$row['attempts']=(int)$row['attempts']+1;
            mm_rows($db,"UPDATE tbl_mouse_mission_outbox SET state='leased',attempts=attempts+1,lease_token=?,lease_until=? WHERE outbox_id=?",[$token,$now+120,$row['outbox_id']]);
            $run=mm_one($db,'SELECT * FROM tbl_mouse_mission_runs WHERE run_id=?',[$row['run_id']]);$batch[]=mm_notification($run,$row);
        }
        $db->exec('COMMIT');return $batch;
    }catch(Throwable $e){$db->exec('ROLLBACK');throw $e;}
}

/** Acknowledge only the current lease; stale workers cannot overwrite a retry.
 * DM failures and channel failures are independent records and never affect loot.
 */
function mm_outbox_ack(PDO $db,array $in,int $now): array {
    $id=mm_int($in['outbox_id']??null,'outbox_id',1,PHP_INT_MAX);$token=$in['lease_token']??'';
    if(!is_string($token)||!preg_match('/^[a-f0-9]{48}$/D',$token))throw new MouseMissionError('invalid_lease_token',422);
    $action=$in['action']??'';if(!in_array($action,['sent','retry','failed'],true))throw new MouseMissionError('invalid_ack_action',422);
    $db->exec('BEGIN IMMEDIATE');
    try{
        $row=mm_one($db,'SELECT * FROM tbl_mouse_mission_outbox WHERE outbox_id=?',[$id]);
        if(!$row||!is_string($row['lease_token'])||!hash_equals($row['lease_token'],$token))throw new MouseMissionError('lease_conflict');
        if($action==='sent'&&$row['state']==='sent'){
            if(($in['channel_id']??null)!==$row['channel_id']||($in['message_id']??null)!==$row['message_id'])throw new MouseMissionError('acknowledgement_conflict');
            $db->exec('COMMIT');return ['replayed'=>true];
        }
        if($row['state']!=='leased'||(int)$row['lease_until']<$now)throw new MouseMissionError('lease_expired');
        if($action==='sent'){
            foreach(['channel_id','message_id'] as $field)if(!is_string($in[$field]??null)||!preg_match('/^\d{17,20}$/D',$in[$field]))throw new MouseMissionError('invalid_'.$field,422);
            mm_rows($db,"UPDATE tbl_mouse_mission_outbox SET state='sent',message_id=?,channel_id=?,last_error=NULL WHERE outbox_id=?",[$in['message_id'],$in['channel_id'],$id]);
        }else{
            $error=$in['error_code']??'delivery_failed';if(!is_string($error)||!preg_match('/^[a-z0-9_]{1,60}$/D',$error))throw new MouseMissionError('invalid_error_code',422);
            $delay=mm_int($in['retry_after']??60,'retry_after',10,3600);
            mm_rows($db,'UPDATE tbl_mouse_mission_outbox SET state=?,available_at=?,last_error=?,lease_token=NULL,lease_until=NULL WHERE outbox_id=?',[$action==='failed'?'failed':'pending',$now+$delay,$error,$id]);
        }
        $db->exec('COMMIT');return ['replayed'=>false];
    }catch(Throwable $e){$db->exec('ROLLBACK');throw $e;}
}
