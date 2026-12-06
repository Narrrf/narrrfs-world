<?php
declare(strict_types=1);
require_once __DIR__.'/holder-scan-v1.php';

/** Scan one previously proved link; do not hold a DB write lock over HTTP. */
function holder_sync_one(PDO $db,string $userId,string $wallet,array $collections,callable $transport,int $now,bool $reportOnly=false): array
{
    $q=$db->prepare('SELECT revision FROM tbl_holder_wallet_links_v1 WHERE user_id=? AND wallet=?');$q->execute([$userId,$wallet]);$link=$q->fetch(PDO::FETCH_ASSOC);
    if (!$link) throw new RuntimeException('wallet_link_not_found');
    $revision=(int)$link['revision'];$scan=holder_scan_wallet($wallet,$collections,$transport,100,100,$reportOnly);$id=bin2hex(random_bytes(16));
    $db->exec('BEGIN IMMEDIATE');
    try {
        $q->execute([$userId,$wallet]);$current=$q->fetch(PDO::FETCH_ASSOC);
        if(!$current || (int)$current['revision']!==$revision)throw new RuntimeException('wallet_link_changed');
        $values=$scan['complete']?$scan['counts']:['genesis'=>null,'vip'=>null];$state=$scan['complete']?'complete':'unknown';
        $assurance=$scan['complete']?$scan['assurance']:'unknown';
        $insert=$db->prepare('INSERT INTO tbl_holder_wallet_scans_v1(scan_id,user_id,wallet,link_revision,observed_at,state,assurance,genesis_count,vip_count) VALUES(?,?,?,?,?,?,?,?,?)');
        $insert->execute([$id,$userId,$wallet,$revision,$now,$state,$assurance,$values['genesis'],$values['vip']]);
        $db->exec('COMMIT');return ['scan_id'=>$id,'state'=>$state,'assurance'=>$assurance,'counts'=>$scan['complete']?$values:null];
    }catch(Throwable $e){$db->exec('ROLLBACK');throw $e;}
}

/** Owner-safe bounded status; raw signatures and provider credentials never leave. */
function holder_sync_status(PDO $db,string $userId): array
{
    $q=$db->prepare('SELECT l.wallet,l.verified_at,l.revision,s.scan_id,s.observed_at,s.state,s.assurance,s.genesis_count,s.vip_count FROM tbl_holder_wallet_links_v1 l LEFT JOIN tbl_holder_wallet_scans_v1 s ON s.scan_id=(SELECT s2.scan_id FROM tbl_holder_wallet_scans_v1 s2 WHERE s2.user_id=l.user_id AND s2.wallet=l.wallet AND s2.link_revision=l.revision ORDER BY s2.observed_at DESC,s2.rowid DESC LIMIT 1) WHERE l.user_id=? ORDER BY l.wallet LIMIT 50');
    $q->execute([$userId]);return $q->fetchAll(PDO::FETCH_ASSOC);
}
