<?php
declare(strict_types=1);
require_once __DIR__.'/../lib/mouse-missions-http.php';
require_once __DIR__.'/../lib/mouse-missions-outbox-v1.php';
try{
    $settings=mm_preview_settings();
    if(getenv('NARRRFS_MOUSE_MISSIONS_NOTIFICATIONS_ENABLED')!=='1')throw new MouseMissionError('notifications_disabled',503);
    $secret=getenv('NARRRFS_MOUSE_MISSIONS_OUTBOX_SECRET');$auth=$_SERVER['HTTP_AUTHORIZATION']??'';
    if(!is_string($secret)||!preg_match('/^[A-Za-z0-9_-]{32,128}$/D',$secret))throw new MouseMissionError('notification_auth_unavailable',503);
    if(!preg_match('/^Bearer ([A-Za-z0-9_-]{32,128})$/D',$auth,$m)||!hash_equals($secret,$m[1]))throw new MouseMissionError('unauthorized',401);
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST')throw new MouseMissionError('method_not_allowed',405);
    if(strtolower(trim(explode(';',$_SERVER['CONTENT_TYPE']??'')[0]))!=='application/json')throw new MouseMissionError('json_required',415);
    $in=mm_http_input();$db=mm_open($settings['db_path']);
    if(($in['action']??'')==='lease')$result=['batch'=>mm_outbox_lease($db,$in['targets']??['personal'],mm_int($in['limit']??10,'limit',1,20),time())];
    else $result=mm_outbox_ack($db,$in,time());
    header('Content-Type: application/json');header('Cache-Control: no-store');echo mm_json(['success'=>true,'result'=>$result]);
}catch(Throwable $e){mm_http_error($e);}
