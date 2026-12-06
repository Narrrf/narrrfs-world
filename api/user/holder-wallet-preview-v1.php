<?php
declare(strict_types=1);
require_once __DIR__.'/../lib/mouse-missions-http.php';
require_once __DIR__.'/../lib/holder-wallet-links-v1.php';
require_once __DIR__.'/../lib/holder-sync-service-v1.php';
require_once __DIR__.'/../lib/holder-helius-v1.php';
try {
    $settings=mm_preview_settings();
    require_once __DIR__.'/../config/session.php';
    $user=trim((string)($_SESSION['discord_id']??''));
    if(!preg_match('/\A[0-9]{17,20}\z/D',$user))throw new MouseMissionError('authentication_required',401);
    $db=mm_open($settings['db_path']);
    if(($_SERVER['REQUEST_METHOD']??'GET')==='GET'){
        $token=bin2hex(random_bytes(32));$_SESSION['holder_preview_csrf']=['token'=>$token,'at'=>time()];
        $data=holder_sync_status($db,$user);session_write_close();
        header('Content-Type: application/json');header('Cache-Control: no-store');echo mm_json(['success'=>true,'preview'=>true,'csrf_token'=>$token,'wallets'=>$data]);exit;
    }
    mm_http_post();$csrf=$_SESSION['holder_preview_csrf']??[];
    if(!is_string($csrf['token']??null) || time()-($csrf['at']??0)>300 || !hash_equals($csrf['token'],(string)($_SERVER['HTTP_X_CSRF_TOKEN']??'')))throw new MouseMissionError('csrf_rejected',403);
    unset($_SESSION['holder_preview_csrf']);$in=mm_http_input();$wallet=$in['wallet']??'';$action=$in['action']??'';
    if(!is_string($wallet) || strlen(holder_proof_decode_base58($wallet)??'')!==32)throw new MouseMissionError('invalid_wallet',422);
    if($action==='challenge'){
        if(!function_exists('sodium_crypto_sign_verify_detached'))throw new MouseMissionError('wallet_proof_unavailable',503);
        $result=['message'=>holder_proof_issue($_SESSION,$user,$wallet,time()),'expires_in'=>300];session_write_close();
    }elseif($action==='link'){
        $message=$in['message']??'';$signature=$in['signature']??'';
        if(!is_string($message)||!is_string($signature))throw new MouseMissionError('invalid_request',422);
        try{$result=holder_link_verified_wallet($db,$_SESSION,$user,$wallet,$message,$signature,time());}
        catch(RuntimeException $e){if(in_array($e->getMessage(),['wallet_proof_rejected','wallet_already_linked'],true))throw new MouseMissionError($e->getMessage(),409);throw $e;}
        session_write_close();
    }elseif($action==='scan'){
        session_write_close();$key=getenv('HELIUS_API_KEY');
        // Match the existing XAMPP provider configuration; do not print it.
        // The entire endpoint is guarded to Windows loopback before this point.
        if(!is_string($key)||$key===''){
            $localConfig=__DIR__.'/../config/helius-api-key.php';
            if(is_file($localConfig)){require $localConfig;$key=$HELIUS_API_KEY??'';}
        }
        if(!is_string($key)||$key===''||$key==='YOUR_HELIUS_API_KEY_HERE')throw new MouseMissionError('provider_not_configured',503);
        $result=holder_sync_one($db,$user,$wallet,['genesis'=>'AtJCkW4as31C7cF4zQbZdvTt488ejUuacgynZpohVmML','vip'=>'CUJH8MV68154vS8wTW15vAKxN6KazNpraFZ1FP8CVojg'],holder_helius_transport($key),time(),true);
    }else throw new MouseMissionError('invalid_action',422);
    header('Content-Type: application/json');header('Cache-Control: no-store');echo mm_json(['success'=>true,'preview'=>true,'result'=>$result]);
}catch(Throwable $e){mm_http_error($e);}
