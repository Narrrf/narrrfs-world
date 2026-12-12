<?php
declare(strict_types=1);
require_once __DIR__.'/holder-helius-v1.php';

/** Load the immutable mint cohort; missing/corrupt data must never grant roles. */
function genesis_cohort_role_map(?string $path=null): array
{
    $path ??= __DIR__.'/../config/genesis-first-1k-cohort.php';
    if (!is_file($path)) throw new RuntimeException('cohort_unavailable');
    $cohort = require $path;
    $tokens = is_array($cohort) ? ($cohort['tokens']??null) : null;
    if (!is_array($tokens) || count($tokens)!==997) throw new RuntimeException('cohort_unavailable');
    $ids=[];
    foreach ($tokens as $row) {
        $id=is_array($row)?($row['token_id']??null):null;
        if (!is_string($id) || !preg_match('/\A[1-9A-HJ-NP-Za-km-z]{32,44}\z/D',$id) || isset($ids[$id])) throw new RuntimeException('cohort_unavailable');
        $ids[$id]=true;
    }
    if (!hash_equals('d91388538059b4b638f63900a4fce191bba23429ef07d94d95e4d6f30c59135b',hash('sha256',implode("\n",array_keys($ids))))) throw new RuntimeException('cohort_unavailable');
    return $ids;
}

/** Read only durable Ed25519-proved wallet links for website role additions.
 * Legacy registered associations remain the local bot's explicit owner policy.
 * Shared, missing or oversized sets stay unknown. Never read submitted NFTs.
 */
function genesis_cohort_proved_wallets(SQLite3 $db, string $userId): ?array
{
    try {
        if (!$db->querySingle("SELECT 1 FROM sqlite_master WHERE type='table' AND name='tbl_holder_wallet_links_v1'")) return null;
        $q=$db->prepare("SELECT DISTINCT TRIM(wallet) AS wallet FROM tbl_holder_wallet_links_v1 WHERE user_id=:user AND proof_method='message_ed25519' AND verified_at>0 AND wallet IS NOT NULL AND TRIM(wallet)<>'' ORDER BY wallet LIMIT 6");
        $q->bindValue(':user',$userId,SQLITE3_TEXT);$result=$q->execute();$wallets=[];
        while ($row=$result->fetchArray(SQLITE3_ASSOC)) {
            $wallet=$row['wallet'];
            if (!preg_match('/\A[1-9A-HJ-NP-Za-km-z]{32,44}\z/D',$wallet)) return null;
            $shared=$db->prepare('SELECT 1 FROM tbl_holder_wallet_links_v1 WHERE TRIM(wallet)=:wallet AND user_id<>:user LIMIT 1');
            $shared->bindValue(':wallet',$wallet,SQLITE3_TEXT);$shared->bindValue(':user',$userId,SQLITE3_TEXT);
            if ($shared->execute()->fetchArray(SQLITE3_ASSOC)) return null;
            $wallets[]=$wallet;
        }
        return count($wallets)>0 && count($wallets)<=5 ? $wallets : null;
    } catch (Throwable $e) { return null; }
}

/** Reuse the current holder provider configuration without exposing credentials. */
function genesis_cohort_transport(): callable
{
    $key=getenv('HELIUS_API_KEY');
    if (!is_string($key) || $key==='') {
        $file=__DIR__.'/../config/helius-api-key.php';
        if (is_file($file)) { require $file; $key=$HELIUS_API_KEY??''; }
    }
    return holder_helius_transport(is_string($key)?$key:'');
}

/** Add cohort roles from complete fresh provider observations across all wallets.
 * DEVS FOR DECADES: browser snapshot rows are not authorization. Website wallet bindings require persisted proof; legacy registered links
 * are deliberately reserved for the separately approved bot. Provider assurance
 * remains labelled honestly. Unknown scans and changed bindings never imply zero.
 * Website verification only adds; audited/grace-period removals stay in the bot.
 * Transport and role calls are injected so tests cannot contact live services.
 */
function genesis_cohort_sync(SQLite3 $db, string $userId, ?array $wallets, callable $fetchPage, callable $changeRole): array
{
    $result=['attempted'=>false,'success'=>false,'first_1k_count'=>null,'post_1k_count'=>null,'roles'=>[],'errors'=>[],'source'=>'proved_wallets_fresh_provider','assurance'=>'provider_reported'];
    try {
        if (!preg_match('/\A[0-9]{17,20}\z/D',$userId) || $wallets===null || $wallets!==genesis_cohort_proved_wallets($db,$userId)) throw new RuntimeException('registered_wallets_unavailable');
        $map=genesis_cohort_role_map();$ids=[];$deadline=microtime(true)+30;
        $collections=['genesis'=>'AtJCkW4as31C7cF4zQbZdvTt488ejUuacgynZpohVmML','vip'=>'CUJH8MV68154vS8wTW15vAKxN6KazNpraFZ1FP8CVojg'];
        $bounded=static function($wallet,$page,$limit)use($fetchPage,$deadline){if(microtime(true)>$deadline)throw new RuntimeException('scan_unavailable');return $fetchPage($wallet,$page,$limit);};
        foreach ($wallets as $wallet) {
            $scan=holder_scan_wallet($wallet,$collections,$bounded,1000,10,true);
            if (!$scan['complete'] || !is_array($scan['genesis_ids']??null) || count($scan['genesis_ids'])!==$scan['counts']['genesis']) throw new RuntimeException('scan_unavailable');
            foreach ($scan['genesis_ids'] as $id) {
                if (!preg_match('/\A[1-9A-HJ-NP-Za-km-z]{32,44}\z/D',$id) || isset($ids[$id])) throw new RuntimeException('scan_unavailable');
                $ids[$id]=true;
            }
        }
        if ($wallets!==genesis_cohort_proved_wallets($db,$userId)) throw new RuntimeException('registered_wallets_changed');
        $first=count(array_intersect_key($ids,$map));$post=count($ids)-$first;
        $result['first_1k_count']=$first;$result['post_1k_count']=$post;
        foreach (['1580327799045230592'=>$first,'1581085815830741074'=>$post] as $role=>$count) {
            if ($count===0) continue;
            $result['attempted']=true;
            try {
                $response=$changeRole('add_role',$userId,(string)$role);
                if (!is_array($response) || ($response['success']??false)!==true) throw new RuntimeException('role_sync_unavailable');
                $result['roles'][]=['role_id'=>(string)$role,'action'=>'add_role','ok'=>true];
            } catch (Throwable $e) { $result['errors'][]='role_sync_unavailable'; }
        }
        $result['success']=empty($result['errors']);
    } catch (Throwable $e) { $result['errors'][]='cohort_sync_unavailable'; }
    return $result;
}
