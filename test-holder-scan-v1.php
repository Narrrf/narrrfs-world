<?php
declare(strict_types=1);
require __DIR__.'/api/lib/holder-scan-v1.php';
$n=0;function check_scan(bool $ok,string $label):void {global $n;$n++;if(!$ok)throw new RuntimeException('FAIL '.$label);}
$collections=['genesis'=>'genesis-collection','vip'=>'vip-collection'];$wallet='fixture-wallet';
$asset=fn($id,$collection)=>['id'=>$id,'ownership'=>['owner'=>$wallet],'grouping'=>[['group_key'=>'collection','group_value'=>$collection,'verified'=>true]]];
$a=$asset('asset-1',$collections['genesis']);$b=$asset('asset-2',$collections['vip']);
$scan=holder_scan_wallet($wallet,$collections,fn($w,$p,$l)=>['items'=>$p===1?[$a,$b]:[]],2,3);
check_scan($scan['complete'] && $scan['counts']===['genesis'=>1,'vip'=>1],'complete paginated counts');
$scan=holder_scan_wallet($wallet,$collections,fn()=>['items'=>[]],2,3);
check_scan($scan['complete'] && $scan['counts']['genesis']===0,'complete empty response');
$scan=holder_scan_wallet($wallet,$collections,function($w,$p)use($a,$b){if($p===2)throw new RuntimeException('timeout');return ['items'=>[$a,$b]];},2,3);
check_scan(!$scan['complete'] && $scan['counts']===null,'partial timeout unknown');
check_scan(!holder_scan_wallet($wallet,$collections,fn()=>['items'=>[$a,$a]],2,3)['complete'],'duplicate pages rejected');
$wrong=$a;$wrong['ownership']['owner']='someone-else';
check_scan(!holder_scan_wallet($wallet,$collections,fn()=>['items'=>[$wrong]],2,3)['complete'],'wrong owner rejected');
$unverified=$a;$unverified['grouping'][0]['verified']=false;
check_scan(!holder_scan_wallet($wallet,$collections,fn()=>['items'=>[$unverified]],2,3)['complete'],'unverified collection rejected');
$missingVerification=$a;unset($missingVerification['grouping'][0]['verified']);
check_scan(!holder_scan_wallet($wallet,$collections,fn()=>['items'=>[$missingVerification]],2,3)['complete'],'missing collection proof is unknown');
$reported=holder_scan_wallet($wallet,$collections,fn()=>['items'=>[$missingVerification]],2,3,true);
check_scan($reported['complete'] && $reported['assurance']==='provider_reported','explicit report-only grouping is labeled');
check_scan(!holder_scan_wallet($wallet,$collections,fn()=>['items'=>[$a,$b]],2,1)['complete'],'page cap unknown');
check_scan(!holder_scan_wallet($wallet,$collections,fn()=>['error'=>'rate limited'],2,3)['complete'],'provider error unknown');
echo "PASS holder scan: $n checks; mock provider only.\n";
