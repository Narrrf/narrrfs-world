<?php
declare(strict_types=1);
require_once __DIR__.'/holder-wallet-proof-v1.php';

/** Record only a fresh verified proof, atomically with an audit record. */
function holder_link_verified_wallet(PDO $db,array &$session,string $userId,string $wallet,string $message,string $signature,int $now): array
{
    if (!holder_proof_consume($session,$userId,$wallet,$message,$signature,$now)) throw new RuntimeException('wallet_proof_rejected');
    $db->exec('BEGIN IMMEDIATE');
    try {
        $query=$db->prepare('SELECT user_id,revision FROM tbl_holder_wallet_links_v1 WHERE wallet=?');$query->execute([$wallet]);$row=$query->fetch(PDO::FETCH_ASSOC);
        if ($row && !hash_equals((string)$row['user_id'],$userId)) throw new RuntimeException('wallet_already_linked');
        $action=$row?'reverified':'linked';
        if($row){$write=$db->prepare('UPDATE tbl_holder_wallet_links_v1 SET verified_at=?,revision=revision+1 WHERE wallet=? AND user_id=?');$write->execute([$now,$wallet,$userId]);}
        else {$write=$db->prepare("INSERT INTO tbl_holder_wallet_links_v1(wallet,user_id,verified_at,proof_method) VALUES(?,?,?,'message_ed25519')");$write->execute([$wallet,$userId,$now]);}
        if($write->rowCount()!==1)throw new RuntimeException('wallet_link_conflict');
        $audit=$db->prepare('INSERT INTO tbl_holder_wallet_link_audit_v1(user_id,wallet,action,created_at) VALUES(?,?,?,?)');$audit->execute([$userId,$wallet,$action,$now]);
        $db->exec('COMMIT');return ['action'=>$action];
    } catch (Throwable $e) { $db->exec('ROLLBACK');throw $e; }
}
