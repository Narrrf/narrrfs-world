<?php
declare(strict_types=1);

/**
 * Compute a proposal from complete, independently verified wallet observations.
 * This pure function cannot change Discord, link wallets, or mutate balances.
 * Every linked wallet must be proved and successfully scanned before a removal
 * can be proposed; a partial Helius response is never interpreted as zero NFTs.
 */
function holder_role_proposal(array $wallets, array $roles, array $exceptions, ?array $previous, int $now, int $graceSeconds, string $scanId): array
{
    if ($graceSeconds < 0 || $graceSeconds > 2592000) throw new InvalidArgumentException('invalid_grace');
    if (!preg_match('/\A[a-f0-9]{32}\z/D', $scanId)) throw new InvalidArgumentException('invalid_scan_id');
    $result=['state'=>'unknown','roles'=>[]];
    if (!$wallets) return $result;
    $counts=['genesis'=>0,'vip'=>0];$ids=[];
    foreach ($wallets as $wallet) {
        // A complete provider-reported scan is useful for review, but cannot
        // authorize a role proposal without verified collection evidence.
        if (!is_array($wallet) || empty($wallet['address']) || ($wallet['binding_verified'] ?? false)!==true || ($wallet['scan_complete'] ?? false)!==true || ($wallet['assurance'] ?? null)!=='verified' || !isset($wallet['counts']) || !is_array($wallet['counts'])) return $result;
        if (isset($ids[$wallet['address']])) return $result;
        $ids[$wallet['address']]=true;
        foreach (array_keys($counts) as $kind) {
            $count=$wallet['counts'][$kind]??null;
            if (!is_int($count) || $count<0) return $result;
            $counts[$kind]+=$count;
        }
    }
    // A changed wallet set restarts the grace period: old observations cannot
    // establish absence for a newly linked or removed wallet.
    $walletSet=array_keys($ids);
    sort($walletSet, SORT_STRING);
    $walletSetHash=hash('sha256',implode("\n",$walletSet));
    $result['state']='complete';
    foreach ($counts as $kind=>$count) {
        $hasRole=($roles[$kind]??false)===true;
        $exception=($exceptions[$kind]??false)===true;
        $last=$previous[$kind]??null;
        $continuousMissing=is_array($last) && ($last['missing']??false)===true && is_int($last['since']??null) && $last['since']<=$now && isset($last['wallet_set_hash']) && is_string($last['wallet_set_hash']) && hash_equals($walletSetHash,$last['wallet_set_hash']);
        $since=$count===0 ? ($continuousMissing ? $last['since'] : $now) : null;
        $action='none';
        if ($count>0 && !$hasRole) $action='propose_add';
        $independentScan=$continuousMissing && isset($last['scan_id']) && is_string($last['scan_id']) && !hash_equals($last['scan_id'],$scanId);
        if ($count===0 && $hasRole && !$exception && $independentScan && $now-$since >= $graceSeconds) $action='propose_remove';
        if ($exception) $action='exempt';
        $result['roles'][$kind]=['count'=>$count,'has_role'=>$hasRole,'missing'=>$count===0,'since'=>$since,'missing_since'=>$since,'wallet_set_hash'=>$walletSetHash,'scan_id'=>$scanId,'action'=>$action];
    }
    return $result;
}
