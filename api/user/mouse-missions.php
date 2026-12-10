<?php
declare(strict_types=1);
require_once __DIR__.'/../lib/mouse-missions-http.php';
try{
    $settings=mm_preview_settings();require_once __DIR__.'/../config/session.php';
    // The local demo owns only synthetic records in the disposable sandbox. It
    // never impersonates a holder or grants access to their personal missions.
    $demo=($_GET['demo']??'')==='1';$user=$demo?'1999999999999999999':trim((string)($_SESSION['discord_id']??''));
    if(!$user)throw new MouseMissionError('authentication_required',401);
    $db=mm_open($settings['db_path']);$method=$_SERVER['REQUEST_METHOD']??'GET';$tokenKey='mouse_missions_csrf_'.($demo?'demo':'holder');
    if($method==='GET'){
        $db->exec('PRAGMA query_only=ON');$data=mm_base($db,$user,time());
        $token=bin2hex(random_bytes(32));$_SESSION[$tokenKey]=['token'=>$token,'at'=>time()];session_write_close();
        header('Content-Type: application/json');header('Cache-Control: no-store');echo mm_json(['success'=>true,'preview'=>true,'demo'=>$demo,'csrf_token'=>$token,'data'=>$data]);exit;
    }
    mm_http_post();$csrf=$_SESSION[$tokenKey]??[];
    if(!is_string($csrf['token']??null)||time()-($csrf['at']??0)>3600||!hash_equals($csrf['token'],(string)($_SERVER['HTTP_X_CSRF_TOKEN']??'')))throw new MouseMissionError('csrf_rejected',403);
    unset($_SESSION[$tokenKey]);session_write_close();$in=mm_http_input();$now=time();
    if(($in['action']??'')==='depart')$result=mm_depart($db,$user,$in,$now);
    elseif(in_array($in['action']??'',['claim','recall'],true))$result=mm_finish($db,$user,$in,$now);
    elseif(($in['action']??'')==='preview_complete'){
        // Deliberate local test control: no production gate or browser clock can
        // shorten a live expedition. It advances only this preview user's run.
        $result=mm_write($db,$user,$in,function()use($db,$user,$in,$now){$r=mm_one($db,"SELECT run_id FROM tbl_mouse_mission_runs WHERE run_id=? AND user_id=? AND state='travelling'",[$in['run_id']??'',$user]);if(!$r)throw new MouseMissionError('mission_not_found',404);mm_rows($db,'UPDATE tbl_mouse_mission_runs SET ready_at=? WHERE run_id=?',[$now-1,$r['run_id']]);mm_audit($db,$user,'preview_complete',$r['run_id']);return ['run_id'=>$r['run_id'],'state'=>'ready'];});
    }else throw new MouseMissionError('invalid_action',422);
    header('Content-Type: application/json');header('Cache-Control: no-store');echo mm_json(['success'=>true,'result'=>$result]);
}catch(Throwable $e){mm_http_error($e);}
