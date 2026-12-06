<?php
declare(strict_types=1);
// Local bot bridge. Never uses the runtime/live bot DB or changes Discord roles.
if(PHP_SAPI!=='cli'||PHP_OS_FAMILY!=='Windows'||getenv('NARRRFS_HOLDER_SYNC_PREVIEW_ENABLED')!=='1'){fwrite(STDERR,"preview_disabled\n");exit(1);}
$user=$argv[1]??'';if(!is_string($user)||!preg_match('/\A[0-9]{17,20}\z/D',$user)){fwrite(STDERR,"invalid_user\n");exit(1);}
$expected='C:/Users/Max/narrrfs-missions-sandbox-20261205/preview-v1.sqlite';
$actual=realpath($expected);if(!$actual || strtolower(str_replace('\\','/',$actual))!==strtolower($expected)){fwrite(STDERR,"sandbox_unavailable\n");exit(1);}
$lock=fopen(sys_get_temp_dir().'/narrrfs-holder-preview.lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){fwrite(STDERR,"preview_busy\n");exit(1);}
try{
    require_once __DIR__.'/../api/lib/holder-sync-service-v1.php';require_once __DIR__.'/../api/lib/holder-helius-v1.php';
    $key=getenv('HELIUS_API_KEY');if(!is_string($key)||$key===''){$f=__DIR__.'/../api/config/helius-api-key.php';if(is_file($f)){require $f;$key=$HELIUS_API_KEY??'';}}
    if(!is_string($key)||$key===''||$key==='YOUR_HELIUS_API_KEY_HERE')throw new RuntimeException('provider_not_configured');
    $db=new PDO('sqlite:'.$actual,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);$db->exec('PRAGMA busy_timeout=10000');
    $q=$db->prepare('SELECT wallet FROM tbl_holder_wallet_links_v1 WHERE user_id=? ORDER BY wallet LIMIT 6');$q->execute([$user]);$wallets=$q->fetchAll(PDO::FETCH_COLUMN);
    if(count($wallets)>5)throw new RuntimeException('too_many_wallets');
    $transport=holder_helius_transport($key);$results=[];
    foreach($wallets as $wallet)$results[]=holder_sync_one($db,$user,$wallet,['genesis'=>'AtJCkW4as31C7cF4zQbZdvTt488ejUuacgynZpohVmML','vip'=>'CUJH8MV68154vS8wTW15vAKxN6KazNpraFZ1FP8CVojg'],$transport,time(),true);
    $complete=0;$unknown=0;$genesis=0;$vip=0;foreach($results as $result){if($result['state']==='complete'){$complete++;$genesis+=$result['counts']['genesis'];$vip+=$result['counts']['vip'];}else $unknown++;}
    echo json_encode(['success'=>true,'wallets'=>count($wallets),'complete'=>$complete,'unknown'=>$unknown,'genesis'=>$genesis,'vip'=>$vip],JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,"holder_preview_unavailable\n");exit(1);}finally{flock($lock,LOCK_UN);fclose($lock);}
