<?php
declare(strict_types=1);
require_once __DIR__.'/../../lib/mouse-missions-http.php';
require_once __DIR__.'/../../lib/mouse-missions-media.php';
try{
    $settings=mm_preview_settings();putenv('NARRRFS_OWNER_MOUSE_MISSIONS_ENABLED=1');
    require_once __DIR__.'/../../config/admin-authorization.php';
    // Simulation is read-only internally, but accepts a configuration POST:
    // reuse the existing owner-only JSON/Origin/CSRF boundary before computing.
    $mode=$_GET['mode']??'read';$route=$mode==='csrf'?'csrf':(in_array($mode,['save','simulate'],true)?'write':($mode==='upload'?'upload':'read'));
    $actor=narrrfs_require_admin_request('owner_control.mouse_missions.'.$route.'.v1');
    header('Content-Type: application/json');header('Cache-Control: no-store');
    if($route==='csrf'){
        $in=mm_http_input();$scope=($in['action']??'')==='upload'?'owner_control.mouse_missions.upload.v1':'owner_control.mouse_missions.write.v1';
        echo mm_json(['success'=>true,'csrf_token'=>narrrfs_issue_admin_csrf_token($_SESSION,null,null,$scope)]);exit;
    }
    $db=mm_open($settings['db_path']);
    if($route==='read'){
        $db->exec('PRAGMA query_only=ON');echo mm_json(['success'=>true,'levels'=>mm_rows($db,'SELECT * FROM tbl_mouse_mission_levels ORDER BY background'),
            'presets'=>mm_band_presets(),
            'store'=>mm_rows($db,'SELECT item_id,item_name FROM tbl_store_items WHERE is_active=1 ORDER BY item_name'),
            'genetic'=>mm_rows($db,'SELECT catalog_id,display_title FROM tbl_genetic_trait_catalog WHERE is_active=1 AND is_visible=1 ORDER BY display_title'),
            'audit'=>mm_rows($db,'SELECT audit_id,actor,action,target,created_at FROM tbl_mouse_mission_audit ORDER BY audit_id DESC LIMIT 50')]);exit;
    }
    if($route==='upload'){
        $file=$_FILES['image']??[];if(($file['error']??1)!==UPLOAD_ERR_OK||($file['size']??0)>5000000)throw new MouseMissionError('invalid_image_upload',422);
        $meta=getimagesize($file['tmp_name']);$extensions=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp'];
        if(!$meta||!isset($extensions[$meta['mime']??''])||$meta[0]>6000||$meta[1]>6000)throw new MouseMissionError('unsupported_image',422);
        $directory=mm_artwork_directory(dirname(__DIR__,3));
        $filename=bin2hex(random_bytes(16)).'.'.$extensions[$meta['mime']];$relative='img/mouse-missions/uploads/'.$filename;
        if(!move_uploaded_file($file['tmp_name'],$directory.'/'.$filename))throw new RuntimeException('upload_failed');
        chmod($directory.'/'.$filename,0644);
        // Store content, never the supplied name or executable SVG/HTML.
        echo mm_json(['success'=>true,'image_path'=>$relative]);exit;
    }
    if(($_GET['mode']??'')==='simulate'){
        $db->exec('PRAGMA query_only=ON');$in=mm_http_input();
        echo mm_json(['success'=>true,'simulations'=>mm_simulate_level($db,is_array($in['config']??null)?$in['config']:[],(string)($in['background']??'Dark Forest'))]);exit;
    }
    $result=mm_save_level($db,$actor,mm_http_input());echo mm_json(['success'=>true,'result'=>$result]);
}catch(Throwable $e){mm_http_error($e);}
