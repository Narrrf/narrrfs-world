<?php
declare(strict_types=1);
require_once __DIR__ . '/holder-wallet-proof-v1.php';

/** Fixed provider destination; transport errors never expose credentials. */
function freezer_ownership_rpc(): callable
{
    $key = getenv('HELIUS_API_KEY') ?: ($_ENV['HELIUS_API_KEY'] ?? $_SERVER['HELIUS_API_KEY'] ?? '');
    if (!$key && is_file(__DIR__ . '/../config/helius-api-key.php')) {
        require __DIR__ . '/../config/helius-api-key.php';
        $key = $HELIUS_API_KEY ?? '';
    }
    if (!is_string($key) || !preg_match('/\A[A-Za-z0-9_-]{1,256}\z/D', $key) || $key === 'YOUR_HELIUS_API_KEY_HERE' || !function_exists('curl_init')) {
        throw new RuntimeException('ownership_provider_unavailable');
    }
    return static function (string $method, array $params) use ($key) {
        $id = 'freezer-owner-v1';
        $ch = curl_init('https://mainnet.helius-rpc.com/?api-key=' . rawurlencode($key));
        curl_setopt_array($ch, [CURLOPT_POST=>true, CURLOPT_HTTPHEADER=>['Content-Type: application/json'], CURLOPT_POSTFIELDS=>json_encode(['jsonrpc'=>'2.0','id'=>$id,'method'=>$method,'params'=>$params], JSON_THROW_ON_ERROR), CURLOPT_RETURNTRANSFER=>true, CURLOPT_FOLLOWLOCATION=>false, CURLOPT_CONNECTTIMEOUT=>4, CURLOPT_TIMEOUT=>10, CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2]);
        $raw = curl_exec($ch); $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($http !== 200 || !is_string($raw) || strlen($raw) > 2000000) throw new RuntimeException('ownership_provider_unavailable');
        $json = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        if (($json['jsonrpc'] ?? null) !== '2.0' || ($json['id'] ?? null) !== $id || isset($json['error']) || !array_key_exists('result', $json)) throw new RuntimeException('ownership_provider_unavailable');
        return $json['result'];
    };
}

/** Read finalized on-chain ownership. Unsupported/burned/malformed assets stay unknown.
 * Core AssetV1: discriminator byte 1 followed by its 32-byte owner, per mpl-core.
 * Token Metadata: require a one-unit, zero-decimal mint and inspect token accounts.
 * RPC runs before acquiring the database write lock, never while holding it.
 */
function freezer_observe_ownership(string $wallet, string $mint, callable $rpc): array
{
    $started = hrtime(true);
    try {
        $walletBytes = holder_proof_decode_base58($wallet);
        $mintBytes = holder_proof_decode_base58($mint);
        if (strlen($walletBytes ?? '') !== 32 || strlen($mintBytes ?? '') !== 32) throw new RuntimeException('invalid_identity');
        $slot = $rpc('getSlot', [['commitment'=>'finalized']]);
        if (!is_int($slot) || $slot <= 0) throw new RuntimeException('invalid_slot');
        $options = ['encoding'=>'base64','commitment'=>'finalized','minContextSlot'=>$slot];
        $result = $rpc('getAccountInfo', [$mint, $options]);
        $context = $result['context']['slot'] ?? null;
        $account = $result['value'] ?? null;
        if (!is_int($context) || $context < $slot || !is_array($account) || ($account['executable'] ?? true) !== false) throw new RuntimeException('invalid_account');
        $data = $account['data'] ?? null;
        if (!is_array($data) || count($data) !== 2 || $data[1] !== 'base64' || !is_string($data[0])) throw new RuntimeException('invalid_data');
        $bytes = base64_decode($data[0], true);
        if (!is_string($bytes)) throw new RuntimeException('invalid_base64');
        $program = $account['owner'] ?? '';
        if ($program === 'CoREENxT6tW1HoK8ypY1SxRMZTcVPm7R94rH4PZNhX7d') {
            // Minimum AssetV1 includes owner, update authority, name and URI lengths.
            if (strlen($bytes) < 42 || ord($bytes[0]) !== 1) throw new RuntimeException('unsupported_core_account');
            $owned = hash_equals($walletBytes, substr($bytes, 1, 32));
            $source = 'mpl_core_finalized';
        } elseif (in_array($program, ['TokenkegQfeZyiNwAJbNbGKPFXCWuBvf9Ss623VQ5DA','TokenzQdBNbLqP5VEhdkAS6EPFLC1PHnBqCXEpPxuEb'], true)) {
            // SPL Mint base layout: supply u64 at 36, decimals at 44, initialized at 45.
            if (strlen($bytes) < 82 || substr($bytes, 36, 8) !== "\x01\0\0\0\0\0\0\0" || ord($bytes[44]) !== 0 || ord($bytes[45]) !== 1) throw new RuntimeException('unsupported_mint');
            $minimumTokenSlot = $context;
            $accounts = $rpc('getTokenAccountsByOwner', [$wallet, ['mint'=>$mint], ['encoding'=>'jsonParsed','commitment'=>'finalized','minContextSlot'=>$context]]);
            $context = $accounts['context']['slot'] ?? null;
            if (!is_int($context) || $context < $minimumTokenSlot || !is_array($accounts['value'] ?? null) || !array_is_list($accounts['value']) || count($accounts['value']) > 100) throw new RuntimeException('invalid_token_accounts');
            $owned = false;
            foreach ($accounts['value'] as $entry) {
                $info = $entry['account']['data']['parsed']['info'] ?? [];
                $amount = $info['tokenAmount'] ?? [];
                if (($entry['account']['owner'] ?? '') !== $program || ($info['mint'] ?? '') !== $mint || ($info['owner'] ?? '') !== $wallet || ($amount['decimals'] ?? null) !== 0 || !in_array($amount['amount'] ?? null, ['0','1'], true)) throw new RuntimeException('invalid_token_account');
                $owned = $owned || $amount['amount'] === '1';
            }
            $source = 'spl_finalized';
        } else { throw new RuntimeException('unsupported_asset'); }
        // A slow response is uncertainty, not permission to forfeit or credit.
        if (hrtime(true) - $started > 20000000000) throw new RuntimeException('stale_observation');
        return ['state'=>$owned ? 'owned' : 'moved', 'wallet'=>$wallet, 'mint'=>$mint, 'slot'=>$context, 'source'=>$source, 'observed_ns'=>hrtime(true)];
    } catch (Throwable $e) {
        error_log('Genesis Freezer ownership observation unavailable: ' . get_class($e));
        return ['state'=>'unknown'];
    }
}

/** In-lock identity/version check shared by payout and forfeiture paths. */
function freezer_assert_observation(array $before, array $current, array $proof): void
{
    if (!in_array($proof['state'] ?? '', ['owned','moved'], true) || !is_int($proof['observed_ns'] ?? null) || hrtime(true) - $proof['observed_ns'] > 5000000000 || hrtime(true) < $proof['observed_ns']) throw new RuntimeException('ownership_observation_expired');
    foreach (['id','user_id','wallet','token_id','collection','status','last_claimed_at','frozen_at'] as $key) {
        if ((string)($before[$key] ?? '') !== (string)($current[$key] ?? '')) throw new RuntimeException('stake_changed_retry');
    }
    if (($current['status'] ?? '') !== 'active' || ($proof['wallet'] ?? '') !== $current['wallet'] || ($proof['mint'] ?? '') !== $current['token_id']) throw new RuntimeException('stake_changed_retry');
}

/** Caller holds BEGIN IMMEDIATE. Closure and immutable receipt commit together. */
function freezer_close_moved_stake(PDO $pdo, array $stake, array $proof): void
{
    if (!narrrfs_sqlite_in_transaction($pdo)) throw new LogicException('freezer_lock_required');
    freezer_assert_observation($stake, $stake, $proof);
    if ($proof['state'] !== 'moved') throw new LogicException('confirmed_move_required');
    $update = $pdo->prepare("UPDATE tbl_genesis_nft_stakes SET status='closed_owner_changed', ownership_check_status='ownership_lost', ownership_checked_at=CURRENT_TIMESTAMP, updated_at=CURRENT_TIMESTAMP WHERE id=? AND user_id=? AND wallet=? AND token_id=? AND collection=? AND status='active' AND COALESCE(last_claimed_at,'')=?");
    $update->execute([$stake['id'],$stake['user_id'],$stake['wallet'],$stake['token_id'],$stake['collection'],(string)($stake['last_claimed_at'] ?? '')]);
    if ($update->rowCount() !== 1) throw new RuntimeException('stake_changed_retry');
    $receipt = $pdo->prepare('INSERT INTO tbl_genesis_freezer_closures_v1 (stake_id,user_id,wallet,token_id,unpaid_since,evidence_slot,evidence_source) VALUES (?,?,?,?,?,?,?)');
    $receipt->execute([$stake['id'],$stake['user_id'],$stake['wallet'],$stake['token_id'],$stake['last_claimed_at'] ?: $stake['frozen_at'],$proof['slot'],$proof['source']]);
}
