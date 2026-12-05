<?php
declare(strict_types=1);
require_once __DIR__.'/../lib/mouse-missions-http.php';
try{
    $settings=mm_preview_settings();
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET')throw new MouseMissionError('method_not_allowed',405);
    $db=mm_open($settings['db_path']);$db->exec('PRAGMA query_only=ON');
    header('Content-Type: application/json');header('Cache-Control: no-store');echo mm_json(['success'=>true,'preview'=>true,'data'=>mm_community($db,time())]);
}catch(Throwable $e){mm_http_error($e);}
