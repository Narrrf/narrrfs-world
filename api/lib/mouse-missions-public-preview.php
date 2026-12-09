<?php
declare(strict_types=1);

/** Public presentation only. Never import combat, settlement, or ownership data.
 * DEVS FOR DECADES: keep this projection independent of the evolving game engine.
 * Draft configuration is informative; it never authorizes departure or rewards.
 */
function mmp_number(array $data, string $key, int $maximum=1000000000): ?int {
    $value=$data[$key]??null;
    return is_numeric($value) && (float)$value>=0 && (float)$value<=$maximum ? (int)$value : null;
}

/** Reduce a saved Foundry revision to the exact fields approved for public cards. */
function mmp_level(string $background, array $config, int $version): array {
    $names=[1=>'First Expeditions',2=>'Trailblazers',3=>'Veterans',4=>'Elite Expeditions',5=>'Master Expeditions',6=>'Legendary Expeditions'];
    $band=mmp_number($config,'band',6);
    $out=['background'=>mb_substr($background,0,120),'version'=>$version,'band'=>$band,
        'band_name'=>$names[$band??0]??'Difficulty being prepared'];
    foreach(['min_mice','max_mice','min_trait_level','min_fitness','min_weapons','min_education','qualified_mice_required',
        'min_crew_power','recommended_power','entry_cost','reward_min','reward_max','background_bonus_pct'] as $key) $out[$key]=mmp_number($config,$key);
    $out['days']=array_values(array_unique(array_filter($config['days']??[],fn($day)=>is_int($day)&&$day>=1&&$day<=5)));
    $out['loot']=[];
    foreach(array_slice($config['loot']??[],0,20) as $loot){
        if(!is_array($loot)||!in_array($loot['kind']??'', ['store','genetic'],true))continue;
        $chance=mmp_number($loot,'chance_pct',100);$quantity=mmp_number($loot,'quantity',10);
        if($chance===null||$quantity===null)continue;
        $out['loot'][]=['kind'=>$loot['kind'],'title'=>mb_substr((string)($loot['title']??'Item reward'),0,120),'quantity'=>$quantity,'chance_pct'=>$chance];
    }
    return $out;
}

/** Open only an existing explicitly selected database, using a truly read-only handle. */
function mmp_open(string $path): SQLite3 {
    if(!is_file($path))throw new RuntimeException('preview_source_unavailable');
    $db=new SQLite3($path,SQLITE3_OPEN_READONLY);
    $db->busyTimeout(1500);$db->exec('PRAGMA query_only=ON');
    return $db;
}

/** Bound the catalogue query and discard every non-public configuration field. */
function mmp_levels(SQLite3 $db): array {
    $query=$db->query('SELECT background,version,config_json FROM tbl_mouse_mission_levels ORDER BY background LIMIT 100');
    $levels=[];
    while($row=$query->fetchArray(SQLITE3_ASSOC)){
        $config=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
        $levels[]=mmp_level($row['background'],$config,(int)$row['version']);
    }
    return $levels;
}

/** Show recorded terminal returns, never merely elapsed travelling runs or future results.
 * Only claimed receipts can expose an awarded amount. No account IDs, tokens,
 * wallets, loadouts, seeds, or unclaimed reward amounts leave this projection.
 */
function mmp_activity(SQLite3 $db, int $now): array {
    $query=$db->prepare("SELECT state,ready_at,claimed_at,snapshot_json,result_json,reward_json FROM tbl_mouse_mission_runs WHERE state IN ('won','defeated','claimed') AND ready_at<=:now ORDER BY ready_at DESC,run_id DESC LIMIT 8");
    $query->bindValue(':now',$now,SQLITE3_INTEGER);$rows=$query->execute();$activity=[];
    while($row=$rows->fetchArray(SQLITE3_ASSOC)){
        $snapshot=json_decode($row['snapshot_json'],true,32,JSON_THROW_ON_ERROR);
        $result=json_decode($row['result_json'],true,32,JSON_THROW_ON_ERROR);
        if(!is_bool($result['won']??null))throw new RuntimeException('invalid_return_result');
        $crew=[];
        foreach(array_slice($snapshot['crew']??[],0,5) as $mouse)$crew[]=mb_substr((string)($mouse['custom_name']??'Genesis mouse'),0,100);
        $claimed=$row['state']==='claimed'&&$row['claimed_at']!==null&&(int)$row['claimed_at']<=$now;
        $reward=$claimed?json_decode($row['reward_json'],true,32,JSON_THROW_ON_ERROR):[];
        $loot=[];
        foreach(array_slice($reward['loot']??[],0,20) as $item)$loot[]=['title'=>mb_substr((string)($item['title']??'Item reward'),0,120),'quantity'=>mmp_number($item,'quantity',100)];
        $activity[]=['background'=>mb_substr((string)($snapshot['background']??''),0,120),
            'title'=>mb_substr((string)($snapshot['config']['title']??'Expedition'),0,160),'crew'=>$crew,
            'won'=>$result['won'],'returned_at'=>(int)$row['ready_at'],'claimed'=>$claimed,
            'credited_dspoinc'=>$claimed?mmp_number($reward,'dspoinc'):null,'loot'=>$loot];
    }
    return $activity;
}
