<?php
declare(strict_types=1);
require_once __DIR__.'/api/lib/mouse-missions-public-preview.php';
/** Disposable projection fixtures only. No normal, sandbox, or production DB writes. */
function check_preview(bool $ok,string $label): void {if(!$ok)throw new RuntimeException($label);}
$private=['title'=>'Draft','band'=>6,'entry_cost'=>20000,'reward_min'=>30000,'reward_max'=>65000,'days'=>[1,5,99],
    'wallet'=>'SECRET_WALLET','seed'=>'SECRET_SEED','budget_dspoinc'=>999,'encounters'=>[['secret'=>'SECRET_ENEMY']],
    'loot'=>[['kind'=>'genetic','id'=>321,'title'=>'Test sword','quantity'=>1,'chance_pct'=>5]]];
$level=mmp_level('Alien Planet',$private,2);
check_preview($level['band_name']==='Legendary Expeditions','band mapping');
check_preview($level['days']===[1,5],'bounded duration');
$encoded=json_encode($level);
foreach(['SECRET','budget_dspoinc','encounters','"id"'] as $literal)check_preview(!str_contains($encoded,$literal),'private config excluded: '.$literal);
check_preview($level['loot'][0]['chance_pct']===5,'possible loot chance preserved');
check_preview(mmp_level('Legacy',[],1)['band_name']==='Difficulty being prepared','unknown difficulty not invented');
$db=new SQLite3(':memory:');
$db->exec('CREATE TABLE tbl_mouse_mission_runs(run_id TEXT,state TEXT,ready_at INTEGER,claimed_at INTEGER,snapshot_json TEXT,result_json TEXT,reward_json TEXT)');
$snapshot=json_encode(['background'=>'Dark Forest','config'=>['title'=>'The Rindwood'],'crew'=>[['custom_name'=>'Pip <script>','token_id'=>'PRIVATE_TOKEN']],'user_id'=>'PRIVATE_USER','wallet'=>'PRIVATE_WALLET']);
$reward=json_encode(['dspoinc'=>1234,'loot'=>[['title'=>'Green Elixir','quantity'=>1,'id'=>999]],'private_receipt'=>'PRIVATE_RECEIPT']);
$insert=$db->prepare('INSERT INTO tbl_mouse_mission_runs VALUES(?,?,?,?,?,?,?)');
$cases=[['a','claimed',50,60,true],['b','won',80,null,true],['c','defeated',70,null,false],
    ['future','claimed',150,150,true],['travelling','travelling',90,null,true],['recall','recalled',90,null,false],['transfer','failed_transfer',90,null,false]];
foreach($cases as [$id,$state,$ready,$claimed,$won]){
    foreach([$id,$state,$ready,$claimed,$snapshot,json_encode(['won'=>$won]),$reward] as $i=>$v)$insert->bindValue($i+1,$v,$v===null?SQLITE3_NULL:(is_int($v)?SQLITE3_INTEGER:SQLITE3_TEXT));
    $insert->execute();
}
$rows=mmp_activity($db,100);
check_preview(count($rows)===3,'exclude future, travelling, recalled and ownership-failed runs');
check_preview($rows[0]['credited_dspoinc']===null&&$rows[0]['loot']===[],'unclaimed loot never disclosed');
check_preview($rows[1]['won']===false,'defeat distinguished');
check_preview($rows[2]['credited_dspoinc']===1234&&$rows[2]['loot'][0]['quantity']===1,'claimed receipt amount shown');
check_preview(!str_contains(json_encode($rows),'PRIVATE_'),'identity and private receipt projection');
check_preview($rows[0]['crew'][0]==='Pip <script>','names preserved as text for safe DOM rendering');
$db->exec("INSERT INTO tbl_mouse_mission_runs SELECT 'x'||rowid,state,ready_at,claimed_at,snapshot_json,result_json,reward_json FROM tbl_mouse_mission_runs");
$db->exec("INSERT INTO tbl_mouse_mission_runs SELECT 'y'||rowid,state,ready_at,claimed_at,snapshot_json,result_json,reward_json FROM tbl_mouse_mission_runs");
check_preview(count(mmp_activity($db,100))===8,'activity bounded to eight');
$db->close();
$path=tempnam(sys_get_temp_dir(),'mmp-');
try{
    $fixture=new SQLite3($path);$fixture->exec('CREATE TABLE test(n INTEGER)');$fixture->close();
    $read=mmp_open($path);check_preview($read->querySingle('PRAGMA query_only')===1,'query-only enabled');
    $read->enableExceptions(true);
    try{$read->exec('INSERT INTO test VALUES(1)');throw new RuntimeException('write unexpectedly succeeded');}
    catch(Exception $error){check_preview(str_contains($error->getMessage(),'readonly'),'read-only handle rejects writes');}
    $read->close();
}finally{unlink($path);}
$export=require __DIR__.'/api/config/mouse-missions-public-preview.php';
check_preview(count($export['levels'])===47,'published snapshot has 47 destinations');
echo "PASS public preview: minimized fields, bounded returns, private data excluded, claimed-only awards, read-only handle and 47-destination snapshot.\n";
