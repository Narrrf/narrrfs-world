<?php
declare(strict_types=1);
require_once __DIR__.'/mouse-missions-v1.php';

/** Local preview is opt-in, Windows/loopback only and uses a file outside web root.
 * No feature env var can enable this candidate on Render. Production requires
 * a separately reviewed migration, chain watcher and rollout patch.
 */
function mm_preview_settings(): array {
    $host=$_SERVER['HTTP_HOST']??''; $remote=$_SERVER['REMOTE_ADDR']??'';
    if(PHP_OS_FAMILY!=='Windows'||!in_array($remote,['127.0.0.1','::1'],true)||!preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/D',$host)) throw new MouseMissionError('missions_preview_unavailable',503);
    $root=dirname(__DIR__,2);$file=getenv('NARRRFS_MOUSE_MISSIONS_PREVIEW_CONFIG')?:dirname($root,2).'/mouse-missions-preview.php';
    if(!is_file($file))throw new MouseMissionError('missions_preview_not_configured',503);
    $settings=require $file;
    if(!is_array($settings)||($settings['enabled']??false)!==true)throw new MouseMissionError('missions_preview_disabled',503);
    $path=realpath($settings['db_path']??'');$normal=realpath($root.'/db/narrrf_world.sqlite');
    if(!$path||$path===$normal||str_starts_with(strtolower(str_replace('\\','/',$path)),strtolower(str_replace('\\','/',$root)).'/'))throw new MouseMissionError('unsafe_preview_database',503);
    return $settings;
}
/** Return a minimized JSON error with no paths, tokens, SQL, or exception detail. */
function mm_http_error(Throwable $e): never {
    http_response_code($e instanceof MouseMissionError?$e->httpStatus:500);
    header('Content-Type: application/json');header('Cache-Control: no-store');
    if(!$e instanceof MouseMissionError)error_log('[Mouse Missions preview] '.get_class($e).': '.$e->getMessage());
    echo mm_json(['success'=>false,'error'=>$e instanceof MouseMissionError?$e->publicCode:'mission_operation_unavailable']);exit;
}
/** Decode a bounded JSON object; player identity never comes from this payload. */
function mm_http_input(): array {
    $raw=file_get_contents('php://input',false,null,0,131073);if(strlen($raw)>131072)throw new MouseMissionError('request_too_large',413);
    try{$in=json_decode($raw,true,32,JSON_THROW_ON_ERROR);}catch(JsonException){throw new MouseMissionError('invalid_json',400);}
    if(!is_array($in)||array_is_list($in))throw new MouseMissionError('invalid_request',400);return $in;
}
/** Require a same-origin JSON POST, before issuing or consuming a token. */
function mm_http_post(): void {
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST')throw new MouseMissionError('method_not_allowed',405);
    if(strtolower(trim(explode(';',$_SERVER['CONTENT_TYPE']??'')[0]))!=='application/json')throw new MouseMissionError('unsupported_media_type',415);
    if(($_SERVER['HTTP_ORIGIN']??'')!=='http://'.($_SERVER['HTTP_HOST']??''))throw new MouseMissionError('origin_rejected',403);
}
