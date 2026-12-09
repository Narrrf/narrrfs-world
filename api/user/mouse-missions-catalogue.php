<?php
declare(strict_types=1);
require_once __DIR__.'/../lib/mouse-missions-public-preview.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){
    http_response_code(405);header('Allow: GET');echo '{"success":false,"error":"method_not_allowed"}';exit;
}
try{
    // Production serves an explicitly exported preview, with no DB or game API access.
    $data=require __DIR__.'/../config/mouse-missions-public-preview.php';
    $data['source']='published_preview';$data['activity_mode']='not_open';$data['activity']=[];
    $host=$_SERVER['HTTP_HOST']??'';$remote=$_SERVER['REMOTE_ADDR']??'';
    if(PHP_OS_FAMILY==='Windows'&&in_array($remote,['127.0.0.1','::1'],true)&&preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/D',$host)){
        // Existing guard validates the external sandbox path; no normal XAMPP DB fallback.
        require_once __DIR__.'/../lib/mouse-missions-http.php';
        $settings=mm_preview_settings();$db=mmp_open($settings['db_path']);
        $data['levels']=mmp_levels($db);$data['activity']=mmp_activity($db,time());$db->close();
        $data['source']='local_foundry';$data['activity_mode']='sandbox';
    }
    echo json_encode(['success'=>true,'data'=>$data],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
}catch(Throwable $error){
    error_log('[Mission catalogue] Read-only preview unavailable: '.get_class($error));
    http_response_code(503);echo '{"success":false,"error":"mission_preview_unavailable"}';
}
