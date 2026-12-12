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

/** Prefer durable proved links; use the owner's verified-profile fallback only
 * when the proof table is absent or has no rows for this user. This fallback is
 * a registered association, not cryptographic proof. Shared wallets in either
 * source, malformed links and oversized sets stay unknown. Fresh provider
 * holdings are still required before either cohort role can be added.
 */
function genesis_cohort_proved_wallets(SQLite3 $db, string $userId, ?string &$bindingSource=null): ?array
{
    $bindingSource=null;
    try {
        $hasLinks=(bool)$db->querySingle("SELECT 1 FROM sqlite_master WHERE type='table' AND name='tbl_holder_wallet_links_v1'");
        $hasOwnership=(bool)$db->querySingle("SELECT 1 FROM sqlite_master WHERE type='table' AND name='tbl_nft_ownership'");
        $hasUserLinks=false;
        if ($hasLinks) {
            $exists=$db->prepare('SELECT 1 FROM tbl_holder_wallet_links_v1 WHERE user_id=:user LIMIT 1');
            $exists->bindValue(':user',$userId,SQLITE3_TEXT);
            $hasUserLinks=(bool)$exists->execute()->fetchArray(SQLITE3_ASSOC);
        }
        if ($hasUserLinks) {
            $sql="SELECT DISTINCT TRIM(wallet) AS wallet FROM tbl_holder_wallet_links_v1 WHERE user_id=:user AND proof_method='message_ed25519' AND verified_at>0 AND wallet IS NOT NULL AND TRIM(wallet)<>'' ORDER BY wallet LIMIT 6";
            $source='proved_wallets';
        } elseif ($hasOwnership) {
            $sql="SELECT DISTINCT TRIM(wallet) AS wallet FROM tbl_nft_ownership WHERE user_id=:user AND LOWER(collection)='genesis' AND is_verified=1 AND wallet IS NOT NULL AND TRIM(wallet)<>'' ORDER BY wallet LIMIT 6";
            $source='verified_nft_ownership';
        } else { return null; }
        $q=$db->prepare($sql);$q->bindValue(':user',$userId,SQLITE3_TEXT);$result=$q->execute();$wallets=[];
        $sharedQueries=[];
        if ($hasLinks) $sharedQueries[]='SELECT 1 FROM tbl_holder_wallet_links_v1 WHERE TRIM(wallet)=:wallet AND user_id<>:user LIMIT 1';
        if ($hasOwnership) $sharedQueries[]="SELECT 1 FROM tbl_nft_ownership WHERE TRIM(wallet)=:wallet AND user_id<>:user AND LOWER(collection)='genesis' AND is_verified=1 LIMIT 1";
        while ($row=$result->fetchArray(SQLITE3_ASSOC)) {
            $wallet=$row['wallet'];
            if (!preg_match('/\A[1-9A-HJ-NP-Za-km-z]{32,44}\z/D',$wallet)) return null;
            foreach ($sharedQueries as $sharedSql) {
                $shared=$db->prepare($sharedSql);
                $shared->bindValue(':wallet',$wallet,SQLITE3_TEXT);$shared->bindValue(':user',$userId,SQLITE3_TEXT);
                if ($shared->execute()->fetchArray(SQLITE3_ASSOC)) return null;
            }
            $wallets[]=$wallet;
        }
        if (count($wallets)===0 || count($wallets)>5) return null;
        $bindingSource=$source;
        return $wallets;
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
 * DEVS FOR DECADES: browser NFT counts never authorize roles. The owner explicitly
 * accepted verified-profile wallet associations when proved links are absent;
 * report their source honestly and always obtain fresh provider holdings. Unknown scans and changed bindings never imply zero.
 * Website verification only adds; audited/grace-period removals stay in the bot.
 * Transport and role calls are injected so tests cannot contact live services.
 */
function genesis_cohort_sync(SQLite3 $db, string $userId, ?array $wallets, callable $fetchPage, callable $changeRole): array
{
    $result=['attempted'=>false,'success'=>false,'first_1k_count'=>null,'post_1k_count'=>null,'roles'=>[],'errors'=>[],'source'=>'fresh_provider','binding_source'=>null,'assurance'=>'provider_reported'];
    try {
        $currentWallets=genesis_cohort_proved_wallets($db,$userId,$bindingSource);
        if (!preg_match('/\A[0-9]{17,20}\z/D',$userId) || $wallets===null || $wallets!==$currentWallets) throw new RuntimeException('registered_wallets_unavailable');
        $result['binding_source']=$bindingSource;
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
        if ($wallets!==genesis_cohort_proved_wallets($db,$userId,$latestSource) || $bindingSource!==$latestSource) throw new RuntimeException('registered_wallets_changed');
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
