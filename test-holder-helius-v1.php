<?php
declare(strict_types=1);
require __DIR__.'/api/lib/holder-helius-v1.php';
$n=0;function check_transport(bool $ok,string $label): void {global $n;$n++;if(!$ok)throw new RuntimeException('FAIL '.$label);}
$key='fixture_key';$wallet='fixture-wallet';$collections=['genesis'=>'genesis-collection','vip'=>'vip-collection'];
$asset=['id'=>'fixture-mint','ownership'=>['owner'=>$wallet],'grouping'=>[['group_key'=>'collection','group_value'=>$collections['genesis'],'verified'=>true]]];
$calls=0;$transport=holder_helius_transport($key,function($url,$body)use(&$calls,$asset){$calls++;$request=json_decode($body,true,512,JSON_THROW_ON_ERROR);check_transport(str_starts_with($url,'https://mainnet.helius-rpc.com/') && $request['params']['displayOptions']['showUnverifiedCollections']===false,'pinned transport and verified filter');return ['status'=>200,'body'=>json_encode(['jsonrpc'=>'2.0','id'=>'holder-sync-v1','result'=>['items'=>[$asset]]])];});
$result=holder_scan_wallet($wallet,$collections,$transport,2,3);check_transport($result['complete'] && $result['counts']['genesis']===1 && $calls===1,'complete mocked scan');
foreach ([['status'=>403,'body'=>'{}'],['status'=>200,'body'=>'not json'],['status'=>200,'body'=>'{"jsonrpc":"2.0","id":"holder-sync-v1","error":{}}'],['status'=>200,'body'=>'{"jsonrpc":"2.0","id":"wrong","result":{"items":[]}}']] as $failure){$bad=holder_helius_transport($key,fn()=>$failure);check_transport(!holder_scan_wallet($wallet,$collections,$bad,2,3)['complete'],'provider failure is unknown');}
echo "PASS Helius transport: $n checks; mock HTTP only.\n";
