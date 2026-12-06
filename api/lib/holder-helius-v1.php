<?php
declare(strict_types=1);
require_once __DIR__.'/holder-scan-v1.php';

/**
 * Create the narrow Helius DAS transport. Credentials never enter error output
 * or client responses. No redirects, partial pages or RPC errors are accepted.
 * This helper is not connected to a live route or scheduler by itself.
 */
function holder_helius_transport(string $apiKey, ?callable $httpPost=null): callable
{
    if ($apiKey==='' || strlen($apiKey)>256 || !preg_match('/\A[A-Za-z0-9_-]+\z/D',$apiKey)) throw new InvalidArgumentException('provider_configuration_unavailable');
    if ($httpPost===null) {
        $httpPost=static function(string $url,string $body): array {
            if (!function_exists('curl_init')) throw new RuntimeException('provider_unavailable');
            $ch=curl_init($url);
            curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>20,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);
            $raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
            if (!is_string($raw) || strlen($raw)>10000000 || $status!==200) throw new RuntimeException('provider_unavailable');
            return ['status'=>$status,'body'=>$raw];
        };
    }
    return static function(string $wallet,int $page,int $limit) use($apiKey,$httpPost): array {
        $id='holder-sync-v1';
        $body=json_encode(['jsonrpc'=>'2.0','id'=>$id,'method'=>'getAssetsByOwner','params'=>['ownerAddress'=>$wallet,'page'=>$page,'limit'=>$limit,'displayOptions'=>['showFungible'=>false,'showUnverifiedCollections'=>false]]],JSON_THROW_ON_ERROR);
        $response=$httpPost('https://mainnet.helius-rpc.com/?api-key='.rawurlencode($apiKey),$body);
        if (!is_array($response) || ($response['status']??null)!==200 || !is_string($response['body']??null) || strlen($response['body'])>10000000) throw new RuntimeException('provider_unavailable');
        try { $json=json_decode($response['body'],true,64,JSON_THROW_ON_ERROR); } catch (JsonException $e) { throw new RuntimeException('provider_unavailable'); }
        if (!is_array($json) || ($json['jsonrpc']??null)!=='2.0' || ($json['id']??null)!==$id || isset($json['error']) || !is_array($json['result']??null) || !is_array($json['result']['items']??null)) throw new RuntimeException('provider_unavailable');
        return ['items'=>$json['result']['items']];
    };
}
