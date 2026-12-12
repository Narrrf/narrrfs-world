<?php
declare(strict_types=1);

/** Local expedition prototype. Business transitions use one immediate transaction.
 * Permanent mouse progression is read into an immutable departure snapshot.
 * This module never executes user-authored code or asks an LLM to decide payouts.
 */
final class MouseMissionError extends RuntimeException {
    public function __construct(public string $publicCode, public int $httpStatus=409) { parent::__construct($publicCode); }
}

/** Execute a bound statement and return its rows; identifiers are internal constants. */
function mm_rows(PDO $db, string $sql, array $args=[]): array {
    $q=$db->prepare($sql); $q->execute($args); return $q->columnCount() ? $q->fetchAll(PDO::FETCH_ASSOC) : [];
}
/** Require one row without leaking another player's record. */
function mm_one(PDO $db, string $sql, array $args=[]): array {
    return mm_rows($db,$sql,$args)[0] ?? [];
}
/** Encode immutable JSON consistently for snapshots, receipts and audit entries. */
function mm_json(mixed $value): string { return json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE); }
/** Open an existing explicitly selected sandbox; never create a database implicitly. */
function mm_open(string $path): PDO {
    if (!is_file($path)) throw new MouseMissionError('mission_database_unavailable',503);
    $db=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $db->exec('PRAGMA foreign_keys=ON; PRAGMA busy_timeout=10000'); return $db;
}
/** Bound every tunable so malformed configurations cannot authorize extreme writes. */
function mm_int(mixed $value, string $name, int $min=0, int $max=1000000): int {
    if ((!is_int($value) && !is_string($value)) || !preg_match('/^\d+$/D',(string)$value) || (int)$value<$min || (int)$value>$max)
        throw new MouseMissionError('invalid_'.$name,422);
    return (int)$value;
}
/** Plain text is rendered with textContent/escaping by both interfaces. */
function mm_text(mixed $value, string $name, int $max=2000): string {
    if (!is_string($value) || strlen($value)>$max || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/',$value)) throw new MouseMissionError('invalid_'.$name,422);
    return trim($value);
}

/** Six calibrated progression-band presets derived from the 867-mouse Genesis population. */
function mm_band_presets(): array {
    return [
        1 => [
            'band' => 1, 'name' => 'First Expeditions', 'tier' => 1,
            'summary' => 'Starter-friendly adventures for newly named Genesis mice (1-5 mice).',
            'entry_cost' => 500, 'recall_cost' => 2000, 'min_mice' => 1, 'max_mice' => 2,
            'min_trait_level' => 1, 'min_fitness' => 0, 'min_weapons' => 0, 'min_education' => 0,
            'qualified_mice_required' => 1, 'min_crew_power' => 120, 'recommended_power' => 220,
            'trait_weight' => 5, 'ability_weight' => 3, 'equipment_weight' => 10, 'background_bonus_pct' => 15,
            'reward_min' => 800, 'reward_max' => 1800, 'defeat_reward_pct' => 25,
            'hazard_enabled' => false, 'hazard_chance_pct' => 0, 'hazard_gear_chance_pct' => 0, 'hazard_min_loss' => 1, 'hazard_max_loss' => 1, 'hazard_ability' => 'AUTO',
            'enemy_scale' => 0.7,
        ],
        2 => [
            'band' => 2, 'name' => 'Trailblazers', 'tier' => 2,
            'summary' => 'Built for today\'s typical Lv 10-15 Fitness mice (~55% of population).',
            'entry_cost' => 1000, 'recall_cost' => 5000, 'min_mice' => 1, 'max_mice' => 3,
            'min_trait_level' => 3, 'min_fitness' => 20, 'min_weapons' => 0, 'min_education' => 0,
            'qualified_mice_required' => 1, 'min_crew_power' => 320, 'recommended_power' => 550,
            'trait_weight' => 5, 'ability_weight' => 3, 'equipment_weight' => 10, 'background_bonus_pct' => 15,
            'reward_min' => 1500, 'reward_max' => 3500, 'defeat_reward_pct' => 20,
            'hazard_enabled' => false, 'hazard_chance_pct' => 0, 'hazard_gear_chance_pct' => 0, 'hazard_min_loss' => 1, 'hazard_max_loss' => 1, 'hazard_ability' => 'AUTO',
            'enemy_scale' => 1.0,
        ],
        3 => [
            'band' => 3, 'name' => 'Veterans', 'tier' => 3,
            'summary' => 'Strong Fitness plus first Weapons training & Genetic gear.',
            'entry_cost' => 2500, 'recall_cost' => 10000, 'min_mice' => 1, 'max_mice' => 4,
            'min_trait_level' => 5, 'min_fitness' => 35, 'min_weapons' => 3, 'min_education' => 0,
            'qualified_mice_required' => 1, 'min_crew_power' => 650, 'recommended_power' => 1400,
            'trait_weight' => 5, 'ability_weight' => 3, 'equipment_weight' => 10, 'background_bonus_pct' => 15,
            'reward_min' => 3500, 'reward_max' => 7500, 'defeat_reward_pct' => 20,
            'hazard_enabled' => true, 'hazard_chance_pct' => 10, 'hazard_gear_chance_pct' => 5, 'hazard_min_loss' => 1, 'hazard_max_loss' => 2, 'hazard_ability' => 'AUTO',
            'enemy_scale' => 1.5,
        ],
        4 => [
            'band' => 4, 'name' => 'Elite Expeditions', 'tier' => 4,
            'summary' => 'Multi-mouse tactical squads with developed Weapons and early Education.',
            'entry_cost' => 5000, 'recall_cost' => 20000, 'min_mice' => 2, 'max_mice' => 5,
            'min_trait_level' => 8, 'min_fitness' => 55, 'min_weapons' => 8, 'min_education' => 3,
            'qualified_mice_required' => 2, 'min_crew_power' => 1400, 'recommended_power' => 2600,
            'trait_weight' => 5, 'ability_weight' => 3, 'equipment_weight' => 12, 'background_bonus_pct' => 15,
            'reward_min' => 7500, 'reward_max' => 15000, 'defeat_reward_pct' => 15,
            'hazard_enabled' => true, 'hazard_chance_pct' => 15, 'hazard_gear_chance_pct' => 8, 'hazard_min_loss' => 1, 'hazard_max_loss' => 3, 'hazard_ability' => 'AUTO',
            'enemy_scale' => 2.2,
        ],
        5 => [
            'band' => 5, 'name' => 'Master Expeditions', 'tier' => 5,
            'summary' => 'Balanced RPG crews across Traits, Fitness, Weapons, Education & Genetic gear.',
            'entry_cost' => 10000, 'recall_cost' => 40000, 'min_mice' => 3, 'max_mice' => 5,
            'min_trait_level' => 12, 'min_fitness' => 85, 'min_weapons' => 25, 'min_education' => 12,
            'qualified_mice_required' => 2, 'min_crew_power' => 2400, 'recommended_power' => 4200,
            'trait_weight' => 6, 'ability_weight' => 3, 'equipment_weight' => 14, 'background_bonus_pct' => 18,
            'reward_min' => 15000, 'reward_max' => 30000, 'defeat_reward_pct' => 15,
            'hazard_enabled' => true, 'hazard_chance_pct' => 22, 'hazard_gear_chance_pct' => 12, 'hazard_min_loss' => 2, 'hazard_max_loss' => 4, 'hazard_ability' => 'AUTO',
            'enemy_scale' => 3.2,
        ],
        6 => [
            'band' => 6, 'name' => 'Legendary Expeditions', 'tier' => 6,
            'summary' => 'Long-term apex goals for deeply upgraded MouseGang squads.',
            'entry_cost' => 20000, 'recall_cost' => 75000, 'min_mice' => 3, 'max_mice' => 5,
            'min_trait_level' => 18, 'min_fitness' => 105, 'min_weapons' => 45, 'min_education' => 25,
            'qualified_mice_required' => 3, 'min_crew_power' => 4000, 'recommended_power' => 6800,
            'trait_weight' => 6, 'ability_weight' => 4, 'equipment_weight' => 15, 'background_bonus_pct' => 20,
            'reward_min' => 30000, 'reward_max' => 65000, 'defeat_reward_pct' => 10,
            'hazard_enabled' => true, 'hazard_chance_pct' => 30, 'hazard_gear_chance_pct' => 18, 'hazard_min_loss' => 2, 'hazard_max_loss' => 5, 'hazard_ability' => 'AUTO',
            'enemy_scale' => 4.5,
        ],
    ];
}

/** Create a disabled draft from a verified collection Background trait name. */
function mm_default_level(string $background): array {
    $config=['title'=>$background.' Expedition','intro'=>'Beyond the cheese gate lies '.$background.'. Assemble your crew and discover what waits in the shadows.',
        'image_path'=>'','active'=>false,'band'=>1,'tier'=>1,'days'=>[1,2,3,4,5],'entry_cost'=>1000,'recall_cost'=>5000,
        'min_mice'=>1,'max_mice'=>5,'min_trait_level'=>1,'min_fitness'=>0,'min_weapons'=>0,'min_education'=>0,
        'qualified_mice_required'=>1,'min_crew_power'=>0,'recommended_power'=>220,
        'max_active_per_player'=>3,'equipment_limit'=>5,
        'background_bonus_pct'=>15,'trait_weight'=>5,'ability_weight'=>3,'equipment_weight'=>10,
        'reward_min'=>1000,'reward_max'=>3000,'defeat_reward_pct'=>20,'budget_dspoinc'=>1000000,'max_departures'=>100,
        'loot'=>[], 'encounters'=>[
            ['name'=>'Cheese-Web Spider','hp'=>180,'attack'=>24,'defense'=>8,'tactic'=>'ambush','intro'=>'Silver cheese-webs block the trail. Something hungry is watching.', 'victory'=>'The crew cuts through the webs and shares a wheel of victory cheese.','defeat'=>'Caught in sticky cheese-webs, the crew retreats to regroup.'],
            ['name'=>'Rindguard Sentinel','hp'=>240,'attack'=>30,'defense'=>12,'tactic'=>'guard','intro'=>'A rind-armoured guardian bars the path.','victory'=>'The sentinel yields. A hidden cheese trail opens.','defeat'=>'The guardian holds its ground. The crew falls back.'],
            ['name'=>'Ancient Cheese Dragon','hp'=>320,'attack'=>38,'defense'=>15,'tactic'=>'enrage','intro'=>'The dragon rises above a hoard of golden cheese.','victory'=>'The dragon falls! The crew carries home a tale for the Mouseverse.','defeat'=>'The dragon guards its hoard. Your brave mice return wiser.']]];
    $themes=[
        'Dark Forest'=>['The Whispering Rindwood','Moonlight spills over roots wrapped in glowing cheese-webs. Somewhere below the canopy, a dragon is guarding the last golden wheel.',
            ['Cheese-Web Spider','Hollow-Oak Rindguard','Moonfang Cheese Dragon']],
        'Ancient City'=>['The Vaults of Crumbledor','Beneath the fallen columns, an ancient cheese vault has opened. Your crew must pass the guardians before the city swallows its secret again.',
            ['Crumb-Tomb Scarab','Marble Rind Colossus','The Forgotten Cheeseking']],
        'Alien Planet'=>['Curds Beyond the Stars','A distress beacon echoes across violet dunes. Follow the floating curds into a crater where something enormous is feeding on starlight.',
            ['Spore-Silk Stalker','Moon-Rind Sentinel','Nebula Cheese Wyrm']],
    ];
    if(isset($themes[$background])){
        [$title,$intro,$names]=$themes[$background];$config['title']=$title;$config['intro']=$intro;
        foreach($config['encounters'] as $i=>&$enemy){$enemy['name']=$names[$i];$enemy['intro']=$names[$i].' challenges the crew in '.$background.'. '.$intro;$enemy['victory']='Your crew outwits '.$names[$i].' and pushes deeper into '.$background.'.';$enemy['defeat']=$names[$i].' holds the passage. Battered but together, your mice retreat with what they could salvage.';}unset($enemy);
    }
    return $config;
}

/** Validate a whole published revision, including catalog references and stories. */
function mm_validate_level(PDO $db,array $in): array {
    $c=[];
    foreach(['title'=>120,'intro'=>4000,'image_path'=>300] as $k=>$max) $c[$k]=mm_text($in[$k]??'',$k,$max);
    if ($c['title']==='') throw new MouseMissionError('title_required',422);
    if ($c['image_path']!=='' && !preg_match('~^img/mouse-missions/[a-zA-Z0-9._/-]+\.(?:png|jpg|jpeg|webp)$~D',$c['image_path'])) throw new MouseMissionError('invalid_image_path',422);
    if (str_contains($c['image_path'],'..')) throw new MouseMissionError('invalid_image_path',422);
    if (!is_bool($in['active']??null)) throw new MouseMissionError('invalid_active',422);
    $c['active']=$in['active'];
    $bounds=['tier'=>[1,10],'entry_cost'=>[0,100000000],'recall_cost'=>[0,100000000], 'min_mice'=>[1,5], 'max_mice'=>[1,5],
        'min_trait_level'=>[1,10000],'max_active_per_player'=>[1,10],'equipment_limit'=>[0,10], 'background_bonus_pct'=>[0,100],
        'trait_weight'=>[0,20],'ability_weight'=>[0,20],'equipment_weight'=>[0,100], 'reward_min'=>[0,100000000],
        'reward_max'=>[0,100000000],'defeat_reward_pct'=>[0,100],'budget_dspoinc'=>[0,1000000000],'max_departures'=>[1,100000]];
    foreach($bounds as $k=>[$min,$max]) $c[$k]=mm_int($in[$k]??null,$k,$min,$max);
    $optionalBounds=['band'=>[1,6,1],'min_fitness'=>[0,1000,0],'min_weapons'=>[0,1000,0],'min_education'=>[0,1000,0],
        'qualified_mice_required'=>[1,5,1],'min_crew_power'=>[0,1000000,0],'recommended_power'=>[0,1000000,220]];
    foreach($optionalBounds as $k=>[$min,$max,$def]) $c[$k]=mm_int($in[$k]??$def,$k,$min,$max);
    $presetHaz=mm_band_presets()[$c['band']]??[];
    $c['hazard_enabled']=array_key_exists('hazard_enabled',$in)?!empty($in['hazard_enabled']):(bool)($presetHaz['hazard_enabled']??($c['band']>=3));
    $c['hazard_chance_pct']=mm_int($in['hazard_chance_pct']??($presetHaz['hazard_chance_pct']??0),'hazard_chance_pct',0,100);
    $c['hazard_gear_chance_pct']=mm_int($in['hazard_gear_chance_pct']??($presetHaz['hazard_gear_chance_pct']??0),'hazard_gear_chance_pct',0,100);
    $c['hazard_min_loss']=mm_int($in['hazard_min_loss']??($presetHaz['hazard_min_loss']??1),'hazard_min_loss',1,5);
    $c['hazard_max_loss']=mm_int($in['hazard_max_loss']??($presetHaz['hazard_max_loss']??1),'hazard_max_loss',1,5);
    if($c['hazard_min_loss']>$c['hazard_max_loss']) throw new MouseMissionError('invalid_range',422);
    $validHazAb=['AUTO','HP','SPEED','AIR','ATK','DEF','SPECIAL','SPELLS','CRAFTING','EXPANSION'];
    $hazAb=strtoupper(trim((string)($in['hazard_ability']??'AUTO')));
    $c['hazard_ability']=in_array($hazAb,$validHazAb,true)?$hazAb:'AUTO';
    if($c['band']<3){$c['hazard_enabled']=false;$c['hazard_chance_pct']=0;$c['hazard_gear_chance_pct']=0;}
    if($c['min_mice']>$c['max_mice'] || $c['reward_min']>$c['reward_max'] || $c['qualified_mice_required']>$c['max_mice']) throw new MouseMissionError('invalid_range',422);
    if(!is_array($in['days']??null) || count($in['days'])<1 || count($in['days'])>5) throw new MouseMissionError('invalid_durations',422);
    $c['days']=array_values(array_unique(array_map(fn($v)=>mm_int($v,'days',1,5),$in['days']))); sort($c['days']);
    if(!is_array($in['loot']??null) || count($in['loot'])>20) throw new MouseMissionError('invalid_loot',422);
    $c['loot']=[];
    foreach($in['loot'] as $r){
        if(!is_array($r) || !in_array($r['kind']??'', ['store','genetic'],true)) throw new MouseMissionError('invalid_loot_kind',422);
        $kind=$r['kind']; $id=mm_int($r['id']??null,'loot_reference',1); $quantity=mm_int($r['quantity']??null,'loot_quantity',1,10);
        $chance=mm_int($r['chance_pct']??null,'loot_chance',0,100);
        $catalog=$kind==='store'?mm_one($db,'SELECT item_name AS title FROM tbl_store_items WHERE item_id=? AND is_active=1',[$id]):mm_one($db,'SELECT display_title AS title FROM tbl_genetic_trait_catalog WHERE catalog_id=? AND is_active=1 AND is_visible=1',[$id]);
        if(!$catalog) throw new MouseMissionError('loot_catalog_unavailable',422);
        $active=!array_key_exists('active',$r) || !empty($r['active']);
        $lore=trim((string)($r['event_lore']??''));
        if($lore==='') $lore=mm_default_drop_lore((string)$catalog['title'],$kind,(string)($c['title']??''));
        $lore=mb_substr($lore,0,240);
        $activatedAt=is_string($r['activated_at']??null)?trim($r['activated_at']):null;
        $deactivatedAt=is_string($r['deactivated_at']??null)?trim($r['deactivated_at']):null;
        $c['loot'][]=[
            'kind'=>$kind,'id'=>$id,'quantity'=>$quantity,'chance_pct'=>$chance,'title'=>$catalog['title'],
            'active'=>$active,'event_lore'=>$lore,
            'activated_at'=>$activatedAt?:null,'deactivated_at'=>$deactivatedAt?:null,
        ];
    }
    if(!is_array($in['encounters']??null) || count($in['encounters'])<1 || count($in['encounters'])>8) throw new MouseMissionError('invalid_encounters',422);
    $c['encounters']=[];
    foreach($in['encounters'] as $e){
        $row=[]; foreach(['name'=>100,'intro'=>2000,'victory'=>2000,'defeat'=>2000] as $k=>$max) $row[$k]=mm_text($e[$k]??'',$k,$max);
        foreach(['hp'=>[1,100000],'attack'=>[1,10000],'defense'=>[0,10000]] as $k=>[$min,$max]) $row[$k]=mm_int($e[$k]??null,$k,$min,$max);
        if(!in_array($e['tactic']??'', ['ambush','guard','tactical','enrage'],true)) throw new MouseMissionError('invalid_enemy_tactic',422);
        $row['tactic']=$e['tactic']; $c['encounters'][]=$row;
    }
    return $c;
}
/** Generate default Narrrf's World treasure event lore for a mission drop. */
function mm_default_drop_lore(string $itemTitle,string $kind,string $missionTitle=''): string {
    $ctx=$missionTitle!==''?"inside {$missionTitle}":"behind a hidden cheddar glyph";
    return $kind==='genetic'
        ? "Prises open a secret Genetic Vault {$ctx} to claim {$itemTitle}!"
        : "Spots a glowing supply chest {$ctx} and secures {$itemTitle}!";
}

/** Format the in-fight special treasure discovery story when a drop succeeds. */
function mm_compose_drop_event_story(string $leadMouse,array $drop,string $background,bool $won): string {
    $qty=max(1,(int)($drop['quantity']??1));
    $title=(string)($drop['title']??'Rare Item');
    $lore=trim((string)($drop['event_lore']??''));
    if($lore==='') $lore=mm_default_drop_lore($title,(string)($drop['kind']??'store'),$background);
    $ending=$won ? "Victory seals the cache—{$qty}× {$title} is packed for claim!" : "Even in retreat, {$leadMouse} snatches {$qty}× {$title} from the vault!";
    return "💎 Special Discovery in {$background}: {$leadMouse} {$lore} {$ending}";
}

/** Normalize hazard fields on legacy saved level configs using Band 3–6 defaults. */
function mm_with_effective_hazard(array $c): array {
    $band=max(1,min(6,(int)($c['band']??$c['tier']??1)));
    $p=mm_band_presets()[$band]??[];
    if(!array_key_exists('hazard_enabled',$c)){
        $c['hazard_enabled']=$band>=3?(bool)($p['hazard_enabled']??true):false;
        $c['hazard_chance_pct']=$band>=3?(int)($p['hazard_chance_pct']??10):0;
        $c['hazard_gear_chance_pct']=$band>=3?(int)($p['hazard_gear_chance_pct']??5):0;
        $c['hazard_min_loss']=(int)($p['hazard_min_loss']??1);
        $c['hazard_max_loss']=(int)($p['hazard_max_loss']??2);
        $c['hazard_ability']='AUTO';
    }
    if($band<3){$c['hazard_enabled']=false;$c['hazard_chance_pct']=0;$c['hazard_gear_chance_pct']=0;}
    return $c;
}

/** Build a story-driven battle damage sentence matching the hurt Ability or Genetic Item. */
function mm_compose_hazard_story(string $targetType,string $name,string $statOrItem,int $loss,int $fromLv,int $toLv,string $enemy,string $background,bool $shielded): string {
    $shieldTxt=$shielded?' (Elixir Shield softened the risk)':'';
    if($targetType==='genetic'){
        return "💥 Gear Wear vs. {$enemy} in {$background}: Fierce blows dent {$statOrItem}, reducing it by -{$loss} Lv (Lv {$fromLv} → Lv {$toLv}){$shieldTxt}.";
    }
    $flavors=[
        'AIR'=>"caught mid-leap above the traps of {$background}, crashing hard",
        'SPEED'=>"pinned by {$enemy}'s sudden snare while dodging",
        'HP'=>"battered while shielding the retreating squad from {$enemy}",
        'ATK'=>"blunting weapon strikes against {$enemy}'s heavy armor",
        'DEF'=>"absorbing a bone-rattling guard-breaker from {$enemy}",
        'SPECIAL'=>"overloading a signature move trying to hold off {$enemy}",
        'SPELLS'=>"struck by arcane rune backlash while countering {$enemy}",
        'CRAFTING'=>"losing precision field tools during the clash with {$enemy}",
        'EXPANSION'=>"knocked off the tactical perimeter by {$enemy}",
    ];
    $why=$flavors[$statOrItem]??"overwhelmed during the retreat from {$enemy}";
    return "💥 Battle Injury in {$background}: {$name} is {$why} — losing -{$loss} {$statOrItem} (Lv {$fromLv} → Lv {$toLv}){$shieldTxt}.";
}

/** Deterministic defeat-only Band 3–6 hazard roll (Genesis NFT Traits are 100% immune; Lv 1 floor). */
function mm_roll_hazards(array $crew,array $gear,array $c,array $chapters,string $background,bool $won,string $seed): array {
    $c=mm_with_effective_hazard($c);
    $hasElixirShield=false;
    foreach($gear as $g){if(($g['kind']??'')==='store' && in_array((int)($g['id']??0),[34,35],true)){$hasElixirShield=true;break;}}
    $band=(int)($c['band']??$c['tier']??1);
    if($won || $band<3 || empty($c['hazard_enabled']) || ((int)$c['hazard_chance_pct']<=0 && (int)$c['hazard_gear_chance_pct']<=0)){
        return ['events'=>[],'elixir_shield'=>$hasElixirShield];
    }
    $abChance=(int)$c['hazard_chance_pct'];
    $gearChance=(int)$c['hazard_gear_chance_pct'];
    if($hasElixirShield){
        if($abChance>0) $abChance=max(1,intdiv($abChance,2));
        if($gearChance>0) $gearChance=max(1,intdiv($gearChance,2));
    }
    $defeatEnemy=$c['encounters'][count($c['encounters'])-1]['name']??'Boss Guardian';
    $defeatTactic=$c['encounters'][count($c['encounters'])-1]['tactic']??'enrage';
    foreach($chapters as $ch){if(empty($ch['won'])){$defeatEnemy=(string)$ch['enemy'];$defeatTactic=(string)($ch['tactic']??'enrage');break;}}
    $hay=strtolower($background.' '.($c['title']??'').' '.$defeatEnemy);
    if(preg_match('/magic|mushroom|mystic|portal|glyph|rune|spell|time-travel|ancient/',$hay)) $prio=['SPELLS','CRAFTING','EXPANSION'];
    elseif(preg_match('/sky|air|canopy|cliff|spider|space|planet|crater|roof/',$hay)) $prio=['AIR','SPEED','HP'];
    else $prio=match($defeatTactic){
        'ambush'=>['AIR','SPEED','HP'],
        'guard'=>['DEF','ATK','HP'],
        'tactical'=>['SPELLS','CRAFTING','EXPANSION'],
        default=>['SPECIAL','HP','DEF'],
    };
    $pinned=strtoupper((string)($c['hazard_ability']??'AUTO'));
    if($pinned!=='AUTO') array_unshift($prio,$pinned);
    $allKeys=array_values(array_unique(array_merge($prio,['HP','SPEED','AIR','ATK','DEF','SPECIAL','SPELLS','CRAFTING','EXPANSION'])));

    $events=[];
    $maxMiceHits=$band>=5?min(2,count($crew)):1;
    $usedTokens=[];
    for($slot=0;$slot<$maxMiceHits;$slot++){
        if($abChance<=0 || mm_roll($seed,"haz-ab-roll-$slot",1,100)>$abChance) continue;
        $candidates=array_values(array_filter($crew,fn($m)=>!isset($usedTokens[$m['token_id']??''])));
        if(!$candidates) break;
        $pickIdx=mm_roll($seed,"haz-mouse-$slot",0,count($candidates)-1);
        $picked=null;$chosenKey=null;$oldLv=1;
        for($step=0;$step<count($candidates);$step++){
            $m=$candidates[($pickIdx+$step)%count($candidates)];
            $abMap=[];
            foreach(($m['abilities']??[]) as $ab){$abMap[strtoupper((string)($ab['ability_key']??''))]=(int)($ab['current_level']??1);}
            foreach($allKeys as $k){if(($abMap[$k]??1)>1){$picked=$m;$chosenKey=$k;$oldLv=$abMap[$k];break 2;}}
        }
        if(!$picked || !$chosenKey) break;
        $usedTokens[$picked['token_id']]=true;
        $rawLoss=mm_roll($seed,"haz-ab-loss-$slot",(int)$c['hazard_min_loss'],(int)$c['hazard_max_loss']);
        $newLv=max(1,$oldLv-$rawLoss);
        $actualLoss=$oldLv-$newLv;
        if($actualLoss>0){
            $events[]=[
                'target_type'=>'ability','token_id'=>$picked['token_id'],'mouse_name'=>$picked['custom_name'],
                'ability_key'=>$chosenKey,'planned_loss'=>$actualLoss,'from_level'=>$oldLv,'to_level'=>$newLv,
                'enemy'=>$defeatEnemy,'elixir_shield'=>$hasElixirShield,
                'story'=>mm_compose_hazard_story('ability',(string)$picked['custom_name'],$chosenKey,$actualLoss,$oldLv,$newLv,$defeatEnemy,$background,$hasElixirShield),
            ];
        }
    }
    $genGear=array_values(array_filter($gear,fn($g)=>($g['kind']??'')==='genetic' && (int)($g['level']??1)>1));
    if($gearChance>0 && $genGear && mm_roll($seed,'haz-gear-roll',1,100)<=$gearChance){
        $g=$genGear[mm_roll($seed,'haz-gear-pick',0,count($genGear)-1)];
        $oldLv=(int)$g['level'];
        $maxGearLoss=max(1,min(3,(int)$c['hazard_max_loss']));
        $rawLoss=mm_roll($seed,'haz-gear-loss',1,$maxGearLoss);
        $newLv=max(1,$oldLv-$rawLoss);
        $actualLoss=$oldLv-$newLv;
        if($actualLoss>0){
            $events[]=[
                'target_type'=>'genetic','genetic_item_id'=>(int)$g['id'],'item_title'=>(string)$g['title'],
                'planned_loss'=>$actualLoss,'from_level'=>$oldLv,'to_level'=>$newLv,
                'enemy'=>$defeatEnemy,'elixir_shield'=>$hasElixirShield,
                'story'=>mm_compose_hazard_story('genetic','Squad',(string)$g['title'],$actualLoss,$oldLv,$newLv,$defeatEnemy,$background,$hasElixirShield),
            ];
        }
    }
    return ['events'=>$events,'elixir_shield'=>$hasElixirShield];
}

/** Append history inside the caller's transaction. No rewards are implied by an audit. */
function mm_audit(PDO $db,string $actor,string $action,string $target,array $detail=[]): void {
    mm_rows($db,'INSERT INTO tbl_mouse_mission_audit(actor,action,target,detail_json) VALUES(?,?,?,?)',[$actor,$action,$target,mm_json($detail)]);
}
/** Sum the shared ledger and subtract all active staking commitments. */
function mm_balance(PDO $db,string $user): array {
    $total=(int)mm_one($db,'SELECT COALESCE(SUM(score),0) AS n FROM tbl_user_scores WHERE user_id=?',[$user])['n'];
    $frozen=(int)mm_one($db,"SELECT COALESCE(SUM(amount),0) AS n FROM tbl_dspoinc_stakes WHERE user_id=? AND status='active'",[$user])['n'];
    return ['total'=>$total,'available'=>max(0,$total-$frozen)];
}
/** Pair every entry/recall debit and reward credit with the normal adjustment ledger. */
function mm_ledger(PDO $db,string $user,int $amount,string $reason): void {
    if($amount===0)return;
    if($amount<0 && mm_balance($db,$user)['available']<-$amount) throw new MouseMissionError('insufficient_available_dspoinc');
    mm_rows($db,"INSERT INTO tbl_user_scores(user_id,game,score,source,timestamp) VALUES(?,'mouse_missions',?,'mouse_missions',CURRENT_TIMESTAMP)",[$user,$amount]);
    mm_rows($db,'INSERT INTO tbl_score_adjustments(user_id,admin_id,amount,action,reason) VALUES(?,?,?,?,?)',[$user,$user,$amount,$amount>0?'add':'remove',$reason]);
}
/** Execute one replay-safe atomic operation. A failed operation stores no receipt. */
function mm_write(PDO $db,string $actor,array $input,callable $work): array {
    $key=$input['idempotency_key']??'';
    if(!is_string($key)||!preg_match('/^[a-zA-Z0-9_-]{16,128}$/D',$key)) throw new MouseMissionError('invalid_idempotency_key',422);
    unset($input['csrf_token']); $hash=hash('sha256',mm_json($input));
    $db->exec('BEGIN IMMEDIATE');
    try{
        $old=mm_one($db,'SELECT request_hash,response_json FROM tbl_mouse_mission_receipts WHERE actor=? AND request_key=?',[$actor,$key]);
        if($old){if(!hash_equals($old['request_hash'],$hash))throw new MouseMissionError('idempotency_key_reused'); $result=json_decode($old['response_json'],true,512,JSON_THROW_ON_ERROR);$result['replayed']=true;}
        else{$result=$work();mm_rows($db,'INSERT INTO tbl_mouse_mission_receipts(actor,request_key,request_hash,response_json) VALUES(?,?,?,?)',[$actor,$key,$hash,mm_json($result)]);}
        $db->exec('COMMIT'); return $result;
    }catch(Throwable $e){$db->exec('ROLLBACK');throw $e;}
}

/** Trait multipliers: Accessories, Outfit, Special & Background carry higher RPG weight. */
function mm_trait_multiplier(string $traitType): float {
    return match (strtolower(trim($traitType))) {
        'special' => 2.2,
        'accessories', 'accessory' => 2.0,
        'outfit' => 1.8,
        'background' => 1.6,
        default => 1.0,
    };
}

/** Snapshot exactly the current verified named mouse, not browser-supplied power. */
function mm_mouse(PDO $db,string $user,string $token): array {
    $o=mm_one($db,"SELECT o.ownership_id,o.token_id,o.wallet,o.image_url,n.custom_name FROM tbl_nft_ownership o JOIN tbl_nft_custom_names n ON n.user_id=o.user_id AND n.token_id=o.token_id AND LOWER(n.collection)='genesis' WHERE o.user_id=? AND o.token_id=? AND LOWER(o.collection)='genesis' AND o.is_verified=1 AND TRIM(n.custom_name)<>'' ORDER BY o.ownership_id DESC LIMIT 1",[$user,$token]);
    if(!$o) throw new MouseMissionError('named_verified_mouse_required');
    $o['background']=mm_one($db,"SELECT trait_value FROM tbl_nft_traits WHERE ownership_id=? AND lower(trait_type)='background' ORDER BY trait_id LIMIT 1",[$o['ownership_id']])['trait_value']??'';
    $o['traits']=mm_rows($db,"SELECT t.trait_type,t.trait_value,COALESCE(u.current_level,1) AS current_level FROM tbl_nft_traits t LEFT JOIN tbl_nft_trait_upgrades u ON u.token_id=t.token_id AND LOWER(u.collection)='genesis' AND u.trait_type=t.trait_type AND u.trait_value=t.trait_value WHERE t.ownership_id=?",[$o['ownership_id']]);
    $o['abilities']=mm_rows($db,"SELECT category,ability_key,current_level FROM tbl_nft_ability_upgrades WHERE token_id=? AND LOWER(collection)='genesis'",[$token]);
    $o['highest_trait']=max([1,...array_map(fn($t)=>(int)$t['current_level'],$o['traits'])]);

    $rawTraitSum=0; $weightedTrait=0.0; $specialty=['accessories'=>0,'outfit'=>0,'special'=>0,'background'=>0];
    foreach($o['traits'] as $t){
        $lvl=max(1,(int)$t['current_level']);
        $typeKey=strtolower(trim((string)$t['trait_type']));
        $rawTraitSum+=$lvl;
        $weightedTrait+=$lvl*mm_trait_multiplier($typeKey);
        if(isset($specialty[$typeKey])) $specialty[$typeKey]+=$lvl;
    }

    $fitnessScore=0; $weaponsScore=0; $educationScore=0;
    foreach($o['abilities'] as $ab){
        // Only levels upgraded above base Lv 1 represent trained mastery.
        $pts=max(0,(int)$ab['current_level']-1);
        $cat=strtolower(trim((string)$ab['category']));
        if($cat==='fitness') $fitnessScore+=$pts;
        elseif($cat==='weapons') $weaponsScore+=$pts;
        elseif($cat==='education') $educationScore+=$pts;
    }

    $o['raw_trait_sum']=$rawTraitSum;
    $o['weighted_trait_power']=(int)round($weightedTrait);
    $o['specialty_traits']=$specialty;
    $o['trait_power']=$o['weighted_trait_power'];
    $o['fitness_score']=$fitnessScore;
    $o['weapons_score']=$weaponsScore;
    $o['education_score']=$educationScore;
    $o['ability_power']=$fitnessScore+$weaponsScore+$educationScore;
    $o['mousepower']=100+($o['weighted_trait_power']*5)+($o['ability_power']*3);
    $o['busy']= (bool)mm_one($db,"SELECT 1 FROM tbl_mousefight_participants p JOIN tbl_mousefights f ON f.fight_id=p.fight_id WHERE p.token_id=? AND LOWER(p.collection)='genesis' AND f.status IN ('waiting','active') LIMIT 1",[$token])
        || (bool)mm_one($db,"SELECT 1 FROM tbl_mouse_mission_mouse_locks WHERE token_id=? AND collection='genesis'",[$token]);
    $recovery=mm_one($db,"SELECT 1 FROM tbl_mousefight_mouse_cooldowns WHERE token_id=? AND collection='genesis' AND status='active' AND datetime(expires_at)>datetime('now') LIMIT 1",[$token]);
    $o['busy']=$o['busy']||(bool)$recovery;
    $o['is_post_1k']=!mm_is_first_1k_token($token);
    return $o;
}

/** Use immutable mint membership, never NFT display numbers. Missing source is
 * unknown, not proof that every mouse qualifies for Post-1K mission access.
 */
function mm_is_first_1k_token(string $tokenId): bool {
    static $map = null;
    if (in_array($tokenId, ['preview-mouse-1', 'preview-mouse-2', 'preview-mouse-3', 'preview-mouse-4'], true)) {
        return true;
    }
    if ($tokenId === 'preview-mouse-5') {
        return false;
    }
    if ($map === null) {
        $cohortFile = __DIR__ . '/../config/genesis-first-1k-cohort.php';
        if (!is_file($cohortFile)) throw new MouseMissionError('cohort_unavailable',503);
        $cohort = require $cohortFile;
        if (!is_array($cohort) || ($cohort['cohort']??'')!=='first_1k' || !is_array($cohort['tokens']??null)
            || count($cohort['tokens'])!==($cohort['count']??0) || empty($cohort['tokens'])) {
            throw new MouseMissionError('cohort_unavailable',503);
        }
        $loaded=[];
        foreach ($cohort['tokens'] as $row) {
            $tid=trim((string)($row['token_id']??''));
            if (!preg_match('/\A[1-9A-HJ-NP-Za-km-z]{32,44}\z/',$tid) || isset($loaded[$tid])) throw new MouseMissionError('cohort_unavailable',503);
            $loaded[$tid]=true;
        }
        $map=$loaded;
    }
    return isset($map[$tokenId]);
}

function mm_account_has_post_1k(PDO $db, string $user): bool {
    $rows = mm_rows($db, "SELECT DISTINCT token_id FROM tbl_nft_ownership WHERE user_id=? AND LOWER(collection)='genesis' AND is_verified=1", [$user]);
    foreach ($rows as $row) {
        $tid = trim((string)($row['token_id'] ?? ''));
        if ($tid !== '' && !mm_is_first_1k_token($tid)) {
            return true;
        }
    }
    return false;
}

/** Return owned support candidates with reserved quantities removed.
 * Genetic items provide combat scaling; only curated Store elixirs grant combat power.
 */
function mm_equipment(PDO $db,string $user): array {
    $out=[];$combatItems=[];
    foreach(mm_rows($db,"SELECT p.snapshot_json FROM tbl_mousefight_participants p JOIN tbl_mousefights f ON f.fight_id=p.fight_id WHERE p.user_id=? AND f.status IN ('waiting','active')",[$user]) as $p){
        $snapshot=json_decode($p['snapshot_json']??'',true);
        foreach(($snapshot['mouseProfile']['geneticSupport']['items']??[]) as $item)$combatItems[(int)($item['geneticItemId']??$item['genetic_item_id']??0)]=true;
    }
    $elixirPower=['green elixir'=>10,'blue elixir'=>18,'red elixir'=>28];
    foreach(mm_rows($db,"SELECT i.inventory_id,i.item_id,i.quantity,c.item_name FROM tbl_user_inventory i JOIN tbl_store_items c ON c.item_id=i.item_id WHERE i.user_id=? AND c.is_active=1 AND i.quantity>0 AND LOWER(TRIM(c.item_name)) IN ('green elixir','blue elixir','red elixir') ORDER BY c.item_name LIMIT 300",[$user]) as $r){
        $locked=(int)mm_one($db,"SELECT COALESCE(SUM(quantity),0) AS n FROM tbl_mouse_mission_item_locks WHERE kind='store' AND resource_id=?",[$r['inventory_id']])['n'];
        $nameKey=strtolower(trim((string)$r['item_name']));
        $combatLevel=$elixirPower[$nameKey]??0;
        if($combatLevel<=0) continue;
        $out[]=[
            'kind'=>'store','id'=>(int)$r['inventory_id'],'title'=>$r['item_name'],
            'level'=>$combatLevel,'role'=>'elixir_boost',
            'available'=>max(0,(int)$r['quantity']-$locked),
        ];
    }
    foreach(mm_rows($db,"SELECT genetic_item_id,trait_type,trait_value,current_level FROM tbl_user_genetic_items WHERE user_id=? AND is_listed_for_sale=0 AND upgrade_status='idle' ORDER BY genetic_item_id LIMIT 300",[$user]) as $r){
        $locked=mm_one($db,"SELECT 1 FROM tbl_mouse_mission_item_locks WHERE kind='genetic' AND resource_id=?",[$r['genetic_item_id']]);
        $role=strtolower((string)$r['trait_type'])==='outfit'?'defense':'attack';
        $out[]=[
            'kind'=>'genetic','id'=>(int)$r['genetic_item_id'],'title'=>$r['trait_value'],
            'trait_type'=>$r['trait_type'],'level'=>(int)$r['current_level'],'role'=>$role,
            'available'=>($locked||isset($combatItems[(int)$r['genetic_item_id']]))?0:1,
        ];
    }
    return $out;
}

/** Deterministic private rolls: retries cannot change a mission's combat or loot. */
function mm_roll(string $seed,string $label,int $min,int $max): int {
    return $min+(int)(hexdec(substr(hash_hmac('sha256',$label,$seed),0,8))%($max-$min+1));
}

/** Evaluate crew entry eligibility & readiness without charging fees or mutating state. */
function mm_check_eligibility(array $crew,array $gear,array $c,string $background): array {
    $minMice=(int)($c['min_mice']??1);
    $maxMice=(int)($c['max_mice']??5);
    $minTrait=(int)($c['min_trait_level']??1);
    $minFit=(int)($c['min_fitness']??0);
    $minWep=(int)($c['min_weapons']??0);
    $minEdu=(int)($c['min_education']??0);
    $qualReq=(int)($c['qualified_mice_required']??1);
    $minCrewPower=(int)($c['min_crew_power']??0);
    $recPower=max(1,(int)($c['recommended_power']??220));

    $traitSum=array_sum(array_column($crew,'trait_power'));
    $fitnessTotal=array_sum(array_column($crew,'fitness_score'));
    $weaponsTotal=array_sum(array_column($crew,'weapons_score'));
    $educationTotal=array_sum(array_column($crew,'education_score'));
    $abilityTotal=$fitnessTotal+$weaponsTotal+$educationTotal;
    $gearTotal=array_sum(array_column($gear,'level'));

    $matched=array_values(array_map(fn($m)=>$m['custom_name'],array_filter($crew,fn($m)=>$m['background']===$background)));
    $basePower=100*count($crew)+$traitSum*(int)$c['trait_weight']+$abilityTotal*(int)$c['ability_weight']+$gearTotal*(int)$c['equipment_weight'];
    $crewPower=(int)floor($basePower*(1+($matched?(int)$c['background_bonus_pct']/100:0)));

    $qualified=0; $lowTrait=0; $lowFit=0; $lowWep=0; $lowEdu=0;
    foreach($crew as $m){
        $okTrait=(int)$m['highest_trait']>=$minTrait;
        $okFit=(int)$m['fitness_score']>=$minFit;
        $okWep=(int)$m['weapons_score']>=$minWep;
        $okEdu=(int)$m['education_score']>=$minEdu;
        if(!$okTrait) $lowTrait++;
        if(!$okFit) $lowFit++;
        if(!$okWep) $lowWep++;
        if(!$okEdu) $lowEdu++;
        if($okTrait && $okFit && $okWep && $okEdu) $qualified++;
    }

    $failures=[]; $errorCode=null;
    $sizeOk=count($crew)>=$minMice && count($crew)<=$maxMice;
    if(!$sizeOk){ $failures[]="Select {$minMice}-{$maxMice} Genesis mice."; $errorCode='invalid_squad'; }
    if(count($crew)>0 && $qualified<$qualReq){
        $need=$qualReq-$qualified;
        if($lowTrait>0 && $minTrait>1){ $failures[]="{$need} more crew member(s) need Trait Lv {$minTrait}+."; $errorCode=$errorCode??'trait_level_too_low'; }
        if($lowFit>0 && $minFit>0){ $failures[]="{$need} more crew member(s) need Fitness +{$minFit} (upgrades above Lv 1)."; $errorCode=$errorCode??'crew_requirements_not_met'; }
        if($lowWep>0 && $minWep>0){ $failures[]="{$need} more crew member(s) need Weapons +{$minWep} (upgrades above Lv 1)."; $errorCode=$errorCode??'crew_requirements_not_met'; }
        if($lowEdu>0 && $minEdu>0){ $failures[]="{$need} more crew member(s) need Education +{$minEdu} (upgrades above Lv 1)."; $errorCode=$errorCode??'crew_requirements_not_met'; }
    }
    $powerOk=$crewPower>=$minCrewPower;
    if(!$powerOk){
        $failures[]="Crew power {$crewPower} is below minimum entry power {$minCrewPower}.";
        $errorCode=$errorCode??'crew_power_too_low';
    }

    return [
        'eligible'=>$sizeOk && $qualified>=$qualReq && $powerOk,
        'error_code'=>$errorCode,
        'crew_power'=>$crewPower,
        'recommended_power'=>$recPower,
        'min_crew_power'=>$minCrewPower,
        'readiness_pct'=>(int)min(100,round(($crewPower/$recPower)*100)),
        'qualified_count'=>$qualified,
        'qualified_required'=>$qualReq,
        'background_helpers'=>$matched,
        'breakdown'=>[
            'trait_power'=>$traitSum*(int)$c['trait_weight'],
            'ability_power'=>$abilityTotal*(int)$c['ability_weight'],
            'equipment_power'=>$gearTotal*(int)$c['equipment_weight'],
            'fitness_total'=>$fitnessTotal,
            'weapons_total'=>$weaponsTotal,
            'education_total'=>$educationTotal,
        ],
        'failures'=>$failures,
    ];
}

/** Resolve a shared crew through configured tactical enemies. Reports follow facts. */
/** Build a deterministic 3-beat Cheese/Lab/3D storyboard starring the actual selected mice, traits, and gear. */
function mm_compose_chapter_story(array $crew,array $gear,array $enemy,string $background,array $matched,array $rounds,bool $won,int $power,int $fit,int $wep,int $edu,string $seed,int $chapterIdx): string {
    $lead=$crew[$chapterIdx%count($crew)];
    $leadName=$lead['custom_name'];
    $leadBg=$lead['background']??'Unknown';
    $guideName=$matched?$matched[0]:$leadName;

    // Pick top specialized crew member & gear item dynamically from the DB snapshot
    $topFit=$crew[0]; $topWep=$crew[0]; $topEdu=$crew[0];
    foreach($crew as $m){
        if(($m['fitness_score']??0)>($topFit['fitness_score']??0)) $topFit=$m;
        if(($m['weapons_score']??0)>($topWep['weapons_score']??0)) $topWep=$m;
        if(($m['education_score']??0)>($topEdu['education_score']??0)) $topEdu=$m;
    }

    $gearHook='';
    if($gear){
        $g=$gear[$chapterIdx%count($gear)];
        $gTitle=$g['title']??'Lab Relic';
        $gLvl=(int)($g['level']??1);
        $gRole=$g['role']??'support';
        if($gRole==='elixir_boost'){
            $gearHook="{$leadName} uncorks a shimmering {$gTitle} (+{$gLvl} Lab surge) as the squad enters {$background}, amplifying their Genesis resonance.";
        }elseif($gRole==='defense'){
            $gearHook="{$leadName} locks {$gTitle} (Outfit Lv{$gLvl}) into place—Lab-forged rind-plating hums against the air of {$background}.";
        }else{
            $gearHook="{$topWep['custom_name']} draws {$gTitle} (Accessories Lv{$gLvl}), calibrating its cheese-crystal edge for {$background}.";
        }
    }else{
        $spec=$lead['specialty_traits']??[];
        $bestSpec='Genesis'; $bestLvl=(int)($lead['highest_trait']??1);
        foreach(['special'=>'Special','accessories'=>'Accessories','outfit'=>'Outfit','background'=>'Background'] as $sk=>$sLabel){
            if(($spec[$sk]??0)>0 && ($spec[$sk]??0)>=$bestLvl){ $bestSpec=$sLabel; $bestLvl=(int)$spec[$sk]; }
        }
        $gearHook="Relying purely on natural {$bestSpec} Trait Lv{$bestLvl} mastery, {$leadName} ({$leadBg}) leads the squad into {$background} with zero extra gear.";
    }

    $puzzleHooks=[
        'solving the glowing rune glyphs on the dungeon wall',
        'sliding open a dust-covered secret shelf to bypass the pitfall',
        'shoving a heavy cheese-stone block onto the pressure plate',
        'cracking open a cluster of pulsing Spider Eggs blocking the shaft',
    ];
    $puzzleBeat=$puzzleHooks[($chapterIdx+$edu)%count($puzzleHooks)];
    $guideBeat=$matched
        ? "Home Terrain guide {$guideName} spots hidden cheese-vault fissures in {$background}, leading the squad while {$puzzleBeat}."
        : "{$leadName} charts a treacherous dungeon corridor in {$background}, {$puzzleBeat}.";

    $rallied=false;
    foreach($rounds as $rd){ if(($rd['stance']??'')==='rally'){ $rallied=true; break; } }
    $tactic=(string)($enemy['tactic']??'guard');
    $clashBeat=match($tactic){
        'ambush'=>$fit>=40
            ? "{$enemy['name']} springs a blindside ambush, but {$topFit['custom_name']} absorbs the shock with Fitness ({$fit}) and clears a counter-lane."
            : "{$enemy['name']} strikes hard from cover; light Fitness ({$fit}) forces the squad to scramble before regrouping.",
        'guard'=>$wep>=20
            ? "{$topWep['custom_name']} drives Weapons ({$wep}) straight through {$enemy['name']}'s armored scales."
            : "{$enemy['name']}'s thick armor shrugs off weak strikes—without stronger Weapons ({$wep}), every blow barely chips the shell.",
        'tactical'=>$edu>=15
            ? "{$topEdu['custom_name']} decodes {$enemy['name']}'s glyph sequence via Education ({$edu}), turning the trap back on its caster."
            : "{$enemy['name']} triggers a cursed glyph trap; untrained Education ({$edu}) leaves the crew exposed to backfire!",
        default=>$won
            ? "Below 40% HP, {$enemy['name']} enters an enraged frenzy—yet {$power} combined Mousepower holds the line."
            : "{$enemy['name']} erupts in an enraged fury that overwhelms the crew's remaining guard.",
    };
    $rallyBeat=$rallied ? " Down below 30% HP, the mice trigger a desperate Pinky-and-Brain Last-Stand Rally!" : "";

    $hook3d=$won
        ? "After ".count($rounds)." rounds, {$enemy['name']} falls—the Lab logs the cleared 3D dungeon sector, secret blocks, and cheese-core telemetry."
        : "After ".count($rounds)." rounds, {$leadName} orders a tactical retreat—the squad needs stronger Weapons, Education, or Genetic Gear before retrying this sector.";

    return "{$guideBeat} {$gearHook} {$clashBeat}{$rallyBeat} {$hook3d}";
}

function mm_battle(array $crew,array $gear,array $c,string $background,string $seed): array {
    $elig=mm_check_eligibility($crew,$gear,$c,$background);
    $power=$elig['crew_power'];
    $matched=$elig['background_helpers'];
    $traitSum=array_sum(array_column($crew,'trait_power'));
    $fitnessTotal=$elig['breakdown']['fitness_total'];
    $weaponsTotal=$elig['breakdown']['weapons_total'];
    $educationTotal=$elig['breakdown']['education_total'];
    $abilityTotal=$fitnessTotal+$weaponsTotal+$educationTotal;

    $gearAttack=0; $gearDefense=0;
    foreach($gear as $g){
        $lvl=(int)($g['level']??0);
        if(($g['role']??'')==='defense') $gearDefense+=$lvl;
        elseif(($g['role']??'')==='attack') $gearAttack+=$lvl;
        else { $gearAttack+=(int)floor($lvl/2); $gearDefense+=(int)ceil($lvl/2); }
    }

    $maxHp=160*count($crew)+(int)floor($traitSum*1.2)+(int)floor($fitnessTotal*2.5)+$gearDefense*3;
    $hp=$maxHp; $chapters=[]; $wins=0;

    $packScale=1.0+0.20*max(0,count($crew)-1);
    foreach($c['encounters'] as $i=>$enemy){
        if($hp<=0)break;
        $enemyHp=(int)round($enemy['hp']*$c['tier']*$packScale); $enemyMax=$enemyHp; $rounds=[];
        $tactic=$enemy['tactic'];
        for($round=1;$round<=20 && $hp>0 && $enemyHp>0;$round++){
            $stance=$hp<$maxHp*.3?'rally':($tactic==='guard'?'flank':($tactic==='tactical'?'counter':'strike'));
            $rawCrewDmg=(int)floor(($power/6)*mm_roll($seed,"crew-$i-$round",80,120)/100);
            $effectiveDef=(int)floor($enemy['defense']*(0.75+0.35*$c['tier']));
            if($tactic==='guard'){
                $penetration=(int)floor($weaponsTotal*0.55)+$gearAttack;
                $effectiveDef=max(0,(int)floor($effectiveDef*1.45)-$penetration);
                if($c['tier']>=3 && $weaponsTotal<max(15,(int)($c['min_weapons']??0))) $effectiveDef+=35*($c['tier']-2);
            }
            $damage=max(1,$rawCrewDmg-$effectiveDef);
            if($stance==='flank') $damage+=(int)floor(($weaponsTotal+$abilityTotal)/10);
            if($stance==='counter') $damage+=(int)floor($educationTotal*0.7);
            $enemyHp=max(0,$enemyHp-$damage);
            $taken=0;
            if($enemyHp>0){
                $attack=$enemy['attack']*$c['tier'];
                if($tactic==='ambush'&&$round===1){
                    $ambushMitigation=min(0.45,$fitnessTotal/240);
                    $attack=(int)ceil($attack*1.5*(1.0-$ambushMitigation));
                }
                if($tactic==='enrage'&&$enemyHp<$enemyMax*.4) $attack=(int)ceil($attack*1.65);
                if($tactic==='tactical'){
                    if($c['tier']>=3 && $educationTotal<max(12,(int)($c['min_education']??0))){
                        $attack=(int)ceil($attack*1.35);
                    }else{
                        $eduCounter=min(0.45,$educationTotal/170);
                        $attack=(int)ceil($attack*(1.0-$eduCounter));
                    }
                }
                $armorMitigation=min(120,(int)floor(($fitnessTotal*0.25)+($abilityTotal/18)+($gearDefense*0.6)));
                $taken=max(1,(int)floor($attack*mm_roll($seed,"enemy-$i-$round",80,120)/100)-$armorMitigation);
                if($stance==='rally') $taken=(int)ceil($taken*.7);
                $hp=max(0,$hp-$taken);
            }
            $rounds[]=['round'=>$round,'lead_mouse'=>$crew[($i+$round-1)%count($crew)]['custom_name'],'stance'=>$stance,'crew_damage'=>$damage,'enemy_damage'=>$taken,'crew_hp'=>$hp,'enemy_hp'=>$enemyHp];
        }
        $won=$enemyHp===0; if($won)$wins++; else $hp=0;
        $crewStory=mm_compose_chapter_story($crew,$gear,$enemy,$background,$matched,$rounds,$won,$power,$fitnessTotal,$weaponsTotal,$educationTotal,$seed,$i);
        $chapters[]=['enemy'=>$enemy['name'],'tactic'=>$tactic,'intro'=>$enemy['intro'],'crew_story'=>$crewStory,'won'=>$won,'story'=>$won?$enemy['victory']:$enemy['defeat'],'rounds'=>$rounds];
    }
    $won=$wins===count($c['encounters']); $amount=mm_roll($seed,'dspoinc',$c['reward_min'],$c['reward_max']);
    if(!$won) $amount=intdiv($amount*$c['defeat_reward_pct'],100);
    $loot=[];$dropEvents=[];
    foreach($c['loot'] as $i=>$r){
        if(array_key_exists('active',$r) && !$r['active']) continue;
        $chance=$won?$r['chance_pct']:intdiv($r['chance_pct']*$c['defeat_reward_pct'],100);
        if(mm_roll($seed,"loot-$i",1,100)<=$chance){
            $loot[]=$r;
            $leadMouse=$crew[($i+max(0,count($chapters)-1))%count($crew)]['custom_name']??$crew[0]['custom_name'];
            $dropEvents[]=[
                'kind'=>$r['kind'],'id'=>$r['id'],'quantity'=>$r['quantity'],'title'=>(string)($r['title']??'Rare Item'),
                'lead_mouse'=>$leadMouse,
                'story'=>mm_compose_drop_event_story($leadMouse,$r,$background,$won),
            ];
        }
    }
    $hazRoll=mm_roll_hazards($crew,$gear,$c,$chapters,$background,$won,$seed);
    return ['won'=>$won,'power'=>$power,'max_hp'=>$maxHp,'background_helpers'=>$matched,'power_breakdown'=>$elig['breakdown'],'chapters'=>$chapters,'drop_events'=>$dropEvents,'hazard_events'=>$hazRoll['events'],'elixir_shield_active'=>$hazRoll['elixir_shield'],'reward'=>['dspoinc'=>$amount,'loot'=>$loot]];
}

/** Daily 1-hour free warm-up Mystery Quest, rotating deterministically each UTC day.
 * Drops low dSPOINC plus a rare chance for Green, Blue, or Red Elixir.
 */
function mm_daily_mystery(int $now): array {
    $dayKey=gmdate('Y-m-d',$now);
    $nextReset=strtotime($dayKey.' 00:00:00 UTC')+86400;
    $pool=[
        ['Lost Cheddar Caravan','Dark Forest','A stray cheese supply cart tipped near the mossy crossroads while Pinky’s lantern flickers.',[
            ['Spider Egg Clutch','ambush',95,12,3,'Sticky webbing shrouds the wheel spokes as glowing spider eggs tremble.','Your crew slices the silk and clears the cart before the clutch hatches.','Tiny cave spiders burst from the webbing and scatter the scouts.'],
            ['Pilfering Dread-Crow','enrage',125,15,4,'A scarred, sharp-beaked crow dives furiously for the spilled aged cheddar.','A coordinated strike sends the crow squawking into the pines.','The crow snatches the cheddar satchel and vanishes above the canopy.'],
        ]],
        ['Moonlit Cellar Sweep','Underground Club','Rumors say an unguarded cellar hatch opens for one hour after midnight beneath the club.',[
            ['Squeaking Glyph Lock','tactical',95,12,4,'A rotating cheese-wheel cipher guards the damp limestone hatch.','Sharp wits align the glyphs and click the heavy latch open.','The lock snaps shut with a sour chime, jamming the hatch.'],
            ['Cellar Sump Champion','guard',130,15,6,'A brass-buckled sump rat blocks the stone stairwell with a barrel lid.','Quick flanking tips the rat aside and opens the reserve cask.','The sump rat bars the heavy oak door and sounds the cellar bell.'],
        ]],
        ['Clockwork Trap Patrol','Music Lab','Loose wind-up mice and rogue metronomes are rattling around the tuning-fork corridor.',[
            ['Ticking Metronome Trap','tactical',100,12,4,'A giant brass pendulum sweeps across the sheet-music floor.','Timing the beat disarms the spring-loaded floor tiles cleanly.','An off-beat swing clips the vanguard and resets the corridor lock.'],
            ['Maestro Robo-Rat','guard',125,15,5,'A bronze-plated conductor mouse raises twin tuning-fork blades.','A crisp counter-strike shorts out its wind-up key.','Resonating shockwaves force the squad back out the doors.'],
        ]],
        ['Driftwood Tide Run','Beach','Low tide briefly uncovers a barnacle-encrusted cheese chest along the rocky cove.',[
            ['Kelp-Tangled Zombie Crab','ambush',100,13,3,'A glowing-eyed undead crab lunges out from beneath wet seaweed.','Swift footwork flips the crab onto its shell in the surf.','Snapper pincers force a quick retreat up the wet sand.'],
            ['Barnacle Mimic Chest','enrage',130,15,5,'The treasure chest snaps open to reveal rows of cheddar-stained teeth.','Prying the hinge with team synergy pops the hidden loot tray free.','The mimic slams shut and drags itself back under the tide.'],
        ]],
        ['Bunker Vault Whisper','Golf Course','Groundskeepers spotted a glowing secret shelf inside the 9th-hole sand bunker.',[
            ['Sand-Trap Glyph Stones','tactical',95,12,4,'Three buried flagstones hum with faint Cheese Temple runes.','Reading the wind patterns shifts the secret shelf open.','Shifting sand buries the runes before the shelf unlocks.'],
            ['Fairway Rage-Gopher','enrage',130,16,5,'A grumpy gopher bursts out swinging a dented titanium wedge.','The squad outlasts its flurry and grabs the hidden pouch.','Sand sprays everywhere as the gopher seals the bunker tunnel.'],
        ]],
        ['Neon Patio Recon','Retro Miami Backyard','Synthwave speakers cool down for an hour, leaving the poolside vault unguarded.',[
            ['Laser Flamingo Sentry','guard',100,13,5,'A neon-pink lawn sentry locks onto your squad with twin beams.','A clean flank strike pops its solar battery latch open.','Sweep-lights trap the scouts on the diving board.'],
            ['Chrome Pool-Shark','ambush',125,15,4,'A clockwork shark glides out of the glowing turquoise pool.','Dodging the lunge leaves its gears jammed in the skimmer.','A splash wave knocks the crew back onto the patio tiles.'],
        ]],
        ['Velvet Table Courier','Poker Lounge','A coded ledger and elixir pouch were left behind under the backroom baize table.',[
            ['Sleeve-Ace Shadow','ambush',95,13,3,'A cloaked courier flicks razor-edged playing cards from the dark.','Quick reflexes bat the cards aside and corner the courier.','Smoke pellets cloud the lounge as the courier slips away.'],
            ['Card-Sharp Ferret Boss','tactical',130,15,5,'The backroom boss shuffles a rigged deck of glowing trap cards.','The crew calls the bluff, flips the table, and pockets the ledger.','Marked cards trigger a trapdoor and force an early fold.'],
        ]],
        ['Pitlane Oil Check','Racetrack','Before qualifying starts, Brain needs the back chicane cleared of rogue pit bots.',[
            ['Rolling Tire Turret','guard',105,13,5,'A motorized stack of slicks rolls down the pitlane firing lug nuts.','Precision strikes deflate its stabilizer and clear the lane.','Ricocheting lug nuts pin the crew behind the pit wall.'],
            ['Grease-Slick Pit Hound','enrage',135,16,5,'A supercharged pit hound charges out roaring through exhaust smoke.','Tight teamwork pens the hound inside the diagnostic bay.','Oil slicks send the scouts sliding back to the paddock.'],
        ]],
        ['Cheese Temple Antechamber','Cheese Temple','An unsealed side passage behind the golden pillar hums for one short hour.',[
            ['Glowing Spider Egg Nest','ambush',105,13,4,'Translucent spider eggs pulse along the carved cheddar reliefs.','Your crew crushes the nest before the swarm can surround you.','Chittering hatchlings spill out from behind the pillars.'],
            ['Temple Glyph Sentinel','guard',135,15,6,'A limestone mouse statue animates to defend the inner sanctum.','Breaking its rune core topples the sentinel into rubble.','Heavy stone fists seal the antechamber shut.'],
        ]],
        ['Crypt Spider Cellar','Haunted House','Cobwebs part for an hour, revealing a dusty apothecary shelf in the basement.',[
            ['Risen Cheese Zombie','enrage',105,13,4,'A shambling mold-eyed mouse zombie lunges from a cracked crate.','A sharp counter drops the zombie before it can shriek.','The zombie’s groan echoes upstairs, drawing more shadows.'],
            ['Broodmother Silk-Weaver','ambush',130,16,4,'A pale cellar spider drops from the rafters on braided silk.','Severing its anchor thread sends it crashing into the alchemy rack.','Venomous webs force a hasty retreat up the creaking stairs.'],
        ]],
        ['Hatchling Wyrm Cavern','Dragon Lair','A faint sulfur breeze carries the scent of roasted brie and lost lab vials.',[
            ['Cinder-Scale Hatchlings','ambush',105,14,4,'Two spark-breathing hatchlings snap at anything shiny near the ledge.','Coordinated blocks scatter the hatchlings into the side vents.','Tail-swipes singe the crew’s whiskers at the cave mouth.'],
            ['Ember-Crest Drake','enrage',135,16,5,'A young drake puffs molten cheese sparks across the hoard stone.','Dousing its crest lets the squad snatch a glittering pouch.','A roaring flame wall drives the expedition back outside.'],
        ]],
        ['Zero-G Cargo Drift','Space Station','An uncoupled supply pod drifts past Docking Bay 4 with its beacon blinking.',[
            ['Rogue Maintenance Drone','tactical',100,13,4,'A malfunctioning repair bot sweeps the airlock with welding arcs.','Rewiring its optical sensor shuts down the lockdown grid.','Static arcs trip the gravity boots and bounce the squad back.'],
            ['Void-Slime Parasite','guard',130,15,6,'A gelatinous space blob clings to the elixir locker hatch.','Focused strikes freeze and shatter its outer membrane.','The slime seals the airlock until the pod drifts out of range.'],
        ]],
        ['Mutant Vat Flush','Cheese Lab','Late-night lab sirens blip — one containment vat is bubbling with spare elixir.',[
            ['Fizzing Experiment #9','enrage',105,14,4,'A hyper-caffeinated lab mouse bounces off the glass beakers.','A quick net-and-parry calms the mutant down in seconds.','Shattered beakers flood the floor with slippery foam.'],
            ['Brain’s Rogue Automaton','guard',135,15,6,'A chalkboard-calculating mech blocks the emergency shutoff valve.','Flanking its blind spot flips the main breaker switch.','The automaton locks the lab blast doors for the night.'],
        ]],
        ['Pixel Cabinet Glitch','Retro Arcade','After closing time, an old arcade cabinet spits sparks and bonus tokens.',[
            ['8-Bit Slime Invaders','tactical',100,13,4,'Holo-slimes leap straight out of the CRT screen in formation.','Pattern-reading counters clear the wave in three crisp combos.','Glitch-beams scramble the crew’s HUD and push them back.'],
            ['High-Score Boss Gorilla','enrage',135,16,5,'A pixel-forged arcade boss hurls glowing barrels down the aisle.','Dodging the barrage lets the squad smash the coin-door weak point.','A game-over flash ejects the scouts from the cabinet glow.'],
        ]],
        ['Crater Beacon Sweep','Alien Planet','A violet meteor cracked open a mile from base camp, pulsing with strange energy.',[
            ['Crystal Spore Swarm','tactical',105,13,4,'Floating purple spores distort depth perception across the crater.','Tactical callouts guide the crew cleanly through the haze.','Disorienting pulses force the scouts back to the ridge.'],
            ['Crater Stalker Hound','ambush',135,16,4,'A six-legged alien hound bounds silently over the crystal rim.','A unified brace-and-strike sends the stalker limping away.','Sharp crystal claws force an emergency evac flare.'],
        ]],
        ['Secret Shelf Vault','Ancient City','A hidden bookcase inside the sunken library grinds open for sixty minutes.',[
            ['Dust-Cloak Mummy Rat','guard',105,13,5,'An ancient bandaged guardian rises from behind the scroll racks.','Focused attacks unravel its linen armor in short order.','Cursed dust clouds choke the aisle and seal the shelf.'],
            ['Obsidian Scarab Construct','tactical',135,15,6,'A jeweled scarab locks the secret vault with rotating mirrors.','Aligning the lantern beams cracks the construct’s carapace.','The mirrors snap shut, hiding the vault behind solid stone.'],
        ]],
    ];
    $idx=(int)(hexdec(substr(hash('sha256','mm-daily-mystery-'.$dayKey),0,8))%count($pool));
    [$title,$bg,$intro,$encounters]=$pool[$idx];
    $formattedEnc=[];
    foreach($encounters as $enc){
        $formattedEnc[]=[
            'name'=>$enc[0],'tactic'=>$enc[1],'hp'=>$enc[2],'attack'=>$enc[3],'defense'=>$enc[4],
            'intro'=>$enc[5],'victory'=>$enc[6],'defeat'=>$enc[7],
        ];
    }
    return [
        'day_key'=>$dayKey,
        'next_reset_at'=>$nextReset,
        'duration_seconds'=>3600,
        'background'=>$bg,
        'config'=>[
            'active'=>true,'band'=>1,'band_name'=>'Daily Mystery','tier'=>1,
            'title'=>$title,'intro'=>$intro,'image_path'=>'',
            'entry_cost'=>0,'recall_cost'=>0,'min_mice'=>1,'max_mice'=>3,
            'min_trait_level'=>1,'min_fitness'=>0,'min_weapons'=>0,'min_education'=>0,
            'qualified_mice_required'=>1,'min_crew_power'=>0,'recommended_power'=>220,
            'max_active_per_player'=>99,'equipment_limit'=>2,'background_bonus_pct'=>15,
            'trait_weight'=>5,'ability_weight'=>3,'equipment_weight'=>10,
            'reward_min'=>50,'reward_max'=>150,'defeat_reward_pct'=>25,
            'budget_dspoinc'=>10000000,'max_departures'=>0,'days'=>[1],
            'encounters'=>$formattedEnc,
            'loot'=>[
                ['kind'=>'store','id'=>33,'title'=>'Green Elixir','quantity'=>1,'chance_pct'=>8],
                ['kind'=>'store','id'=>34,'title'=>'Blue Elixir','quantity'=>1,'chance_pct'=>4],
                ['kind'=>'store','id'=>35,'title'=>'Red Elixir','quantity'=>1,'chance_pct'=>2],
            ],
        ],
    ];
}

/** Persist a departure, charges and reservations together; reject duplicate resources. */
function mm_depart(PDO $db,string $user,array $in,int $now): array {
    return mm_write($db,$user,$in,function()use($db,$user,$in,$now){
        $isDaily=!empty($in['daily_mystery']);
        if($isDaily){
            $m=mm_daily_mystery($now);
            $c=$m['config'];
            $background=$m['background'];
            $levelId=(int)(mm_one($db,'SELECT level_id FROM tbl_mouse_mission_levels ORDER BY level_id LIMIT 1')['level_id']??1);
            $version=1;
            $durationSec=$m['duration_seconds'];
            $dailyLockKey='daily-mystery-'.$m['day_key'];
            if(mm_one($db,'SELECT 1 FROM tbl_mouse_mission_receipts WHERE actor=? AND request_key=?',[$user,$dailyLockKey])){
                throw new MouseMissionError('daily_mystery_already_used');
            }
            mm_rows($db,"INSERT INTO tbl_mouse_mission_receipts(actor,request_key,request_hash,response_json) VALUES(?,?,'daily_lock','{}')",[$user,$dailyLockKey]);
        }else{
            $level=mm_one($db,'SELECT * FROM tbl_mouse_mission_levels WHERE level_id=?',[$in['level_id']??0]);if(!$level)throw new MouseMissionError('level_not_found',404);
            $c=json_decode($level['config_json'],true,512,JSON_THROW_ON_ERROR);if(!$c['active'])throw new MouseMissionError('level_inactive');
            if((int)($in['version']??0)!==(int)$level['version'])throw new MouseMissionError('level_changed_refresh');
            $days=mm_int($in['days']??null,'days',1,5);if(!in_array($days,$c['days'],true))throw new MouseMissionError('duration_not_available');
            $active=(int)mm_one($db,"SELECT COUNT(*) AS n FROM tbl_mouse_mission_runs WHERE user_id=? AND state IN ('travelling','won','defeated')",[$user])['n'];if($active>=$c['max_active_per_player'])throw new MouseMissionError('active_mission_limit');
            $total=(int)mm_one($db,'SELECT COUNT(*) AS n FROM tbl_mouse_mission_runs WHERE level_id=?',[$level['level_id']])['n'];if($total>=$c['max_departures'])throw new MouseMissionError('departure_limit');
            $background=$level['background'];
            $levelId=(int)$level['level_id'];
            $version=(int)$level['version'];
            $durationSec=$days*86400;
        }
        $tokens=$in['tokens']??[];if(!is_array($tokens)||count($tokens)<$c['min_mice']||count($tokens)>$c['max_mice']||count(array_unique($tokens))!==count($tokens))throw new MouseMissionError('invalid_squad');
        $crew=[];foreach($tokens as $token){if(!is_string($token)||strlen($token)>128)throw new MouseMissionError('invalid_token');$mouse=mm_mouse($db,$user,$token);if($mouse['busy'])throw new MouseMissionError('mouse_unavailable');$crew[]=$mouse;}
        $missionBand=(int)($c['band']??$c['tier']??1);
        if(!$isDaily && $missionBand>=2 && !mm_account_has_post_1k($db,$user))throw new MouseMissionError('post_1k_genesis_required',403);
        $inputGear=$in['equipment']??[];if(!is_array($inputGear)||count($inputGear)>$c['equipment_limit'])throw new MouseMissionError('equipment_limit');
        $owned=mm_equipment($db,$user);$gear=[];$seen=[];foreach($inputGear as $item){$kind=$item['kind']??'';$id=mm_int($item['id']??null,'equipment_id',1,PHP_INT_MAX);$key=$kind.':'.$id;if(isset($seen[$key]))throw new MouseMissionError('duplicate_equipment');$seen[$key]=true;$found=null;foreach($owned as $o){if($o['kind']===$kind&&$o['id']===$id&&$o['available']>0)$found=$o;}if(!$found)throw new MouseMissionError('equipment_unavailable');$gear[]=$found;}
        $elig=mm_check_eligibility($crew,$gear,$c,$background);
        if(!$elig['eligible'])throw new MouseMissionError($elig['error_code']??'crew_requirements_not_met',409);
        $seed=bin2hex(random_bytes(32));$result=mm_battle($crew,$gear,$c,$background,$seed);$run=bin2hex(random_bytes(16));
        if(!$isDaily){
            $allocated=(int)mm_one($db,"SELECT COALESCE(SUM(CAST(json_extract(reward_json,'$.dspoinc') AS INTEGER)),0) AS n FROM tbl_mouse_mission_runs WHERE level_id=? AND state NOT IN ('recalled','failed_transfer')",[$levelId])['n'];
            if($allocated+$result['reward']['dspoinc']>$c['budget_dspoinc'])throw new MouseMissionError('level_reward_budget_exhausted');
        }
        if((int)$c['entry_cost']>0)mm_ledger($db,$user,-(int)$c['entry_cost'],'Mouse Mission departure #'.$run);
        $snapshot=['config'=>$c,'version'=>$version,'background'=>$background,'crew'=>$crew,'equipment'=>$gear,'engine'=>'mission_tactics_v2','is_daily_mystery'=>$isDaily];
        mm_rows($db,"INSERT INTO tbl_mouse_mission_runs(run_id,user_id,level_id,state,started_at,ready_at,snapshot_json,result_json,reward_json) VALUES(?,?,?,'travelling',?,?,?,?,?)",[$run,$user,$levelId,$now,$now+$durationSec,mm_json($snapshot),mm_json($result),mm_json($result['reward'])]);
        foreach($crew as $m)mm_rows($db,"INSERT INTO tbl_mouse_mission_mouse_locks VALUES(?,'genesis',?,?,?,?)",[$m['token_id'],$user,$m['wallet'],$m['ownership_id'],$run]);
        foreach($gear as $g)mm_rows($db,'INSERT INTO tbl_mouse_mission_item_locks VALUES(?,?,?,1,?)',[$g['kind'],$g['id'],$user,$run]);
        mm_audit($db,$user,$isDaily?'depart_daily':'depart',$run,['level_id'=>$levelId,'crew_size'=>count($crew),'entry_cost'=>$c['entry_cost'],'daily'=>$isDaily]);
        return ['run_id'=>$run,'state'=>'travelling','ready_at'=>$now+$durationSec,'daily_mystery'=>$isDaily];
    });
}
/** Remove only this run's resource reservations after a guarded transition. */
function mm_release(PDO $db,string $run): void {
    mm_rows($db,'DELETE FROM tbl_mouse_mission_mouse_locks WHERE run_id=?',[$run]);mm_rows($db,'DELETE FROM tbl_mouse_mission_item_locks WHERE run_id=?',[$run]);
}
/** Enforce recorded ownership at action time, in addition to transfer triggers. */
function mm_ownership_ok(PDO $db,array $run): bool {
    $snapshot=json_decode($run['snapshot_json'],true,512,JSON_THROW_ON_ERROR);
    foreach($snapshot['crew'] as $m){$o=mm_one($db,"SELECT 1 FROM tbl_nft_ownership WHERE ownership_id=? AND user_id=? AND wallet=? AND token_id=? AND lower(collection)='genesis' AND is_verified=1",[$m['ownership_id'],$run['user_id'],$m['wallet'],$m['token_id']]);if(!$o)return false;}
    return true;
}
/** Recall or settle once. An unavailable catalog rolls back the entire claim. */
function mm_finish(PDO $db,string $user,array $in,int $now): array {
    return mm_write($db,$user,$in,function()use($db,$user,$in,$now){
        $action=$in['action']??'';if(!in_array($action,['recall','claim'],true))throw new MouseMissionError('invalid_action',422);
        $r=mm_one($db,'SELECT * FROM tbl_mouse_mission_runs WHERE run_id=? AND user_id=?',[$in['run_id']??'',$user]);if(!$r)throw new MouseMissionError('mission_not_found',404);
        if(!in_array($r['state'],['travelling','won','defeated'],true))throw new MouseMissionError('mission_already_closed');
        if($action==='recall'){
            if($now>=(int)$r['ready_at'])throw new MouseMissionError('mission_already_ready');
            $c=json_decode($r['snapshot_json'],true,512,JSON_THROW_ON_ERROR)['config'];
            mm_ledger($db,$user,-$c['recall_cost'],'Mouse Mission recall #'.$r['run_id']);
            mm_rows($db,"UPDATE tbl_mouse_mission_runs SET state='recalled',reward_json='[]' WHERE run_id=?",[$r['run_id']]);
            mm_release($db,$r['run_id']);mm_audit($db,$user,'recall',$r['run_id'],['recall_cost'=>$c['recall_cost']]);return ['state'=>'recalled','run_id'=>$r['run_id']];
        }
        if($now<(int)$r['ready_at'])throw new MouseMissionError('mission_not_ready');
        if(!mm_ownership_ok($db,$r)){mm_rows($db,"UPDATE tbl_mouse_mission_runs SET state='failed_transfer',reward_json='[]' WHERE run_id=?",[$r['run_id']]);mm_release($db,$r['run_id']);mm_audit($db,'ownership_guard','failed_transfer',$r['run_id']);return ['state'=>'failed_transfer','run_id'=>$r['run_id']];}
        $reward=json_decode($r['reward_json'],true,512,JSON_THROW_ON_ERROR);
        if(($reward['dspoinc']??0)>0)mm_ledger($db,$user,(int)$reward['dspoinc'],'Mouse Mission reward #'.$r['run_id']);
        foreach($reward['loot']??[] as $drop){
            if($drop['kind']==='store'){
                if(!mm_one($db,'SELECT 1 FROM tbl_store_items WHERE item_id=? AND is_active=1',[$drop['id']]))throw new MouseMissionError('reward_catalog_unavailable');
                $inv=mm_one($db,'SELECT inventory_id FROM tbl_user_inventory WHERE user_id=? AND item_id=?',[$user,$drop['id']]);
                if($inv)mm_rows($db,'UPDATE tbl_user_inventory SET quantity=quantity+? WHERE inventory_id=?',[$drop['quantity'],$inv['inventory_id']]);
                else mm_rows($db,'INSERT INTO tbl_user_inventory(user_id,item_id,quantity,acquired_at) VALUES(?,?,?,CURRENT_TIMESTAMP)',[$user,$drop['id'],$drop['quantity']]);
            }else{
                $cat=mm_one($db,'SELECT catalog_id,trait_type,trait_value FROM tbl_genetic_trait_catalog WHERE catalog_id=? AND is_active=1 AND is_visible=1',[$drop['id']]);
                if(!$cat)throw new MouseMissionError('reward_catalog_unavailable');
                for($q=0;$q<$drop['quantity'];$q++){
                    mm_rows($db,"INSERT INTO tbl_user_genetic_items(user_id,catalog_id,trait_type,trait_value,current_level,upgrade_status,acquired_method,is_listed_for_sale,created_at,updated_at) VALUES(?,?,?,?,1,'idle','mouse_mission',0,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)",[$user,$cat['catalog_id'],$cat['trait_type'],$cat['trait_value']]);
                    $gid=(int)$db->lastInsertId();
                    mm_rows($db,"INSERT INTO tbl_genetic_item_history(genetic_item_id,listing_id,user_id,action_type,old_value_json,new_value_json,admin_user_id) VALUES(?,NULL,?,'mouse_mission_reward','{}',?,'mouse_missions')",[$gid,$user,mm_json(['run_id'=>$r['run_id'],'catalog_id'=>$cat['catalog_id']])]);
                }
            }
        }
        $result=json_decode($r['result_json'],true,512,JSON_THROW_ON_ERROR);$state=$result['won']?'won':'defeated';
        $appliedHazards=[];
        if(!$result['won']){
            foreach(($result['hazard_events']??[]) as $hev){
                $loss=max(1,min(5,(int)($hev['planned_loss']??1)));
                if(($hev['target_type']??'')==='ability'){
                    $abRow=mm_one($db,"SELECT ability_upgrade_id,category,ability_key,current_level,upgrade_status FROM tbl_nft_ability_upgrades WHERE token_id=? AND LOWER(collection)='genesis' AND UPPER(ability_key)=? LIMIT 1",[(string)($hev['token_id']??''),strtoupper((string)($hev['ability_key']??''))]);
                    if($abRow && (int)$abRow['current_level']>1 && strtolower((string)($abRow['upgrade_status']??'idle'))!=='upgrading'){
                        $oldLv=(int)$abRow['current_level'];$newLv=max(1,$oldLv-$loss);
                        if($newLv<$oldLv){
                            mm_rows($db,'UPDATE tbl_nft_ability_upgrades SET current_level=?,updated_at=CURRENT_TIMESTAMP WHERE ability_upgrade_id=?',[$newLv,$abRow['ability_upgrade_id']]);
                            mm_rows($db,"INSERT INTO tbl_nft_ability_upgrade_history(ability_upgrade_id,user_id,token_id,collection,category,ability_key,action_type,old_value_json,new_value_json,admin_user_id,created_at) VALUES(?,?,?,'genesis',?,?,'mouse_mission_hazard',?,?, 'mouse_missions', CURRENT_TIMESTAMP)",[$abRow['ability_upgrade_id'],$user,$hev['token_id'],$abRow['category'],$abRow['ability_key'],mm_json(['current_level'=>$oldLv]),mm_json(['current_level'=>$newLv,'run_id'=>$r['run_id']])]);
                            $appliedHazards[]=array_merge($hev,['from_level'=>$oldLv,'to_level'=>$newLv,'applied_loss'=>$oldLv-$newLv]);
                        }
                    }
                }elseif(($hev['target_type']??'')==='genetic'){
                    $gRow=mm_one($db,'SELECT genetic_item_id,current_level,upgrade_status,is_listed_for_sale FROM tbl_user_genetic_items WHERE genetic_item_id=? AND user_id=? LIMIT 1',[(int)($hev['genetic_item_id']??0),$user]);
                    if($gRow && (int)$gRow['current_level']>1 && strtolower((string)($gRow['upgrade_status']??'idle'))!=='upgrading' && (int)($gRow['is_listed_for_sale']??0)===0){
                        $oldLv=(int)$gRow['current_level'];$newLv=max(1,$oldLv-$loss);
                        if($newLv<$oldLv){
                            mm_rows($db,'UPDATE tbl_user_genetic_items SET current_level=?,updated_at=CURRENT_TIMESTAMP WHERE genetic_item_id=?',[$newLv,$gRow['genetic_item_id']]);
                            mm_rows($db,"INSERT INTO tbl_genetic_item_history(genetic_item_id,listing_id,user_id,action_type,old_value_json,new_value_json,admin_user_id) VALUES(?,NULL,?,'mouse_mission_hazard',?,?,'mouse_missions')",[$gRow['genetic_item_id'],$user,mm_json(['current_level'=>$oldLv]),mm_json(['current_level'=>$newLv,'run_id'=>$r['run_id']])]);
                            $appliedHazards[]=array_merge($hev,['from_level'=>$oldLv,'to_level'=>$newLv,'applied_loss'=>$oldLv-$newLv]);
                        }
                    }
                }
            }
        }
        if($state==='won'||$state==='defeated'){
            mm_rows($db,"UPDATE tbl_mouse_mission_runs SET state='claimed',claimed_at=? WHERE run_id=?",[$now,$r['run_id']]);$state='claimed';
        }
        mm_release($db,$r['run_id']);mm_audit($db,$user,$action,$r['run_id'],['reward'=>$reward,'hazards_applied'=>$appliedHazards]);return ['state'=>$state,'run_id'=>$r['run_id'],'reward'=>$reward,'hazards_applied'=>$appliedHazards];
    });
}
/** Save a full validated configuration revision with optimistic concurrency. */
function mm_save_level(PDO $db,string $actor,array $in): array {
    return mm_write($db,$actor,$in,function()use($db,$actor,$in){
        $row=mm_one($db,'SELECT * FROM tbl_mouse_mission_levels WHERE level_id=?',[$in['level_id']??0]);if(!$row)throw new MouseMissionError('level_not_found',404);
        if((int)($in['version']??0)!==(int)$row['version'])throw new MouseMissionError('version_conflict');
        $prevConfig=json_decode($row['config_json'],true)?:[];
        $prevLootByKey=[];
        foreach($prevConfig['loot']??[] as $pl){$prevLootByKey[($pl['kind']??'').':'.(int)($pl['id']??0)]=$pl;}
        $c=mm_validate_level($db,$in['config']??[]);
        $stamp=gmdate('Y-m-d H:i:s');
        foreach($c['loot'] as &$nl){
            $k=$nl['kind'].':'.$nl['id'];
            $old=$prevLootByKey[$k]??null;
            $wasActive=$old?(!array_key_exists('active',$old)||!empty($old['active'])):null;
            if($nl['active']){
                $nl['activated_at']=($wasActive===true&&!empty($nl['activated_at']))?$nl['activated_at']:$stamp;
                $nl['deactivated_at']=$old['deactivated_at']??null;
            }else{
                $nl['activated_at']=$old['activated_at']??($nl['activated_at']??null);
                $nl['deactivated_at']=($wasActive===false&&!empty($nl['deactivated_at']))?$nl['deactivated_at']:$stamp;
            }
        }
        unset($nl);
        mm_rows($db,'UPDATE tbl_mouse_mission_levels SET config_json=?,version=version+1,updated_at=CURRENT_TIMESTAMP WHERE level_id=?',[mm_json($c),$row['level_id']]);
        mm_audit($db,$actor,'level_save',(string)$row['level_id'],['before'=>$prevConfig,'after'=>$c]);return ['level_id'=>(int)$row['level_id'],'version'=>(int)$row['version']+1];
    });
}
/** Simulate representative 1/3/5-mouse crews against an unsaved or saved level config (read-only). */
function mm_simulate_level(PDO $db,array $config,string $background): array {
    $c=mm_validate_level($db,$config);
    $mkMouse=static function(string $name,string $bg,int $wTrait,int $highTrait,int $fit,int $wep,int $edu): array {
        return [
            'token_id'=>'sim-'.strtolower(preg_replace('/[^a-z0-9]/i','-',$name)),
            'custom_name'=>$name,'background'=>$bg,'highest_trait'=>$highTrait,
            'trait_power'=>$wTrait,'fitness_score'=>$fit,'weapons_score'=>$wep,'education_score'=>$edu,
            'ability_power'=>$fit+$wep+$edu,'mousepower'=>100+$wTrait*5+($fit+$wep+$edu)*3,
        ];
    };
    $archetypes=[
        ['label'=>'1 Fresh Mouse (Starter)', 'crew'=>[$mkMouse('Starter Pip','Other',10,1,0,0,0)], 'gear'=>[]],
        ['label'=>'1 Typical Trailblazer (Lv 10-15 Fitness)', 'crew'=>[$mkMouse('Fitness Brie','Other',38,12,52,0,0)], 'gear'=>[]],
        ['label'=>'3 Trailblazers + Home Terrain', 'crew'=>[$mkMouse('Scout Gouda',$background,38,12,52,0,0),$mkMouse('Runner Ched','Other',36,10,48,0,0),$mkMouse('Tank Jack','Other',42,14,65,5,0)], 'gear'=>[['kind'=>'genetic','id'=>1,'title'=>'Genetic Lv 5','level'=>5,'role'=>'attack']]],
        ['label'=>'3 Veterans (Fitness + Weapons + Gear)', 'crew'=>[$mkMouse('Captain Brie',$background,65,15,80,25,5),$mkMouse('Blade Nibbles','Other',60,12,75,30,5),$mkMouse('Shield Swiss','Other',58,12,85,15,5)], 'gear'=>[['kind'=>'genetic','id'=>1,'title'=>'Wings Lv 10','level'=>10,'role'=>'attack'],['kind'=>'genetic','id'=>2,'title'=>'Coat Lv 10','level'=>10,'role'=>'defense']]],
        ['label'=>'5 Master/Legendary Squad', 'crew'=>[$mkMouse('Apex Alpha',$background,120,25,135,70,45),$mkMouse('Apex Beta','Other',110,22,125,65,40),$mkMouse('Apex Gamma','Other',105,22,120,60,40),$mkMouse('Apex Delta','Other',100,20,115,55,35),$mkMouse('Apex Epsilon','Other',95,20,110,50,35)], 'gear'=>[['kind'=>'genetic','id'=>1,'title'=>'Mythic Wings Lv 25','level'=>25,'role'=>'attack'],['kind'=>'genetic','id'=>2,'title'=>'Mythic Coat Lv 25','level'=>25,'role'=>'defense']]],
    ];
    $out=[];
    foreach($archetypes as $a){
        $elig=mm_check_eligibility($a['crew'],$a['gear'],$c,$background);
        $battle=mm_battle($a['crew'],$a['gear'],$c,$background,'sim-balance-seed');
        $out[]=[
            'label'=>$a['label'],
            'eligible'=>$elig['eligible'],
            'crew_power'=>$elig['crew_power'],
            'recommended_power'=>$elig['recommended_power'],
            'won'=>$battle['won'],
            'failures'=>$elig['failures'],
            'chapters_won'=>count(array_filter($battle['chapters'],fn($ch)=>$ch['won'])),
            'chapters_total'=>count($battle['chapters']),
        ];
    }
    return $out;
}
/** Return the session holder's base; private future outcomes and wallets stay private. */
function mm_base(PDO $db,string $user,int $now): array {
    $levels=[];foreach(mm_rows($db,'SELECT * FROM tbl_mouse_mission_levels ORDER BY background') as $l)$levels[]=['level_id'=>(int)$l['level_id'],'background'=>$l['background'],'version'=>(int)$l['version'],'config'=>mm_with_effective_hazard(json_decode($l['config_json'],true)?:[])];
    $mice=[];foreach(mm_rows($db,"SELECT DISTINCT token_id FROM tbl_nft_custom_names WHERE user_id=? AND LOWER(collection)='genesis' ORDER BY custom_name LIMIT 500",[$user]) as $m){try{$s=mm_mouse($db,$user,$m['token_id']);unset($s['wallet'],$s['ownership_id']);$mice[]=$s;}catch(MouseMissionError){}}
    $runs=[];foreach(mm_rows($db,'SELECT * FROM tbl_mouse_mission_runs WHERE user_id=? ORDER BY started_at DESC LIMIT 100',[$user]) as $r){
        $s=json_decode($r['snapshot_json'],true);$due=$now>=(int)$r['ready_at'];$result=json_decode($r['result_json'],true);
        $chapters=$result['chapters'];$elapsed=max(0,min(1,($now-(int)$r['started_at'])/max(1,(int)$r['ready_at']-(int)$r['started_at'])));
        $visible=$due?count($chapters):(int)floor(count($s['config']['encounters'])*$elapsed);
        $runs[]=['run_id'=>$r['run_id'],'title'=>$s['config']['title'],'background'=>$s['background'],'state'=>$r['state'],'ready'=>$due,
            'started_at'=>(int)$r['started_at'],'ready_at'=>(int)$r['ready_at'],'recall_cost'=>$s['config']['recall_cost'],
            'crew'=>array_map(fn($m)=>['name'=>$m['custom_name'],'image_url'=>$m['image_url']],$s['crew']),
            'report'=>array_slice($chapters,0,$visible),'won'=>$due?$result['won']:null,
            'drop_events'=>$due?($result['drop_events']??[]):[],
            'hazard_events'=>$due?($result['hazard_events']??[]):[],
            'reward'=>($due&&!in_array($r['state'],['recalled','failed_transfer'],true))?json_decode($r['reward_json'],true):null,
            'background_helpers'=>$result['background_helpers']];
    }
    $levelProgress=[];
    foreach(mm_rows($db,"SELECT level_id,COUNT(*) AS victories,MAX(ready_at) AS last_won_at FROM tbl_mouse_mission_runs WHERE user_id=? AND state='claimed' AND json_extract(result_json,'$.won')=1 AND COALESCE(json_extract(snapshot_json,'$.is_daily_mystery'),0)!=1 GROUP BY level_id",[$user]) as $lp){
        $levelProgress[(string)$lp['level_id']]=['victories'=>(int)$lp['victories'],'last_won_at'=>(int)$lp['last_won_at']];
    }
    $stats=mm_stats($db,$now,$user);
    $daily=mm_daily_mystery($now);
    $daily['used_today']=(bool)mm_one($db,'SELECT 1 FROM tbl_mouse_mission_receipts WHERE actor=? AND request_key=?',[$user,'daily-mystery-'.$daily['day_key']]);
    return ['server_time'=>$now,'has_post_1k'=>mm_account_has_post_1k($db,$user),'level_progress'=>$levelProgress,'cleared_levels_count'=>count($levelProgress),'levels'=>$levels,'daily_mystery'=>$daily,'mice'=>$mice,'equipment'=>mm_equipment($db,$user),'runs'=>$runs,'stats'=>$stats,'balance'=>mm_balance($db,$user)];
}

/** Count only completed battle outcomes, never private rolls for travelling crews.
 * Paid rewards are separate from completed battles and unclaimed return loot.
 */
function mm_stats(PDO $db,int $now,?string $user=null): array {
    $scope=$user===null?'':' WHERE user_id=?';$args=$user===null?[]:[$user];
    $stats=mm_one($db,"SELECT COUNT(*) AS expeditions,COUNT(DISTINCT user_id) AS participants,
        COALESCE(SUM(state='travelling' AND ready_at>$now),0) AS active,
        COALESCE(SUM(state IN ('travelling','won','defeated','claimed') AND ready_at<=$now),0) AS returned,
        COALESCE(SUM(state IN ('travelling','won','defeated','claimed') AND ready_at<=$now AND json_extract(result_json,'$.won')=1),0) AS victories,
        COALESCE(SUM(state IN ('travelling','won','defeated','claimed') AND ready_at<=$now AND json_extract(result_json,'$.won')=0),0) AS defeats,
        COALESCE(SUM(state='recalled'),0) AS recalled,COALESCE(SUM(state='failed_transfer'),0) AS ownership_failed,
        COALESCE(SUM(state IN ('travelling','won','defeated') AND ready_at<=$now),0) AS awaiting_claim,
        COALESCE(SUM(state='claimed'),0) AS claimed,
        COALESCE(SUM(CASE WHEN state='claimed' THEN CAST(json_extract(reward_json,'$.dspoinc') AS INTEGER) ELSE 0 END),0) AS earned
        FROM tbl_mouse_mission_runs".$scope,$args);
    $itemScope=$user===null?'':' AND r.user_id=?';
    $stats['items_earned']=(int)mm_one($db,"SELECT COALESCE(SUM(CAST(json_extract(j.value,'$.quantity') AS INTEGER)),0) AS n FROM tbl_mouse_mission_runs r,json_each(r.reward_json,'$.loot') j WHERE r.state='claimed'".$itemScope,$args)['n'];
    return array_map('intval',$stats);
}

/** Public sandbox glory board: named crew and destination only. Account IDs,
 * wallets, loadouts, balances and unclaimed reward amounts are never returned.
 */
function mm_community(PDO $db,int $now): array {
    $heroes=[];
    foreach(mm_rows($db,"SELECT run_id,state,snapshot_json,reward_json,ready_at FROM tbl_mouse_mission_runs WHERE ready_at<=? AND state IN ('travelling','won','defeated','claimed') AND json_extract(result_json,'$.won')=1 ORDER BY ready_at DESC,run_id DESC LIMIT 8",[$now]) as $r){
        $s=json_decode($r['snapshot_json'],true,512,JSON_THROW_ON_ERROR);$reward=$r['state']==='claimed'?json_decode($r['reward_json'],true):null;
        $heroes[]=['run_id'=>$r['run_id'],'title'=>$s['config']['title'],'background'=>$s['background'],'crew'=>array_map(fn($m)=>$m['custom_name'],$s['crew']),
            'returned_at'=>(int)$r['ready_at'],'claimed'=>$r['state']==='claimed','credited_dspoinc'=>$reward?(int)$reward['dspoinc']:null];
    }
    $destinations=mm_rows($db,"SELECT l.background,COUNT(*) AS returns FROM tbl_mouse_mission_runs r JOIN tbl_mouse_mission_levels l ON l.level_id=r.level_id WHERE r.ready_at<=? AND r.state IN ('travelling','won','defeated','claimed') GROUP BY l.level_id ORDER BY returns DESC,l.background LIMIT 5",[$now]);
    return ['stats'=>mm_stats($db,$now),'heroes'=>$heroes,'destinations'=>$destinations];
}
