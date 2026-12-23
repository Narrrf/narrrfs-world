<?php
declare(strict_types=1);
$endpoint=var_export(__DIR__.'/api/user/christmas-advent-2026-completion.php',true);
function route(string $code): array { $p=proc_open([PHP_BINARY,'-r',$code],[1=>['pipe','w'],2=>['pipe','w']],$pipes); $out=stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]); if(proc_close($p)!==0) throw new RuntimeException($err); return json_decode($out,true,512,JSON_THROW_ON_ERROR); }
function expectCode(array $result,string $code):void { if(($result['error']??'')!==$code) throw new RuntimeException('Expected '.$code.': '.json_encode($result)); }
expectCode(route('putenv("NARRRFS_CHRISTMAS_ADVENT_2026_PAYOUT_ENABLED"); $_SERVER["REQUEST_METHOD"]="POST"; require '.$endpoint.';'),'claim_unavailable');
expectCode(route('putenv("NARRRFS_CHRISTMAS_ADVENT_2026_PAYOUT_ENABLED=1"); $_SERVER["REQUEST_METHOD"]="GET"; require '.$endpoint.';'),'method_not_allowed');
expectCode(route('putenv("NARRRFS_CHRISTMAS_ADVENT_2026_PAYOUT_ENABLED=1"); $_SERVER["REQUEST_METHOD"]="POST"; require '.$endpoint.';'),'authentication_required');
echo "PASS completion recovery gate, method and anonymous authorization\n";
