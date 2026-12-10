<?php
declare(strict_types=1);
/** Offline Checker and Freezer regression fixtures. Never call Helius, Discord,
 * production APIs, or a normal/sandbox DB. Worker cURL functions are disabled
 * and replaced with an explicit fixture transport before loading the endpoint.
 */
if (($argv[1]??'')==='--missing-cohort-worker') {
    require $argv[2];
    try { mm_is_first_1k_token(str_repeat('7',44)); }
    catch(MouseMissionError $error) { if($error->publicCode==='cohort_unavailable'&&$error->httpStatus===503){echo 'blocked';exit;} }
    throw new RuntimeException('Missing cohort must not grant Post-1K access');
}
if (($argv[1]??'')==='--checker-worker') {
    $GLOBALS['checkerFixture']=json_decode(base64_decode($argv[4]),true,32,JSON_THROW_ON_ERROR);
    $GLOBALS['checkerCalls']=0;
    function curl_init($url){return 'fixture';}
    function curl_setopt_array($handle,$options){$GLOBALS['checkerRequest']=json_decode($options[CURLOPT_POSTFIELDS],true);return true;}
    function curl_exec($handle){$GLOBALS['checkerCalls']++;$rpc=$GLOBALS['checkerFixture']['rpc'];if(isset($GLOBALS['checkerFixture']['fill_items']))$rpc['result']['items']=array_fill(0,1000,$GLOBALS['checkerFixture']['fill_items']);return json_encode($rpc);}
    function curl_getinfo($handle,$option){return $GLOBALS['checkerFixture']['http']??200;}
    function curl_close($handle){}
    $_GET=['q'=>$argv[3]];$_SERVER['REQUEST_METHOD']=$GLOBALS['checkerFixture']['method']??'GET';
    putenv('HELIUS_API_KEY=offline-fixture-key');
    register_shutdown_function(function()use($argv){file_put_contents($argv[5],json_encode(['status'=>http_response_code()?:200,'calls'=>$GLOBALS['checkerCalls']]));});
    require $argv[2];exit;
}
require_once __DIR__.'/api/user/genesis-nft-staking-helpers.php';
$checks=0;
function cohort_check(bool $ok,string $label): void {global $checks;$checks++;if(!$ok)throw new RuntimeException($label);}
$cohort=require __DIR__.'/api/config/genesis-first-1k-cohort.php';
$tokens=array_column($cohort['tokens'],'token_id');
cohort_check(count($tokens)===997&&count(array_unique($tokens))===997,'997 unique cohort mints');
cohort_check(hash('sha256',implode("\n",$tokens))==='d91388538059b4b638f63900a4fce191bba23429ef07d94d95e4d6f30c59135b','matches supplied immutable token-list digest');
$first=$cohort['tokens'][0];$post=str_repeat('4',44);
cohort_check(!in_array($post,$tokens,true),'fixture mint outside cohort');
cohort_check(genesis_nft_is_first_1k_eligible($first['token_id']),'included mint eligible');
$above=array_values(array_filter($cohort['tokens'],fn($row)=>$row['number']>1000));
cohort_check(count($above)===657&&genesis_nft_is_first_1k_eligible($above[0]['token_id']),'cohort membership is independent of display number');
cohort_check(!genesis_nft_is_first_1k_eligible($post),'outside mint ineligible for new freezes');
cohort_check(DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM,$cohort['snapshot_utc'])!==false,'valid snapshot timestamp');
$dir=sys_get_temp_dir().'/cohort-checker-'.bin2hex(random_bytes(6));mkdir($dir);mkdir($dir.'/api');mkdir($dir.'/api/user');mkdir($dir.'/api/config');
$db=new PDO('sqlite:'.$dir.'/fixture.sqlite');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$db->exec("CREATE TABLE tbl_nft_ownership(ownership_id INTEGER PRIMARY KEY,token_id TEXT,collection TEXT,user_id TEXT,wallet TEXT,nft_name TEXT,image_url TEXT,is_verified INTEGER,verified_at TEXT,acquired_at TEXT,last_seen_at TEXT);
CREATE TABLE tbl_genesis_nft_stakes(id INTEGER PRIMARY KEY,user_id TEXT,token_id TEXT,collection TEXT,status TEXT,frozen_at TEXT);
CREATE TABLE tbl_nft_traits(ownership_id INTEGER,token_id TEXT,trait_type TEXT,trait_value TEXT);
CREATE TABLE tbl_nft_trait_upgrades(token_id TEXT,collection TEXT,trait_type TEXT,trait_value TEXT,current_level INTEGER);
CREATE TABLE tbl_nft_custom_names(token_id TEXT,collection TEXT,custom_name TEXT);
CREATE TABLE tbl_nft_ability_upgrades(token_id TEXT,collection TEXT,ability_key TEXT,current_level INTEGER);");
$insert=$db->prepare("INSERT INTO tbl_nft_ownership VALUES(?,?,'genesis','PRIVATE_USER','PRIVATE_WALLET',?,'https://example.test/mouse.png',1,'2026-12-10','2026-12-10','2026-12-10')");
$insert->execute([1,$first['token_id'],$first['name']]);$insert->execute([2,$post,'NarrrfsWorldGenesis9999']);
$available=genesis_nft_staking_load_available_genesis($db,'PRIVATE_USER');
cohort_check(count($available)===2,'available loader executes without nested redeclaration');
cohort_check(count(array_filter($available,fn($r)=>$r['first_1k_eligible']))===1,'available rows carry exact cohort flag');
$stmt=$db->prepare("INSERT INTO tbl_genesis_nft_stakes VALUES(1,'PRIVATE_USER',?,'genesis','active','2026-12-01')");$stmt->execute([$post]);
$active=genesis_nft_staking_load_active_stakes($db,'PRIVATE_USER');
cohort_check(count($active)===1&&!$active[0]['first_1k_eligible'],'existing outside-cohort stake remains visible for original claims');
cohort_check(count(genesis_nft_staking_load_available_genesis($db,'PRIVATE_USER'))===1,'active stake excluded without changing rows');
copy(__DIR__.'/api/user/mouse-checker.php',$dir.'/api/user/mouse-checker.php');copy(__DIR__.'/api/config/genesis-first-1k-cohort.php',$dir.'/api/config/genesis-first-1k-cohort.php');
file_put_contents($dir.'/api/config/database.php',"<?php function getDatabasePath(){return ".var_export($dir.'/fixture.sqlite',true).";}");
$asset=['id'=>str_repeat('5',44),'burnt'=>false,'grouping'=>[['group_key'=>'collection','group_value'=>'AtJCkW4as31C7cF4zQbZdvTt488ejUuacgynZpohVmML']],
    'ownership'=>['owner'=>'PRIVATE_OWNER'],'content'=>['metadata'=>['name'=>'NarrrfsWorldGenesis8888','attributes'=>[['trait_type'=>'Background','value'=>'Dark Forest']]],'links'=>['image'=>'https://example.test/mouse.png']]];
/** Run the real endpoint in a disposable tree through a fake provider transport. */
function checker_case(string $query,array $fixture): array {
    global $dir;
    $meta=$dir.'/meta.json';
    $command=[PHP_BINARY,'-d','disable_functions=curl_init,curl_setopt_array,curl_exec,curl_getinfo,curl_close',__FILE__,'--checker-worker',$dir.'/api/user/mouse-checker.php',$query,base64_encode(json_encode($fixture)),$meta];
    $process=proc_open($command,[1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
    $body=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($process);
    cohort_check($code===0&&$errors==='','checker worker clean');
    return [json_decode($body,true,32,JSON_THROW_ON_ERROR),json_decode(file_get_contents($meta),true)];
}
try{
    mkdir($dir.'/api/lib');copy(__DIR__.'/api/lib/mouse-missions-v1.php',$dir.'/api/lib/mouse-missions-v1.php');
    // Hide the fixture cohort temporarily; this never touches the release artifact.
    unlink($dir.'/api/config/genesis-first-1k-cohort.php');
    $engine=proc_open([PHP_BINARY,__FILE__,'--missing-cohort-worker',$dir.'/api/lib/mouse-missions-v1.php'],[1=>['pipe','w'],2=>['pipe','w']],$enginePipes,null,null,['bypass_shell'=>true]);
    $output=stream_get_contents($enginePipes[1]);$errors=stream_get_contents($enginePipes[2]);fclose($enginePipes[1]);fclose($enginePipes[2]);$exit=proc_close($engine);
    cohort_check($exit===0&&$output==='blocked'&&$errors==='','missing cohort fails closed');
    copy(__DIR__.'/api/config/genesis-first-1k-cohort.php',$dir.'/api/config/genesis-first-1k-cohort.php');
    [$body,$meta]=checker_case((string)$first['number'],['rpc'=>['result'=>[]]]);
    cohort_check($meta['status']===200&&$meta['calls']===0&&$body['mouse']['is_first_1k']===true,'snapshot number lookup without RPC');
    cohort_check(!str_contains(json_encode($body),'PRIVATE_'),'public output excludes ownership identity');
    [$body,$meta]=checker_case($asset['id'],['rpc'=>['result'=>$asset]]);
    cohort_check($meta['status']===200&&$meta['calls']===1&&!$body['mouse']['is_first_1k'],'unlinked post-cohort mint fallback');
    [$body,$meta]=checker_case('8888',['rpc'=>['result'=>['items'=>[$asset]]]]);
    cohort_check($meta['status']===200&&$body['mouse']['token_id']===$asset['id'],'numeric provider lookup');
    $foreign=$asset;$foreign['grouping'][0]['group_value']='OTHER_COLLECTION';
    [$body,$meta]=checker_case('8888',['rpc'=>['result'=>['items'=>[$foreign]]]]);cohort_check($meta['status']===404,'foreign numeric match rejected');
    [$body,$meta]=checker_case('999999',['rpc'=>['result'=>['items'=>[]]],'fill_items'=>$foreign]);
    cohort_check($meta['status']===503&&$body['error']==='lookup_incomplete'&&$meta['calls']===3,'bounded scan exhaustion is unknown, not missing');
    $burnt=$asset;$burnt['burnt']=true;
    [$body,$meta]=checker_case($asset['id'],['rpc'=>['result'=>$burnt]]);cohort_check($meta['status']===404,'burnt mint rejected');
    [$body,$meta]=checker_case($asset['id'],['http'=>503,'rpc'=>['error'=>['message'=>'PRIVATE_PROVIDER_DETAIL']]]);
    cohort_check($meta['status']===503&&$body['error']==='lookup_provider_unavailable','provider error is not a nonexistent mouse');
    [$body,$meta]=checker_case('../private',['rpc'=>[]]);cohort_check($meta['status']===400&&$meta['calls']===0,'invalid query rejected before provider');
    [$body,$meta]=checker_case('1',['method'=>'POST','rpc'=>[]]);cohort_check($meta['status']===405,'GET-only checker');
    cohort_check(count($db->query('SELECT * FROM tbl_genesis_nft_stakes')->fetchAll())===1,'fixture stake unchanged by checker');
    echo "PASS Genesis cohort/Checker: {$checks} offline assertions; disposable SQLite and fake provider only.\n";
}finally{
    $db=null;$insert=null;$stmt=null;
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry){if($entry->isDir())rmdir($entry->getPathname());else unlink($entry->getPathname());}
    rmdir($dir);
}
