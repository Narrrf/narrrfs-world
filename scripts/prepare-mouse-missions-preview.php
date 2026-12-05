<?php
declare(strict_types=1);
/** CLI only: clone an explicit local source to a NEW disposable database.
 * No source writes, production HTTP calls, bot starts, or real reward grants.
 */
if(PHP_SAPI!=='cli') { http_response_code(404); exit; }
require_once __DIR__.'/../api/lib/mouse-missions-v1.php';
$source=$argv[1]??'';$target=$argv[2]??'';
if(!is_file($source)||!$target||file_exists($target)||realpath($source)===$target)throw new RuntimeException('Use an existing local source and a new target path.');
$sourceDb=new SQLite3($source,SQLITE3_OPEN_READONLY);$targetDb=new SQLite3($target,SQLITE3_OPEN_READWRITE|SQLITE3_OPEN_CREATE);
$sourceDb->busyTimeout(10000);if(!$sourceDb->backup($targetDb))throw new RuntimeException('Snapshot backup failed.');
$sourceDb->close();$targetDb->close();$db=mm_open($target);
$db->exec(file_get_contents(__DIR__.'/../db/migrations/20261205_mouse_missions_preview_v1.sql'));
$db->exec(file_get_contents(__DIR__.'/../db/migrations/20261205_mouse_missions_notifications_v1.sql'));
$db->exec('BEGIN IMMEDIATE');
try{
    $names=mm_rows($db,"SELECT DISTINCT trait_value FROM tbl_nft_traits WHERE LOWER(collection)='genesis' AND LOWER(trait_type)='background' ORDER BY trait_value");
    foreach($names as $row){$name=$row['trait_value'];$c=mm_default_level($name);$c['active']=in_array($name,['Dark Forest','Ancient City','Alien Planet'],true);mm_rows($db,'INSERT INTO tbl_mouse_mission_levels(background,config_json) VALUES(?,?)',[$name,mm_json($c)]);}
    // Synthetic demonstration holder, recognizable tokens and inventory only.
    $user='1999999999999999999';mm_rows($db,"INSERT INTO tbl_users(discord_id,username) VALUES(?,'Mission Practice Crew')",[$user]);
    mm_rows($db,"INSERT INTO tbl_user_scores(user_id,game,score,source) VALUES(?,'mission_preview',500000,'disposable_fixture')",[$user]);
    foreach(['Pip the Pathfinder','Captain Cheddar','Brie the Brave','Gouda Storm','Nibbles Nightwatch'] as $i=>$name){
        $token='preview-mouse-'.($i+1);$background=['Dark Forest','Ancient City','Alien Planet','Haunted Castle','Dark Forest'][$i];
        mm_rows($db,"INSERT INTO tbl_nft_ownership(wallet,token_id,collection,user_id,nft_name,image_url,is_verified) VALUES('preview-wallet',?,'genesis',?,?,'/public/favicon.png',1)",[$token,$user,$name]);$ownership=(int)$db->lastInsertId();
        mm_rows($db,"INSERT INTO tbl_nft_custom_names(user_id,token_id,collection,custom_name) VALUES(?,?,'genesis',?)",[$user,$token,$name]);
        foreach(['Background'=>$background,'Body'=>'Cheese Explorer','Outfit'=>'Travelling Cloak'] as $type=>$value){mm_rows($db,"INSERT INTO tbl_nft_traits(ownership_id,wallet,token_id,collection,user_id,trait_type,trait_value) VALUES(?,'preview-wallet',?,'genesis',?,?,?)",[$ownership,$token,$user,$type,$value]);mm_rows($db,"INSERT INTO tbl_nft_trait_upgrades(token_id,collection,trait_type,trait_value,current_level) VALUES(?,'genesis',?,?,12)",[$token,$type,$value]);}
        foreach(['hp','speed','air'] as $ability)mm_rows($db,"INSERT INTO tbl_nft_ability_upgrades(user_id,token_id,collection,category,ability_key,current_level) VALUES(?,?,'genesis','fitness',?,10)",[$user,$token,$ability]);
    }
    foreach(mm_rows($db,'SELECT item_id FROM tbl_store_items WHERE is_active=1 ORDER BY item_id LIMIT 3') as $s)mm_rows($db,'INSERT INTO tbl_user_inventory(user_id,item_id,quantity) VALUES(?,?,5)',[$user,$s['item_id']]);
    $g=mm_one($db,'SELECT * FROM tbl_genetic_trait_catalog WHERE is_active=1 AND is_visible=1 LIMIT 1');
    if($g)mm_rows($db,"INSERT INTO tbl_user_genetic_items(user_id,catalog_id,trait_type,trait_value,current_level,acquired_method) VALUES(?,?,?,?,10,'mission_preview')",[$user,$g['catalog_id'],$g['trait_type'],$g['trait_value']]);
    $db->exec('COMMIT');
}catch(Throwable $e){$db->exec('ROLLBACK');throw $e;}
if(mm_one($db,'PRAGMA integrity_check')['integrity_check']!=='ok')throw new RuntimeException('Integrity failed.');
echo 'Prepared '.count($names)." background levels and synthetic practice crew. Sandbox integrity: ok.\n";
