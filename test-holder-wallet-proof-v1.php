<?php
declare(strict_types=1);
require __DIR__.'/api/lib/holder-wallet-proof-v1.php';
if (!function_exists('sodium_crypto_sign_keypair')) throw new RuntimeException('Run with sodium enabled in the disposable test process.');

/** Test-only Base58 encoder for independently generated wallet fixtures. */
function fixture_base58(string $binary): string {
    $alphabet='123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
    $digits=[0];
    foreach (unpack('C*',$binary) as $byte) {
        $carry=$byte;
        foreach($digits as $i=>$digit){$carry += $digit*256;$digits[$i]=$carry%58;$carry=intdiv($carry,58);}
        while($carry>0){$digits[]=$carry%58;$carry=intdiv($carry,58);}
    }
    $leading=strspn($binary,"\0");
    while(count($digits)>1 && end($digits)===0)array_pop($digits);
    if(count($digits)===1 && $digits[0]===0)$digits=[];
    return str_repeat('1',$leading).implode('',array_map(fn($v)=>$alphabet[$v],array_reverse($digits)));
}
$checks=0;
function check_proof(bool $ok,string $label): void {global $checks; $checks++;if(!$ok)throw new RuntimeException('FAIL '.$label);}
$pair=sodium_crypto_sign_keypair();$public=sodium_crypto_sign_publickey($pair);$secret=sodium_crypto_sign_secretkey($pair);$wallet=fixture_base58($public);
$user='1999999999999999999';$session=[];$now=1000000;
check_proof(holder_proof_decode_base58($wallet)===$public,'public key round trip');
check_proof(holder_proof_decode_base58('11111111111111111111111111111111')===str_repeat("\0",32),'leading zeros');
check_proof(holder_proof_decode_base58('0')===null,'invalid base58');
$message=holder_proof_issue($session,$user,$wallet,$now);$signature=bin2hex(sodium_crypto_sign_detached($message,$secret));
check_proof(holder_proof_consume($session,$user,$wallet,$message,$signature,$now+1),'valid proof');
check_proof(!holder_proof_consume($session,$user,$wallet,$message,$signature,$now+1),'replay rejected');
$message=holder_proof_issue($session,$user,$wallet,$now);$signature=bin2hex(sodium_crypto_sign_detached($message,$secret));
check_proof(!holder_proof_consume($session,'1888888888888888888',$wallet,$message,$signature,$now+1),'wrong user');
$message=holder_proof_issue($session,$user,$wallet,$now);$signature=bin2hex(sodium_crypto_sign_detached($message,$secret));
check_proof(!holder_proof_consume($session,$user,$wallet,$message,$signature,$now+300),'expired');
$message=holder_proof_issue($session,$user,$wallet,$now);$signature=bin2hex(sodium_crypto_sign_detached($message,$secret));
check_proof(!holder_proof_consume($session,$user,$wallet,$message.'changed',$signature,$now+1),'message tampering');
$message=holder_proof_issue($session,$user,$wallet,$now);$signature=bin2hex(sodium_crypto_sign_detached($message,$secret));
check_proof(!holder_proof_consume($session,$user,$wallet,$message,str_repeat('0',128),$now+1),'forged signature');
check_proof(!holder_proof_consume($session,$user,$wallet,$message,$signature,$now+1),'failed proof consumes challenge');
echo "PASS holder wallet proof: $checks checks, generated disposable keys only.\n";
