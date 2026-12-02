<?php
declare(strict_types=1);
/** Disposable SQLite contract test for Owner Control Reward Chamber V1. */
require_once __DIR__ . '/api/lib/owner-reward-chamber-v1.php';

function check(bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } }
function copy_fixture(): string {
    // The test never opens its source database for writing. The caller supplies
    // an explicit local snapshot path, then this test copies it to a disposable file.
    $source = (string)getenv('NARRRFS_TEST_DB_SOURCE');
    check($source !== '' && is_file($source), 'test_db_source_missing');
    $target = tempnam(sys_get_temp_dir(), 'narrrfs-reward-chamber-');
    check($target !== false && copy($source, $target), 'fixture_copy_failed');
    return $target;
}

$fixture = copy_fixture();
try {
    $db = new SQLite3($fixture, SQLITE3_OPEN_READWRITE);
    $hasAudit = $db->querySingle("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='tbl_owner_reward_chamber_audit'") === 1;
    if (!$hasAudit) {
        $migration = file_get_contents(__DIR__ . '/db/migrations/20261202_owner_control_reward_chamber_v1.sql');
        check(is_string($migration) && $db->exec($migration), 'migration_failed');
    }
    $summary = orc_summary($db);
    check(count($summary['boxes']) >= 3, 'three_chambers_missing');
    $box = $summary['boxes'][0];
    $payload = [
        'box_id' => $box['box_id'], 'expected_version' => $box['version'], 'idempotency_key' => 'reward-chamber-test-box-0001',
        'box_name' => $box['box_name'], 'box_description' => $box['box_description'], 'price_dspoinc' => $box['price_dspoinc'],
        'is_active' => $box['is_active'], 'is_visible' => $box['is_visible'], 'sort_order' => $box['sort_order'],
        'cooldown_enabled' => $box['cooldown_enabled'], 'cooldown_type' => $box['cooldown_type'], 'cooldown_hours' => $box['cooldown_hours'],
        'reward_mode' => $box['reward_mode'], 'fallback_dspoinc_enabled' => $box['fallback_dspoinc_enabled'],
        'fallback_dspoinc_min' => $box['fallback_dspoinc_min'], 'fallback_dspoinc_max' => $box['fallback_dspoinc_max'],
        'item_pool_roll_chance' => $box['item_pool_roll_chance'], 'fallback_dspoinc_roll_chance' => $box['fallback_dspoinc_roll_chance'],
        'global_stock_limit' => $box['global_stock_limit'], 'max_opens_per_user' => $box['max_opens_per_user'],
        'start_at' => $box['start_at'], 'end_at' => $box['end_at'], 'disabled_reason_text' => $box['disabled_reason_text'],
        'visual_theme' => $box['visual_theme'], 'image_path' => $box['image_path'],
    ];
    $saved = orc_save_box($db, $payload, 'test-owner'); check(!$saved['replayed'], 'box_first_save_not_applied');
    $replayed = orc_save_box($db, $payload, 'test-owner'); check($replayed['replayed'], 'box_replay_not_returned');
    $stale = $payload; $stale['idempotency_key'] = 'reward-chamber-test-stale-0001';
    try { orc_save_box($db, $stale, 'test-owner'); throw new RuntimeException('stale_box_was_accepted'); } catch (OwnerRewardChamberException $e) { check($e->publicCode === 'version_conflict', 'wrong_stale_error'); }
    $changed = $payload; $changed['box_name'] .= ' changed';
    try { orc_save_box($db, $changed, 'test-owner'); throw new RuntimeException('changed_replay_was_accepted'); } catch (OwnerRewardChamberException $e) { check($e->publicCode === 'idempotency_key_reused', 'wrong_changed_replay_error'); }
    $rollback = $payload; $rollback['idempotency_key'] = 'reward-chamber-test-rollback-0001'; $rollback['expected_version'] = orc_revision($saved['box']); $rollback['fallback_dspoinc_enabled'] = 1; $rollback['fallback_dspoinc_min'] = 100; $rollback['fallback_dspoinc_max'] = 1;
    try { orc_save_box($db, $rollback, 'test-owner'); throw new RuntimeException('invalid_fallback_was_accepted'); } catch (OwnerRewardChamberException $e) { check($e->publicCode === 'invalid_fallback_range', 'wrong_rollback_error'); }
    check((orc_fetch($db, 'tbl_reward_boxes', 'box_id', (int)$box['box_id'])['box_name'] ?? '') === $box['box_name'], 'rollback_changed_box');
    $activeStore = current(array_filter($summary['references']['store_items'], static fn(array $r): bool => (int)$r['is_active'] === 1));
    check(is_array($activeStore), 'active_store_missing');
    $pool = orc_save_pool($db, ['pool_reward_id'=>0,'box_id'=>(int)$box['box_id'],'reward_type'=>'store_item','reward_title'=>'Disposable test reward','reward_description'=>'','store_item_id'=>(int)$activeStore['item_id'],'genetic_catalog_id'=>'','fixed_dspoinc_amount'=>'','dspoinc_min'=>'','dspoinc_max'=>'','weight'=>1,'is_active'=>1,'sort_order'=>999,'metadata_json'=>'','idempotency_key'=>'reward-chamber-test-pool-0001'], 'test-owner');
    check((int)$pool['pool_row']['pool_reward_id'] > 0, 'pool_row_not_created');
    $db->exec("INSERT INTO tbl_reward_claim_requests(box_id,user_id,claim_status,reward_title,reward_type,reward_reference_id,price_paid_dspoinc) VALUES (3,'reward-chamber-test-user','pending_review','Disposable premium','premium_claim',".(int)$activeStore['item_id'].",1)");
    $claimId = (int)$db->lastInsertRowID(); $claim = orc_fetch($db, 'tbl_reward_claim_requests', 'claim_request_id', $claimId);
    $review = orc_review_claim($db, ['claim_request_id'=>$claimId,'expected_version'=>orc_revision($claim),'decision'=>'approve','admin_note'=>'disposable','idempotency_key'=>'reward-chamber-test-claim-0001'], 'test-owner');
    check(($review['claim']['claim_status'] ?? '') === 'approved', 'premium_claim_not_approved');
    echo "PASS owner-control-reward-chamber-v1\n";
} finally { if (isset($db) && $db instanceof SQLite3) { $db->close(); } @unlink($fixture); }
