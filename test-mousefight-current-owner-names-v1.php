<?php
/** Run actual read-only Discord endpoints against synthetic transferred mice.
 * No live DB, Discord runtime, league snapshot or fight is accessed or changed.
 */
$root=sys_get_temp_dir().'/mousefight-names-'.bin2hex(random_bytes(6));
foreach(['api/discord','api/lib','db'] as $dir) mkdir($root.'/'.$dir,0700,true);
$checks=0;
function name_check($ok,$message){global $checks;if(!$ok)throw new RuntimeException($message);$checks++;}
function call_name_api(string $root,string $endpoint,array $params):array{
    $pipes=[];
    $process=proc_open([PHP_BINARY,'-r','$_GET=json_decode($argv[1],true); require $argv[2];',json_encode($params),$root.'/api/discord/'.$endpoint.'.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($process))throw new RuntimeException('fixture process unavailable');
    fclose($pipes[0]);$raw=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    name_check(proc_close($process)===0,'endpoint subprocess completes');
    $json=json_decode($raw,true);name_check(is_array($json),'endpoint JSON response');
    return $json;
}
try{
    foreach(['api/discord/list-mousefight-mice.php','api/discord/get-mousefight-profile.php','api/lib/genesis-image-url.php','api/lib/mouse-missions-availability.php'] as $file) copy(__DIR__.'/'.$file,$root.'/'.$file);
    $db=new PDO('sqlite:'.$root.'/db/narrrf_world.sqlite');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    $db->exec("CREATE TABLE tbl_users(discord_id TEXT,username TEXT);
CREATE TABLE tbl_nft_ownership(ownership_id INTEGER PRIMARY KEY,token_id TEXT,collection TEXT,user_id TEXT,wallet TEXT,username TEXT,nft_name TEXT,image_url TEXT,is_verified INTEGER,verified_at TEXT,acquired_at TEXT);
CREATE TABLE tbl_nft_custom_names(user_id TEXT,token_id TEXT,collection TEXT,custom_name TEXT,updated_at TEXT,UNIQUE(user_id,token_id,collection));
CREATE TABLE tbl_nft_trait_upgrades(token_id TEXT,collection TEXT,trait_type TEXT,trait_value TEXT,current_level INTEGER,upgrade_status TEXT);
CREATE TABLE tbl_nft_ability_upgrades(token_id TEXT,collection TEXT,category TEXT,ability_key TEXT,current_level INTEGER,upgrade_status TEXT);
CREATE TABLE tbl_user_genetic_items(user_id TEXT,genetic_item_id INTEGER,catalog_id INTEGER,trait_type TEXT,trait_value TEXT,current_level INTEGER,upgrade_status TEXT);
CREATE TABLE tbl_genetic_trait_catalog(catalog_id INTEGER,rarity_tier TEXT,image_path TEXT,preview_path TEXT);");
    foreach(['mintA','mintB','mintC'] as $i=>$mint){
        $stmt=$db->prepare("INSERT INTO tbl_nft_ownership VALUES(?,?,'genesis',?,'oldWallet','old','metadata','',1,'2026-01-01','2026-01-01'),(?,?,'genesis','current','newWallet','current','metadata','',1,'2026-12-01','2026-12-01')");
        $stmt->execute([$i*2+1,$mint,'former',$i*2+2,$mint]);
        $stmt=$db->prepare("INSERT INTO tbl_nft_custom_names VALUES('former',?,'genesis',?,'2026-12-25')");$stmt->execute([$mint,['Old Alpha','Old Beta','Former Only'][$i]]);
        $stmt=$db->prepare("INSERT INTO tbl_nft_trait_upgrades VALUES(?,'genesis','Background','Forest',10,'idle')");$stmt->execute([$mint]);
        $stmt=$db->prepare("INSERT INTO tbl_nft_ability_upgrades VALUES(?,'genesis','fitness','hp',2,'idle')");$stmt->execute([$mint]);
    }
    // Former rows deliberately have newer timestamps: name ownership wins over recency.
    $db->exec("INSERT INTO tbl_nft_custom_names VALUES('current','mintA','genesis','New Alpha','2026-12-01'),('current','mintB','genesis','New Beta','2026-12-01')");
    $params=['discord_id'=>'current','limit'=>100];
    $before=hash_file('sha256',$root.'/db/narrrf_world.sqlite');
    $list=call_name_api($root,'list-mousefight-mice',$params);
    name_check($list['success']===true,'list succeeds');$mice=$list['data']['mice'];
    name_check(count($mice)===2,'one row per currently named mint');
    name_check(array_column($mice,'custom_name')===['New Alpha','New Beta'],'current owner names only');
    name_check($list['data']['pagination']['total']===2,'pagination excludes former name rows');
    foreach(['mintA'=>'New Alpha','mintB'=>'New Beta'] as $mint=>$name){
        $profile=call_name_api($root,'get-mousefight-profile',$params+['token_id'=>$mint]);
        name_check($profile['success']===true&&$profile['fighter']['custom_name']===$name,'profile/embed name matches current owner');
        name_check($profile['fighter']['owner_user_id']==='current','verified owner unchanged');
        $listed=array_values(array_filter($mice,fn($m)=>$m['token_id']===$mint))[0];
        name_check($profile['fighter']['power']===$listed['power'],'list/profile combat power agrees');
    }
    $search=call_name_api($root,'list-mousefight-mice',$params+['search'=>'Old Alpha']);name_check(count($search['data']['mice'])===0,'former name cannot match search');
    $former=call_name_api($root,'list-mousefight-mice',['discord_id'=>'former']);name_check(count($former['data']['mice'])===0,'former holder cannot list transferred mice');
    $unnamed=call_name_api($root,'get-mousefight-profile',$params+['token_id'=>'mintC']);name_check($unnamed['success']===false,'former-only name cannot satisfy current owner naming requirement');
    name_check(hash_file('sha256',$root.'/db/narrrf_world.sqlite')===$before,'read APIs leave database bytes unchanged');
    $db->exec("UPDATE tbl_nft_custom_names SET custom_name='Renamed Again' WHERE user_id='current' AND token_id='mintA'");
    $profile=call_name_api($root,'get-mousefight-profile',$params+['token_id'=>'mintA']);name_check($profile['fighter']['custom_name']==='Renamed Again','rename visible without daily snapshot refresh');
    $db->exec("DELETE FROM tbl_nft_custom_names WHERE user_id='current' AND token_id='mintA'");
    $profile=call_name_api($root,'get-mousefight-profile',$params+['token_id'=>'mintA']);name_check($profile['success']===false,'cleared current name does not revive former name');
    echo "PASS MouseFight current-owner names: $checks disposable actual-endpoint assertions.\n";
}finally{
    unset($stmt,$db);gc_collect_cycles();
    $prefix=rtrim(str_replace('\\','/',sys_get_temp_dir()),'/').'/mousefight-names-';
    if(strpos(str_replace('\\','/',$root),$prefix)!==0)throw new RuntimeException('unsafe fixture cleanup path');
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $file){if($file->isDir())rmdir($file->getPathname());else unlink($file->getPathname());}rmdir($root);
}
