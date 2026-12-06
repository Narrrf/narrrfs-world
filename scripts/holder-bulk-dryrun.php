<?php
declare(strict_types=1);
// Explicit local-only report against a read-only sandbox snapshot. No role or
// database writes. Legacy wallet associations are observations, not proof.
if(PHP_SAPI!=='cli'||PHP_OS_FAMILY!=='Windows'||($argv[1]??'')!=='--run-sandbox-dry-run'){fwrite(STDERR,"explicit_sandbox_flag_required\n");exit(1);}
$filter=$argv[2]??'both';if(!in_array($filter,['both','genesis','vip'],true)){fwrite(STDERR,"invalid_collection\n");exit(1);}
$expected='C:/Users/Max/narrrfs-missions-sandbox-20261205/preview-v1.sqlite';$actual=realpath($expected);
if(!$actual||strtolower(str_replace('\\','/',$actual))!==strtolower($expected)){fwrite(STDERR,"sandbox_unavailable\n");exit(1);}
require_once __DIR__.'/../api/lib/holder-bulk-report-v1.php';require_once __DIR__.'/../api/lib/holder-helius-v1.php';
$key=getenv('HELIUS_API_KEY');if(!is_string($key)||$key===''){$f='C:/xampp-server/htdocs/narrrfs-world/api/config/helius-api-key.php';if(is_file($f)){require $f;$key=$HELIUS_API_KEY??'';}}
if(!is_string($key)||$key===''||$key==='YOUR_HELIUS_API_KEY_HERE'){fwrite(STDERR,"provider_not_configured\n");exit(1);}
$db=new PDO('sqlite:file:'.str_replace('\\','/',$actual).'?mode=ro',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);$db->exec('PRAGMA query_only=ON;PRAGMA busy_timeout=10000');
$members=holder_bulk_candidates($db);$directory='C:/Users/Max/narrrfs-missions-sandbox-20261205/holder-reports';if(!is_dir($directory)&&!mkdir($directory,0700,true))throw new RuntimeException('report_directory_unavailable');
$lock=fopen(sys_get_temp_dir().'/narrrfs-holder-bulk-dryrun.lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('report_already_running');
$file=$directory.'/holder-dryrun-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4)).'.jsonl';$stream=fopen($file,'xb');if(!$stream)throw new RuntimeException('report_create_failed');
$collections=['genesis'=>'AtJCkW4as31C7cF4zQbZdvTt488ejUuacgynZpohVmML','vip'=>'CUJH8MV68154vS8wTW15vAKxN6KazNpraFZ1FP8CVojg'];$rawTransport=holder_helius_transport($key);$cache=[];$last=0.0;
$transport=static function($wallet,$page,$limit)use($rawTransport,&$last){$delay=0.6-(microtime(true)-$last);if($delay>0)usleep((int)($delay*1000000));$last=microtime(true);return $rawTransport($wallet,$page,$limit);};
$scan=static function($wallet)use(&$cache,$collections,$transport){if(!preg_match('/\A[1-9A-HJ-NP-Za-km-z]{32,44}\z/D',$wallet))return ['complete'=>false];if(!array_key_exists($wallet,$cache))$cache[$wallet]=holder_scan_wallet($wallet,$collections,$transport,100,25,true);return $cache[$wallet];};
$summary=['members'=>0,'no_wallet'=>0,'provider_reported'=>0,'unknown'=>0,'with_legacy_links'=>0,'with_proved_links'=>0,'unique_wallets'=>0,'collection'=>$filter];
try{
    fwrite($stream,json_encode(['type'=>'metadata','scope'=>'local snapshot tbl_users; NOT current Discord guild membership','role_comparison'=>'not performed','wallet_associations'=>'legacy_unproved unless separately labelled proved_preview','provider'=>'Helius','collection'=>$filter,'created_utc'=>gmdate('c')],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n");
    foreach($members as $member){$row=holder_bulk_observe($member,$scan,$filter);$summary['members']++;$summary[$row['state']]++;if($row['legacy_unproved'])$summary['with_legacy_links']++;if($row['proved_preview'])$summary['with_proved_links']++;fwrite($stream,json_encode(['type'=>'member']+$row,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE|JSON_UNESCAPED_SLASHES)."\n");}
    $summary['unique_wallets']=count($cache);fwrite($stream,json_encode(['type'=>'summary']+$summary,JSON_THROW_ON_ERROR)."\n");fflush($stream);echo json_encode(['success'=>true,'report'=>$file,'summary'=>$summary],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES).PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,"report_failed_incomplete_file_preserved\n");exit(1);}finally{fclose($stream);flock($lock,LOCK_UN);fclose($lock);}
