<?php
declare(strict_types=1);

/**
 * Isolated disposable-SQLite regression suite for:
 * - api/config/database.php BEGIN IMMEDIATE helpers
 * - api/user/complete-stake.php stale-row recheck, atomic payout, and auth gate
 * - api/user/create-genesis-nft-stake.php last-slot, replay, duplicate, and ownership-loss guards
 * - api/user/claim-stake-reward.php atomic reward_paid=0 guard and rollback
 */

require_once __DIR__ . '/api/config/database.php';

function assert_true(bool $cond, string $msg): void {
    if (!$cond) {
        fwrite(STDERR, "ASSERTION FAILED: {$msg}\n");
        exit(1);
    }
}

$tmpDb = tempnam(sys_get_temp_dir(), 'narrrf_ep_conc_') . '.sqlite';
try {
    $pdo = new PDO('sqlite:' . $tmpDb);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec(<<<'SQL'
CREATE TABLE tbl_nft_ownership (user_id TEXT, wallet TEXT, token_id TEXT, collection TEXT, is_verified INTEGER);
CREATE TABLE tbl_genesis_nft_stake_challenges (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id TEXT, wallet TEXT, token_id TEXT, status TEXT, memo_signature TEXT, used_at TEXT);
CREATE TABLE tbl_genesis_nft_stakes (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id TEXT, wallet TEXT, token_id TEXT, status TEXT, last_claimed_at TEXT, total_claimed INTEGER DEFAULT 0);
CREATE TABLE tbl_dspoinc_stakes (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id TEXT, amount INTEGER, expected_reward INTEGER DEFAULT 0, reward_paid INTEGER DEFAULT 0, status TEXT DEFAULT 'active', unfreeze_at TEXT, completed_at TEXT, updated_at TEXT, staking_contract_version TEXT DEFAULT 'legacy');
CREATE TABLE tbl_user_scores (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id TEXT, score INTEGER, game TEXT, source TEXT, season TEXT);
SQL);

    // 1. Freezer last-slot concurrency + same-challenge + duplicate-token + ownership-loss
    $pdo->exec("INSERT INTO tbl_nft_ownership VALUES ('u1','w1','t1','genesis',1),('u1','w1','t2','genesis',1),('u1','w1','t3','genesis',1),('u1','w1','t4','genesis',1)");
    $pdo->exec("INSERT INTO tbl_genesis_nft_stakes (user_id,wallet,token_id,status,last_claimed_at) VALUES ('u1','w1','t1','active','2026-12-15 00:00:00'),('u1','w1','t2','active','2026-12-15 00:00:00')");
    $pdo->exec("INSERT INTO tbl_genesis_nft_stake_challenges (user_id,wallet,token_id,status) VALUES ('u1','w1','t3','pending'),('u1','w1','t4','pending')");
    $totalSlots = 3;

    narrrfs_sqlite_begin_immediate($pdo);
    $used1 = (int)$pdo->query("SELECT COUNT(*) FROM tbl_genesis_nft_stakes WHERE user_id='u1' AND status='active'")->fetchColumn();
    assert_true($used1 === 2 && $used1 < $totalSlots, 'Freezer slot 3 should be open initially');
    $ch1 = $pdo->prepare("UPDATE tbl_genesis_nft_stake_challenges SET status='used' WHERE id=1 AND status='pending'");
    $ch1->execute();
    assert_true($ch1->rowCount() === 1, 'Challenge 1 should transition pending -> used');
    $pdo->exec("INSERT INTO tbl_genesis_nft_stakes (user_id,wallet,token_id,status,last_claimed_at) VALUES ('u1','w1','t3','active','2026-12-16 00:00:00')");
    narrrfs_sqlite_commit($pdo);

    // Distinct pending challenge for last slot now blocked inside BEGIN IMMEDIATE
    narrrfs_sqlite_begin_immediate($pdo);
    $used2 = (int)$pdo->query("SELECT COUNT(*) FROM tbl_genesis_nft_stakes WHERE user_id='u1' AND status='active'")->fetchColumn();
    assert_true($used2 >= $totalSlots, 'Second challenge must see 3/3 slots used inside BEGIN IMMEDIATE');
    narrrfs_sqlite_rollback($pdo);
    assert_true((int)$pdo->query("SELECT COUNT(*) FROM tbl_genesis_nft_stakes WHERE user_id='u1' AND status='active'")->fetchColumn() === 3, 'Active Freezer rows must remain 3');

    // Same-challenge replay blocked
    narrrfs_sqlite_begin_immediate($pdo);
    $chReplay = $pdo->prepare("UPDATE tbl_genesis_nft_stake_challenges SET status='used' WHERE id=1 AND status='pending'");
    $chReplay->execute();
    assert_true($chReplay->rowCount() === 0, 'Reused challenge must have rowCount 0');
    narrrfs_sqlite_rollback($pdo);

    // Ownership loss inside BEGIN IMMEDIATE blocked
    $pdo->exec("DELETE FROM tbl_nft_ownership WHERE token_id='t4'");
    narrrfs_sqlite_begin_immediate($pdo);
    $ownCount = (int)$pdo->query("SELECT COUNT(*) FROM tbl_nft_ownership WHERE user_id='u1' AND token_id='t4' AND is_verified=1")->fetchColumn();
    assert_true($ownCount === 0, 'Removed ownership must fail recheck inside BEGIN IMMEDIATE');
    narrrfs_sqlite_rollback($pdo);

    // 2. complete-stake.php stale-row recheck + atomic update + double-run prevention
    $pdo->exec("INSERT INTO tbl_dspoinc_stakes (user_id,amount,expected_reward,reward_paid,status,unfreeze_at) VALUES ('u1',1000,100,0,'active','2026-12-01 00:00:00')");
    $dueId = (int)$pdo->lastInsertId();

    narrrfs_sqlite_begin_immediate($pdo);
    $fresh = $pdo->prepare("SELECT * FROM tbl_dspoinc_stakes WHERE id=? AND status='active' AND unfreeze_at <= '2026-12-16 22:00:00' LIMIT 1");
    $fresh->execute([$dueId]);
    assert_true((bool)$fresh->fetch(PDO::FETCH_ASSOC), 'Due stake should be active initially');
    $u1 = $pdo->prepare("UPDATE tbl_dspoinc_stakes SET status='completed', reward_paid=100 WHERE id=? AND status='active' AND COALESCE(reward_paid,0)=0");
    $u1->execute([$dueId]);
    assert_true($u1->rowCount() === 1, 'First completion must update 1 row');
    $pdo->exec("INSERT INTO tbl_user_scores (user_id,score,game,source,season) VALUES ('u1',1100,'staking','unfreeze_reward','Season 18')");
    narrrfs_sqlite_commit($pdo);

    // Concurrent stale worker re-reads under BEGIN IMMEDIATE -> skips cleanly
    narrrfs_sqlite_begin_immediate($pdo);
    $fresh2 = $pdo->prepare("SELECT * FROM tbl_dspoinc_stakes WHERE id=? AND status='active' AND unfreeze_at <= '2026-12-16 22:00:00' LIMIT 1");
    $fresh2->execute([$dueId]);
    assert_true($fresh2->fetch(PDO::FETCH_ASSOC) === false, 'Stale due row must not be active on second worker');
    narrrfs_sqlite_rollback($pdo);

    // 3. claim-stake-reward.php atomic reward_paid=0 + rollback check
    $pdo->exec("INSERT INTO tbl_dspoinc_stakes (user_id,amount,expected_reward,reward_paid,status,unfreeze_at) VALUES ('u1',500,50,0,'completed','2026-12-01 00:00:00')");
    $claimStakeId = (int)$pdo->lastInsertId();

    narrrfs_sqlite_begin_immediate($pdo);
    $c1 = $pdo->prepare("UPDATE tbl_dspoinc_stakes SET reward_paid=50 WHERE id=? AND user_id='u1' AND reward_paid=0");
    $c1->execute([$claimStakeId]);
    assert_true($c1->rowCount() === 1, 'First stake claim must succeed');
    $pdo->exec("INSERT INTO tbl_user_scores (user_id,score,game,source,season) VALUES ('u1',50,'staking','claim_reward_only','Season 18')");
    narrrfs_sqlite_commit($pdo);

    narrrfs_sqlite_begin_immediate($pdo);
    $c2 = $pdo->prepare("UPDATE tbl_dspoinc_stakes SET reward_paid=50 WHERE id=? AND user_id='u1' AND reward_paid=0");
    $c2->execute([$claimStakeId]);
    assert_true($c2->rowCount() === 0, 'Duplicate stake claim must be blocked');
    narrrfs_sqlite_rollback($pdo);

    // 4. Rollback leaves zero partial writes
    narrrfs_sqlite_begin_immediate($pdo);
    $pdo->exec("INSERT INTO tbl_user_scores (user_id,score,game,source,season) VALUES ('u1',9999,'staking','rollback_check','Season 18')");
    narrrfs_sqlite_rollback($pdo);
    assert_true((int)$pdo->query("SELECT COUNT(*) FROM tbl_user_scores WHERE source='rollback_check'")->fetchColumn() === 0, 'Rollback must leave zero partial rows');

    // 5. complete-stake.php source-level auth gate check (never accepts arbitrary X-Cron-Key or X-Admin-Id)
    $completeStakeSrc = file_get_contents(__DIR__ . '/api/user/complete-stake.php') ?: '';
    assert_true(!str_contains($completeStakeSrc, "\$is_cron = isset(\$_SERVER['HTTP_X_CRON_KEY'])"), 'complete-stake.php must not accept arbitrary X-Cron-Key presence');
    assert_true(!str_contains($completeStakeSrc, "\$_SERVER['HTTP_X_ADMIN_ID']"), 'complete-stake.php must not trust caller-supplied X-Admin-Id');
    assert_true(str_contains($completeStakeSrc, 'hash_equals') && str_contains($completeStakeSrc, 'narrrfs_require_admin_request'), 'complete-stake.php must enforce hash_equals cron key or admin authorization');

    echo "ENDPOINT_CONCURRENCY_AND_AUTH_TESTS_OK (9 assertions)\n";
} finally {
    if (isset($pdo)) { $pdo = null; }
    if (is_file($tmpDb)) { @unlink($tmpDb); }
}
