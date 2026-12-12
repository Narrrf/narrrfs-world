<?php
declare(strict_types=1);
/** Protected operations tested only on a NEW disposable copy of the prepared sandbox. */
require_once __DIR__.'/api/lib/mouse-missions-v1.php';
require_once __DIR__.'/api/lib/mouse-missions-availability.php';
if(($argv[1]??'')==='--worker'){
    $db=mm_open($argv[2]);while(!is_file($argv[4]))usleep(1000);
    $input=json_decode($argv[3],true);
    try{echo mm_json(($input['action']??'')==='depart'?mm_depart($db,'1999999999999999999',$input,time()):mm_finish($db,'1999999999999999999',$input,time()));}catch(Throwable $e){echo mm_json(['error'=>$e->getMessage()]);}exit;
}
$source=getenv('NARRRFS_TEST_DB_SOURCE');if(!$source||!is_file($source))throw new RuntimeException('Explicit prepared sandbox source required.');
$file=tempnam(sys_get_temp_dir(),'mission-tests-');copy($source,$file);$db=mm_open($file);$user='1999999999999999999';$n=0;
/** Assert a meaningful observable invariant. */
function verify(bool $condition,string $message):void{global $n;$n++;if(!$condition)throw new RuntimeException('FAIL '.$message);}
/** Require the exact public business failure rather than accepting any exception. */
function rejects(callable $fn,string $code):void{try{$fn();}catch(MouseMissionError $e){verify($e->publicCode===$code,'expected '.$code.' got '.$e->publicCode);return;}throw new RuntimeException('Expected rejection '.$code);}
/** Construct a fresh request while preserving explicitly supplied replay keys. */
function request_data(array $extra=[]):array{return $extra+['action'=>'depart','idempotency_key'=>bin2hex(random_bytes(16)),'level_id'=>1,'version'=>1,'days'=>1,'tokens'=>['preview-mouse-1'],'equipment'=>[]];}
/** Restore only test fixtures in the disposable file; never alter its source. */
function reset_fixture():void{global $db,$user;if(mm_one($db,"SELECT 1 FROM sqlite_master WHERE name='tbl_mouse_mission_outbox'"))$db->exec('DELETE FROM tbl_mouse_mission_outbox');$db->exec('DELETE FROM tbl_mouse_mission_mouse_locks;DELETE FROM tbl_mouse_mission_item_locks;DELETE FROM tbl_mouse_mission_receipts;DELETE FROM tbl_mouse_mission_runs;DELETE FROM tbl_mouse_mission_audit');mm_rows($db,"DELETE FROM tbl_user_scores WHERE user_id=? AND game='mouse_missions'",[$user]);mm_rows($db,"DELETE FROM tbl_score_adjustments WHERE user_id=? AND reason LIKE 'Mouse Mission%'",[$user]);}
try{
    reset_fixture();
    verify(mouse_missions_filter_support(new PDO('sqlite::memory:'),[['genetic_item_id'=>123]])===[['genetic_item_id'=>123]],'old schema profile compatibility');
    $db->exec('UPDATE tbl_mouse_mission_levels SET version=1');
    $levels=mm_rows($db,'SELECT * FROM tbl_mouse_mission_levels ORDER BY level_id');verify(count($levels)===47,'47 Genesis backgrounds');
    $level=$levels[0];$c=mm_default_level($level['background']);$c['active']=true;$c['entry_cost']=100;$c['recall_cost']=500;$c['reward_min']=1000;$c['reward_max']=1000;$c['budget_dspoinc']=10000000;
    $c['encounters']=[['name'=>'Practice Rind Dragon','hp'=>1,'attack'=>1,'defense'=>0,'tactic'=>'guard','intro'=>'The dragon guards the cheese.','victory'=>'The crew wins the cheese.','defeat'=>'The dragon holds the cheese.']];
    $store=mm_one($db,'SELECT item_id,quantity FROM tbl_store_items WHERE is_active=1 LIMIT 1');$genetic=mm_one($db,'SELECT catalog_id FROM tbl_genetic_trait_catalog WHERE is_active=1 AND is_visible=1 LIMIT 1');
    $c['loot']=[['kind'=>'store','id'=>(int)$store['item_id'],'quantity'=>1,'chance_pct'=>100],['kind'=>'genetic','id'=>(int)$genetic['catalog_id'],'quantity'=>1,'chance_pct'=>100]];
    $save=mm_save_level($db,$user,['idempotency_key'=>bin2hex(random_bytes(16)),'action'=>'save_level','level_id'=>1,'version'=>1,'config'=>$c]);verify($save['version']===2,'owner version increments');
    rejects(fn()=>mm_save_level($db,$user,['idempotency_key'=>bin2hex(random_bytes(16)),'level_id'=>1,'version'=>1,'config'=>$c]),'version_conflict');
    $req=request_data(['version'=>2]);$before=mm_balance($db,$user)['total'];$now=time();$start=mm_depart($db,$user,$req,$now);
    verify(mm_balance($db,$user)['total']===$before-100,'entry debit');verify(count(mm_rows($db,'SELECT * FROM tbl_mouse_mission_mouse_locks'))===1,'mouse reserved');
    $replay=mm_depart($db,$user,$req,$now);verify($replay['run_id']===$start['run_id']&&$replay['replayed'],'departure replay');verify(mm_balance($db,$user)['total']===$before-100,'replay no double debit');
    $changed=$req;$changed['days']=2;rejects(fn()=>mm_depart($db,$user,$changed,$now),'idempotency_key_reused');
    rejects(fn()=>mm_depart($db,$user,request_data(['version'=>2]),$now),'mouse_unavailable');
    rejects(fn()=>mm_depart($db,$user,request_data(['version'=>2,'tokens'=>['preview-mouse-2','preview-mouse-2']]),$now),'invalid_squad');
    rejects(fn()=>mm_depart($db,'1888888888888888888',request_data(['version'=>2]),$now),'named_verified_mouse_required');
    rejects(fn()=>mm_depart($db,$user,request_data(['version'=>1,'tokens'=>['preview-mouse-2']]),$now),'level_changed_refresh');
    rejects(fn()=>mm_finish($db,$user,['action'=>'claim','run_id'=>$start['run_id'],'idempotency_key'=>bin2hex(random_bytes(16))],$now),'mission_not_ready');
    rejects(fn()=>mm_finish($db,'1888888888888888888',['action'=>'claim','run_id'=>$start['run_id'],'idempotency_key'=>bin2hex(random_bytes(16))],$now+86401),'mission_not_found');
    $view=mm_base($db,$user,$now);verify($view['runs'][0]['reward']===null&&$view['runs'][0]['report']===[],'future rewards and battles private');
    $geneticBefore=(int)mm_one($db,'SELECT COUNT(*) AS n FROM tbl_user_genetic_items WHERE user_id=?',[$user])['n'];
    $claim=['action'=>'claim','run_id'=>$start['run_id'],'idempotency_key'=>bin2hex(random_bytes(16))];$got=mm_finish($db,$user,$claim,$now+86401);
    verify($got['reward']['dspoinc']===1000,'expected reward');verify(mm_balance($db,$user)['total']===$before+900,'paired ledger total');
    verify((int)mm_one($db,'SELECT COUNT(*) AS n FROM tbl_user_genetic_items WHERE user_id=?',[$user])['n']===$geneticBefore+1,'genetic grant');
    verify((int)mm_one($db,'SELECT quantity FROM tbl_store_items WHERE item_id=?',[$store['item_id']])['quantity']===(int)$store['quantity'],'catalog stock unchanged');
    mm_finish($db,$user,$claim,$now+86401);verify(mm_balance($db,$user)['total']===$before+900,'claim replay no double credit');
    verify(count(mm_rows($db,'SELECT * FROM tbl_mouse_mission_mouse_locks'))===0,'claim releases mouse');
    verify((int)mm_one($db,'SELECT COUNT(*) AS n FROM tbl_score_adjustments WHERE user_id=? AND reason LIKE ?',[$user,'Mouse Mission%'])['n']===2,'paired adjustment history');
    rejects(fn()=>mm_finish($db,$user,['action'=>'claim','run_id'=>$start['run_id'],'idempotency_key'=>bin2hex(random_bytes(16))],$now+86401),'mission_already_closed');
    reset_fixture();
    $start=mm_depart($db,$user,request_data(['version'=>2]),$now);$claim=['action'=>'claim','run_id'=>$start['run_id'],'idempotency_key'=>bin2hex(random_bytes(16))];
    mm_rows($db,'UPDATE tbl_store_items SET is_active=0 WHERE item_id=?',[$store['item_id']]);$total=mm_balance($db,$user)['total'];
    rejects(fn()=>mm_finish($db,$user,$claim,$now+86401),'reward_catalog_unavailable');verify(mm_balance($db,$user)['total']===$total,'unavailable catalog rollback');verify(count(mm_rows($db,'SELECT * FROM tbl_mouse_mission_mouse_locks'))===1,'failed claim keeps reservation for retry');
    mm_rows($db,'UPDATE tbl_store_items SET is_active=1 WHERE item_id=?',[$store['item_id']]);mm_finish($db,$user,$claim,$now+86401);verify(mm_balance($db,$user)['total']===$total+1000,'failed claim retry safe');
    reset_fixture();
    mm_rows($db,'INSERT INTO tbl_user_inventory(user_id,item_id,quantity) VALUES(?,33,2)',[$user]);
    $gear=mm_equipment($db,$user);$g=array_values(array_filter($gear,fn($x)=>$x['kind']==='genetic'))[0];$s=array_values(array_filter($gear,fn($x)=>$x['kind']==='store'))[0];
    verify(count(array_filter($gear,fn($x)=>$x['kind']==='store'&&!in_array(strtolower(trim($x['title'])),['green elixir','blue elixir','red elixir'],true)))===0,'non-elixir store items excluded from mission equipment');
    $start=mm_depart($db,$user,request_data(['version'=>2,'equipment'=>[['kind'=>'genetic','id'=>$g['id']],['kind'=>'store','id'=>$s['id']]]]),$now);
    verify(mouse_missions_filter_support($db,[['genetic_item_id'=>$g['id']]])===[],'profile excludes mission-reserved support');
    rejects(fn()=>mm_depart($db,$user,request_data(['version'=>2,'tokens'=>['preview-mouse-2'],'equipment'=>[['kind'=>'genetic','id'=>$g['id']]]]),$now),'equipment_unavailable');
    try{mm_rows($db,'UPDATE tbl_user_inventory SET quantity=0 WHERE inventory_id=?',[$s['id']]);throw new RuntimeException('missing store guard');}catch(PDOException $e){verify(str_contains($e->getMessage(),'inventory_reserved_on_mission'),'reserved quantity guard');}
    try{mm_rows($db,'UPDATE tbl_user_genetic_items SET is_listed_for_sale=1 WHERE genetic_item_id=?',[$g['id']]);throw new RuntimeException('missing listing guard');}catch(PDOException $e){verify(str_contains($e->getMessage(),'genetic_item_reserved_on_mission'),'reserved genetic listing guard');}
    try{mm_rows($db,"INSERT INTO tbl_mousefight_participants(fight_id,user_id,token_id) VALUES('preview-fight',?,'preview-mouse-1')",[$user]);throw new RuntimeException('missing combat guard');}catch(PDOException $e){verify(str_contains($e->getMessage(),'mouse_reserved_on_mission'),'combat entry guard');}
    $recall=['action'=>'recall','run_id'=>$start['run_id'],'idempotency_key'=>bin2hex(random_bytes(16))];$total=mm_balance($db,$user)['total'];mm_finish($db,$user,$recall,$now);mm_finish($db,$user,$recall,$now);verify(mm_balance($db,$user)['total']===$total-500,'recall charged once');verify(count(mm_rows($db,'SELECT * FROM tbl_mouse_mission_item_locks'))===0,'recall releases equipment');
    reset_fixture();$start=mm_depart($db,$user,request_data(['version'=>2]),$now);
    mm_rows($db,"UPDATE tbl_nft_ownership SET wallet='transferred-preview' WHERE token_id='preview-mouse-1'");
    verify(mm_one($db,'SELECT state FROM tbl_mouse_mission_runs WHERE run_id=?',[$start['run_id']])['state']==='failed_transfer','transfer fails crew');verify(count(mm_rows($db,'SELECT * FROM tbl_mouse_mission_mouse_locks'))===0,'transfer releases crew');
    mm_rows($db,"UPDATE tbl_nft_ownership SET wallet='preview-wallet' WHERE token_id='preview-mouse-1'");verify(mm_one($db,'SELECT state FROM tbl_mouse_mission_runs WHERE run_id=?',[$start['run_id']])['state']==='failed_transfer','transfer back cannot recover rewards');
    reset_fixture();$c['encounters'][0]['hp']=100000;$c['encounters'][0]['attack']=10000;
    mm_rows($db,'UPDATE tbl_mouse_mission_levels SET config_json=? WHERE level_id=1',[mm_json($c)]);$start=mm_depart($db,$user,request_data(['version'=>2]),$now);$got=mm_finish($db,$user,['action'=>'claim','run_id'=>$start['run_id'],'idempotency_key'=>bin2hex(random_bytes(16))],$now+86401);verify($got['reward']['dspoinc']===200,'defeat reduced payout');
    $crew=[mm_mouse($db,$user,'preview-mouse-1')];$battle=mm_battle($crew,[],$c,'Dark Forest','fixed-seed');verify($battle===mm_battle($crew,[],$c,'Dark Forest','fixed-seed'),'reproducible server combat');verify($battle['background_helpers']===['Pip the Pathfinder'],'background guide bonus');
    reset_fixture();$total=mm_balance($db,$user)['total'];mm_rows($db,"CREATE TRIGGER test_fail_audit BEFORE INSERT ON tbl_mouse_mission_audit BEGIN SELECT RAISE(ABORT,'forced_audit_failure'); END");
    try{mm_depart($db,$user,request_data(['version'=>2]),$now);throw new RuntimeException('audit failure not raised');}catch(PDOException){verify(mm_balance($db,$user)['total']===$total,'audit failure rolls back debit');verify(count(mm_rows($db,'SELECT * FROM tbl_mouse_mission_runs'))===0,'audit failure rolls back run');verify(count(mm_rows($db,'SELECT * FROM tbl_mouse_mission_mouse_locks'))===0,'audit failure rolls back reservations');}
    $db->exec('DROP TRIGGER test_fail_audit');
    verify(mm_one($db,'PRAGMA integrity_check')['integrity_check']==='ok','fixture integrity');
    reset_fixture();
    $c['budget_dspoinc']=0;mm_rows($db,'UPDATE tbl_mouse_mission_levels SET config_json=? WHERE level_id=1',[mm_json($c)]);
    rejects(fn()=>mm_depart($db,$user,request_data(['version'=>2]),$now),'level_reward_budget_exhausted');
    verify(count(mm_rows($db,'SELECT * FROM tbl_mouse_mission_runs'))===0,'budget failure has no run');
    $c['budget_dspoinc']=10000000;mm_rows($db,'UPDATE tbl_mouse_mission_levels SET config_json=? WHERE level_id=1',[mm_json($c)]);
    mm_rows($db,"INSERT INTO tbl_dspoinc_stakes(user_id,amount,freeze_duration_months,reward_rate,expected_reward,unfreeze_at,status) VALUES(?,?,1,0,0,'2099-01-01','active')",[$user,mm_balance($db,$user)['total']]);
    rejects(fn()=>mm_depart($db,$user,request_data(['version'=>2]),$now),'insufficient_available_dspoinc');
    mm_rows($db,"DELETE FROM tbl_dspoinc_stakes WHERE user_id=? AND status='active'",[$user]);
    $start=mm_depart($db,$user,request_data(['version'=>2]),$now);$snap=mm_one($db,'SELECT snapshot_json,result_json FROM tbl_mouse_mission_runs WHERE run_id=?',[$start['run_id']]);
    mm_rows($db,"UPDATE tbl_nft_ability_upgrades SET current_level=current_level+1 WHERE token_id='preview-mouse-1'");
    verify(mm_one($db,'SELECT snapshot_json,result_json FROM tbl_mouse_mission_runs WHERE run_id=?',[$start['run_id']])===$snap,'Lab progression cannot change departure combat');
    mm_finish($db,$user,['action'=>'recall','run_id'=>$start['run_id'],'idempotency_key'=>bin2hex(random_bytes(16))],$now);reset_fixture();
    $fight='preview-item-lock-test';$itemSnapshot=mm_json(['mouseProfile'=>['geneticSupport'=>['items'=>[['geneticItemId'=>$g['id']]]]]]);
    mm_rows($db,"INSERT INTO tbl_mousefights(fight_id,created_by_user_id,status) VALUES(?,?,'waiting')",[$fight,$user]);
    mm_rows($db,'INSERT INTO tbl_mousefight_participants(fight_id,user_id,token_id,snapshot_json) VALUES(?,?,?,?)',[$fight,$user,'preview-mouse-5',$itemSnapshot]);
    rejects(fn()=>mm_depart($db,$user,request_data(['version'=>2,'equipment'=>[['kind'=>'genetic','id'=>$g['id']]]]),$now),'equipment_unavailable');
    mm_rows($db,"UPDATE tbl_mousefights SET status='cancelled' WHERE fight_id=?",[$fight]);
    $start=mm_depart($db,$user,request_data(['version'=>2,'equipment'=>[['kind'=>'genetic','id'=>$g['id']]]]),$now);
    try{mm_rows($db,'INSERT INTO tbl_mousefight_participants(fight_id,user_id,token_id,snapshot_json) VALUES(?,?,?,?)',[$fight,$user,'preview-mouse-4',$itemSnapshot]);throw new RuntimeException('missing support guard');}catch(PDOException $e){verify(str_contains($e->getMessage(),'genetic_support_reserved_on_mission'),'stale combat snapshot rejects reserved equipment');}
    // RPG Band, Weighted Trait, Anti-Carry & Simulation assertions
    reset_fixture();
    $m1=mm_mouse($db,$user,'preview-mouse-1');
    verify($m1['weighted_trait_power']>0 && $m1['mousepower']>0,'weighted traits and mousepower populated');
    verify(mm_trait_multiplier('Special')===2.2 && mm_trait_multiplier('Accessories')===2.0 && mm_trait_multiplier('Outfit')===1.8 && mm_trait_multiplier('Background')===1.6,'specialty trait multipliers match');
    $eqAll=mm_equipment($db,$user);
    verify(count(array_filter($eqAll,fn($x)=>$x['kind']==='store'&&$x['role']!=='elixir_boost'))===0,'only combat elixirs appear in store equipment');
    $cGate=$c;$cGate['band']=4;$cGate['min_weapons']=50;$cGate['qualified_mice_required']=2;$cGate['entry_cost']=500;
    mm_rows($db,'UPDATE tbl_mouse_mission_levels SET config_json=? WHERE level_id=1',[mm_json($cGate)]);
    $balBeforeGate=mm_balance($db,$user)['total'];
    rejects(fn()=>mm_depart($db,$user,request_data(['version'=>2,'tokens'=>['preview-mouse-1']]),$now),'crew_requirements_not_met');
    verify(mm_balance($db,$user)['total']===$balBeforeGate,'eligibility failure charges zero entry fee');
    $cTact=$c;$cTact['encounters'][0]['tactic']='tactical';
    $tactBattle=mm_battle([$m1],[],$cTact,'Dark Forest','tactical-seed');
    verify(str_contains($tactBattle['chapters'][0]['crew_story']??'','Education')||str_contains($tactBattle['chapters'][0]['story']??'','tactical')||count($tactBattle['chapters'][0]['rounds'])>0,'tactical encounter resolves cleanly');
    $sims=mm_simulate_level($db,$c,'Dark Forest');
    verify(count($sims)===5 && isset($sims[0]['won'],$sims[0]['eligible'],$sims[0]['crew_power']),'simulate returns 5 calibrated archetypes');
    reset_fixture();
    $dm=mm_daily_mystery($now);
    verify((int)$dm['config']['entry_cost']===0 && (int)$dm['duration_seconds']===3600 && count($dm['config']['loot'])===3,'daily mystery free 1h with all 3 elixirs');
    $balDaily=mm_balance($db,$user)['total'];
    $dailyRun=mm_depart($db,$user,['action'=>'depart','daily_mystery'=>true,'idempotency_key'=>bin2hex(random_bytes(16)),'tokens'=>['preview-mouse-1'],'equipment'=>[]],$now);
    verify($dailyRun['daily_mystery']===true && $dailyRun['ready_at']===$now+3600 && mm_balance($db,$user)['total']===$balDaily,'daily mystery free 1h launch charges zero dSPOINC');
    rejects(fn()=>mm_depart($db,$user,['action'=>'depart','daily_mystery'=>true,'idempotency_key'=>bin2hex(random_bytes(16)),'tokens'=>['preview-mouse-2'],'equipment'=>[]],$now),'daily_mystery_already_used');
    verify(mm_base($db,$user,$now)['has_post_1k']===true,'demo crew with preview-mouse-5 has post-1k unlock');
    mm_rows($db,"UPDATE tbl_nft_ownership SET is_verified=0 WHERE user_id=? AND token_id='preview-mouse-5'",[$user]);
    mm_rows($db,"DELETE FROM tbl_mouse_mission_receipts WHERE actor=? AND request_key LIKE 'daily-mystery-%'",[$user]);
    verify(mm_base($db,$user,$now)['has_post_1k']===false,'first-1k-only account reports has_post_1k false');
    $cBand1=$c;$cBand1['band']=1;
    mm_rows($db,'UPDATE tbl_mouse_mission_levels SET version=2,config_json=? WHERE level_id=1',[mm_json($cBand1)]);
    $first1kBand1=mm_depart($db,$user,request_data(['version'=>2,'tokens'=>['preview-mouse-2']]),$now);
    verify(($first1kBand1['state']??'')==='travelling','first-1k-only account can launch Band 1');
    $cBand2=$c;$cBand2['band']=2;
    mm_rows($db,'UPDATE tbl_mouse_mission_levels SET version=3,config_json=? WHERE level_id=1',[mm_json($cBand2)]);
    rejects(fn()=>mm_depart($db,$user,request_data(['version'=>3,'tokens'=>['preview-mouse-3']]),$now),'post_1k_genesis_required');
    $first1kDaily=mm_depart($db,$user,['action'=>'depart','daily_mystery'=>true,'idempotency_key'=>bin2hex(random_bytes(16)),'tokens'=>['preview-mouse-3'],'equipment'=>[]],$now);
    verify($first1kDaily['daily_mystery']===true,'first-1k-only account can still play Daily Mystery');
    $storeItem=mm_one($db,'SELECT item_id FROM tbl_store_items WHERE is_active=1 LIMIT 1');
    verify((bool)$storeItem,'active store item exists for drop test');
    $cDropOff=$c;$cDropOff['loot']=[['kind'=>'store','id'=>(int)$storeItem['item_id'],'quantity'=>1,'chance_pct'=>100,'active'=>false,'event_lore'=>'']];
    mm_save_level($db,'owner_test',['level_id'=>1,'version'=>3,'idempotency_key'=>bin2hex(random_bytes(16)),'config'=>$cDropOff]);
    $savedOff=json_decode(mm_one($db,'SELECT config_json FROM tbl_mouse_mission_levels WHERE level_id=1')['config_json'],true);
    verify($savedOff['loot'][0]['active']===false && !empty($savedOff['loot'][0]['deactivated_at']) && $savedOff['loot'][0]['event_lore']!=='','deactivated drop stamps deactivated_at and auto lore');
    $bOff=mm_battle([$m1],[],$savedOff,'Dark Forest','drop-off-seed');
    verify(empty($bOff['reward']['loot']) && empty($bOff['drop_events']),'deactivated drop never rolls or emits drop_events');
    $cDropOn=$savedOff;$cDropOn['loot'][0]['active']=true;
    mm_save_level($db,'owner_test',['level_id'=>1,'version'=>4,'idempotency_key'=>bin2hex(random_bytes(16)),'config'=>$cDropOn]);
    $savedOn=json_decode(mm_one($db,'SELECT config_json FROM tbl_mouse_mission_levels WHERE level_id=1')['config_json'],true);
    verify($savedOn['loot'][0]['active']===true && !empty($savedOn['loot'][0]['activated_at']),'activated drop stamps activated_at');
    $bOn=mm_battle([$m1],[],$savedOn,'Dark Forest','drop-on-seed');
    verify(count($bOn['reward']['loot'])===1 && count($bOn['drop_events'])===1 && str_contains($bOn['drop_events'][0]['story'],'Special Discovery'),'activated 100% drop emits drop_events and reward loot');
    reset_fixture();
    mm_rows($db,"UPDATE tbl_nft_ownership SET is_verified=1 WHERE user_id=? AND token_id='preview-mouse-5'",[$user]);
    mm_rows($db,"INSERT OR REPLACE INTO tbl_nft_ability_upgrades(user_id,token_id,collection,category,ability_key,current_level,upgrade_status) VALUES(?,'preview-mouse-4','genesis','Education','SPELLS',5,'idle')",[$user]);
    $m4=mm_mouse($db,$user,'preview-mouse-4');
    $traitBefore=(int)(mm_one($db,"SELECT COALESCE(SUM(current_level),0) AS s FROM tbl_nft_trait_upgrades WHERE token_id='preview-mouse-4'")['s']??0);
    $cSafe=$c;$cSafe['band']=2;$cSafe['hazard_enabled']=true;$cSafe['hazard_chance_pct']=100;$cSafe['encounters'][0]['hp']=90000;$cSafe['encounters'][0]['attack']=900;
    $bSafe=mm_battle([$m4],[],$cSafe,'Mushroom Magic','haz-safe-seed');
    verify($bSafe['won']===false && empty($bSafe['hazard_events']),'Band 1-2 stays 100% safe from defeat hazards');
    $cHaz=$c;$cHaz['band']=4;$cHaz['min_mice']=1;$cHaz['min_trait_level']=1;$cHaz['min_fitness']=0;$cHaz['min_weapons']=0;$cHaz['min_education']=0;$cHaz['qualified_mice_required']=1;$cHaz['min_crew_power']=0;
    $cHaz['hazard_enabled']=true;$cHaz['hazard_chance_pct']=100;$cHaz['hazard_gear_chance_pct']=0;$cHaz['hazard_min_loss']=2;$cHaz['hazard_max_loss']=2;$cHaz['hazard_ability']='SPELLS';
    $cHaz['encounters']=[['name'=>'Arcane Mushroom Lich','hp'=>90000,'attack'=>900,'defense'=>50,'tactic'=>'tactical','intro'=>'Runes flare.','victory'=>'Clear.','defeat'=>'Cursed retreat.']];
    $bShield=mm_battle([$m4],[['kind'=>'store','id'=>34,'title'=>'Blue Elixir','level'=>3,'role'=>'tactical']],$cHaz,'Mushroom Magic','haz-shield-seed');
    verify($bShield['elixir_shield_active']===true,'Blue/Red Elixir activates hazard shield');
    mm_save_level($db,'owner_test',['level_id'=>1,'version'=>5,'idempotency_key'=>bin2hex(random_bytes(16)),'config'=>$cHaz]);
    $hazDep=mm_depart($db,$user,request_data(['version'=>6,'tokens'=>['preview-mouse-4']]),$now);
    $hazClaim=mm_finish($db,$user,['action'=>'claim','run_id'=>$hazDep['run_id'],'idempotency_key'=>bin2hex(random_bytes(16))],$now+86401);
    $newSpells=(int)(mm_one($db,"SELECT current_level FROM tbl_nft_ability_upgrades WHERE token_id='preview-mouse-4' AND ability_key='SPELLS'")['current_level']??0);
    $traitAfter=(int)(mm_one($db,"SELECT COALESCE(SUM(current_level),0) AS s FROM tbl_nft_trait_upgrades WHERE token_id='preview-mouse-4'")['s']??0);
    $histRow=mm_one($db,"SELECT action_type FROM tbl_nft_ability_upgrade_history WHERE token_id='preview-mouse-4' AND action_type='mouse_mission_hazard' ORDER BY history_id DESC LIMIT 1");
    verify($newSpells===3 && count($hazClaim['hazards_applied']??[])===1 && (bool)$histRow && $traitAfter===$traitBefore,'Band 4 defeat hazard reduces SPELLS 5->3 with history row and leaves Genesis Traits untouched');
    echo "PASS Mouse Missions: {$n} assertions. Disposable data only.\n";
}finally{unset($e);$db=null;gc_collect_cycles();if(is_file($file)&&!unlink($file))throw new RuntimeException('fixture_cleanup_failed');}
