<?php
declare(strict_types=1);
// Local bot bridge. Never uses the runtime/live bot DB or changes Discord roles.
if(PHP_SAPI!=='cli'||PHP_OS_FAMILY!=='Windows'||getenv('NARRRFS_HOLDER_SYNC_PREVIEW_ENABLED')!=='1'){fwrite(STDERR,"preview_disabled\n");exit(1);}
$user=$argv[1]??'';if(!is_string($user)||!preg_match('/\A[0-9]{17,20}\z/D',$user)){fwrite(STDERR,"invalid_user\n");exit(1);}
$expected='C:/Users/Max/narrrfs-missions-sandbox-20261205/preview-v1.sqlite';
$actual=realpath($expected);if(!$actual || strtolower(str_replace('\\','/',$actual))!==strtolower($expected)){fwrite(STDERR,"sandbox_unavailable\n");exit(1);}
$lock=fopen(sys_get_temp_dir().'/narrrfs-holder-preview.lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){fwrite(STDERR,"preview_busy\n");exit(1);}
try{
    require_once __DIR__.'/../api/lib/holder-bulk-report-v1.php';require_once __DIR__.'/../api/lib/holder-helius-v1.php';
    $key=getenv('HELIUS_API_KEY');if(!is_string($key)||$key===''){$f=__DIR__.'/../api/config/helius-api-key.php';if(is_file($f)){require $f;$key=$HELIUS_API_KEY??'';}}
    if(!is_string($key)||$key===''||$key==='YOUR_HELIUS_API_KEY_HERE')throw new RuntimeException('provider_not_configured');
    $db=new PDO('sqlite:file:'.str_replace('\\','/',$actual).'?mode=ro',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);$db->exec('PRAGMA query_only=ON;PRAGMA busy_timeout=10000');
    // Include registered legacy wallets for report-only review, while never
    // treating a shared association as proof or a failed scan as zero.
    $member=null;foreach(holder_bulk_candidates($db) as $candidate)if($candidate['user_id']===$user){$member=$candidate;break;}
    if($member===null)$member=['user_id'=>$user,'username'=>'','wallets'=>[],'ambiguous_wallets'=>[]];
    if(count($member['wallets'])>5)throw new RuntimeException('too_many_wallets');
    $transport=holder_helius_transport($key);$collections=['genesis'=>'AtJCkW4as31C7cF4zQbZdvTt488ejUuacgynZpohVmML','vip'=>'CUJH8MV68154vS8wTW15vAKxN6KazNpraFZ1FP8CVojg'];
    $row=holder_bulk_observe($member,static fn($wallet)=>holder_scan_wallet($wallet,$collections,$transport,100,100,true),'both');
    echo json_encode(['success'=>true,'wallets'=>$row['wallets'],'complete'=>$row['complete'],'unknown'=>$row['unknown'],'ambiguous'=>$row['ambiguous'],'legacy_unproved'=>$row['legacy_unproved'],'proved_preview'=>$row['proved_preview'],'genesis'=>$row['counts']['genesis']??0,'vip'=>$row['counts']['vip']??0],JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,"holder_preview_unavailable\n");exit(1);}finally{flock($lock,LOCK_UN);fclose($lock);}
