<?php
declare(strict_types=1);

/** Local XAMPP serves public/ explicitly; Docker flattens it into the web root.
 * Production upload must resolve through the reviewed persistent symlink. There
 * is deliberately no writable ephemeral fallback when persistence is missing.
 */
function mm_artwork_directory(string $appRoot): string {
    if(PHP_OS_FAMILY==='Windows'){
        $directory=$appRoot.'/public/img/mouse-missions/uploads';
        if(!is_dir($directory)&&!mkdir($directory,0755,true))throw new RuntimeException('artwork_directory_unavailable');
        return $directory;
    }
    $link=$appRoot.'/img/mouse-missions';$persistent=realpath('/data/img/mouse-missions');
    if(!is_link($link)||$persistent!=='/data/img/mouse-missions'||realpath($link)!==$persistent)throw new RuntimeException('artwork_persistence_unavailable');
    $directory=realpath($link.'/uploads');
    if($directory===false||$directory!==$persistent.'/uploads'||!is_writable($directory))throw new RuntimeException('artwork_persistence_unavailable');
    return $directory;
}
