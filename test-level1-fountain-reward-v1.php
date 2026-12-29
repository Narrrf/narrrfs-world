<?php
declare(strict_types=1);

// Persisted disposable fixture for Level 1 Welcome Fountain Reward (Option A)
// Verifies: < 2 Gold grants #62 · Gold, >= 2 Gold grants 50,000 DSPOINC, and replay is idempotent.

require_once __DIR__ . '/api/config/database.php';
require_once __DIR__ . '/api/user/claim-level1-fountain-reward.php';

$tmpDb = tempnam(sys_get_temp_dir(), 'narrrfs_fountain_') . '.sqlite';
try {
    $pdo = new PDO('sqlite:' . $tmpDb);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("
        CREATE TABLE tbl_riddle_completions (
            id INTEGER PRIMARY KEY AUTOINCREMENT, discord_id TEXT NOT NULL, discord_name TEXT,
            riddle_id TEXT NOT NULL, level_id TEXT NOT NULL, base_reward INTEGER NOT NULL,
            multiplier REAL NOT NULL, total_reward INTEGER NOT NULL, completed_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            session_id TEXT, metadata TEXT, UNIQUE(discord_id, riddle_id)
        );
        CREATE TABLE tbl_genetic_trait_catalog (
            catalog_id INTEGER PRIMARY KEY,
            trait_type TEXT NOT NULL,
            trait_value TEXT NOT NULL,
            display_title TEXT NOT NULL
        );
        INSERT INTO tbl_genetic_trait_catalog VALUES (62, 'Accessories', 'Gold', 'Gold');

        CREATE TABLE tbl_user_genetic_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id TEXT NOT NULL,
            catalog_id INTEGER NOT NULL,
            trait_type TEXT NOT NULL,
            trait_value TEXT NOT NULL,
            current_level INTEGER DEFAULT 1,
            upgrade_status TEXT DEFAULT 'idle',
            acquired_method TEXT,
            is_listed_for_sale INTEGER DEFAULT 0,
            created_at DATETIME,
            updated_at DATETIME,
            last_owner_user_id TEXT
        );

        CREATE TABLE tbl_genetic_item_history (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            genetic_item_id INTEGER,
            listing_id INTEGER,
            user_id TEXT NOT NULL,
            action_type TEXT NOT NULL,
            old_value_json TEXT,
            new_value_json TEXT,
            admin_user_id TEXT,
            created_at DATETIME
        );

        CREATE TABLE tbl_seasons (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            season_name TEXT NOT NULL,
            is_active INTEGER DEFAULT 0,
            start_date DATETIME
        );
        INSERT INTO tbl_seasons (season_name, is_active, start_date) VALUES ('Season 1', 1, '2026-01-01');

        CREATE TABLE tbl_user_scores (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id TEXT NOT NULL,
            score INTEGER NOT NULL,
            game TEXT NOT NULL,
            source TEXT NOT NULL,
            season TEXT,
            timestamp DATETIME
        );

        CREATE TABLE tbl_score_adjustments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id TEXT NOT NULL,
            admin_id TEXT NOT NULL,
            amount INTEGER NOT NULL,
            action TEXT NOT NULL,
            reason TEXT,
            timestamp DATETIME
        );
    ");

    // 1. User A with 0 Gold -> gets #62 · Gold
    $resA1 = execute_level1_fountain_claim($pdo, 'user_zero_gold', 'TesterA', 'sess_a');
    if ($resA1['already_claimed'] !== false || $resA1['reward_type'] !== 'genetic_item' || (int)$resA1['catalog_id'] !== 62) {
        throw new RuntimeException('Expected #62 Gold drop for 0-gold user');
    }
    $cntA = (int)$pdo->query("SELECT COUNT(*) FROM tbl_user_genetic_items WHERE user_id = 'user_zero_gold' AND catalog_id = 62")->fetchColumn();
    if ($cntA !== 1) {
        throw new RuntimeException('Expected 1 Gold item in tbl_user_genetic_items');
    }

    // 2. Replay by User A -> idempotent already_claimed, still 1 Gold and 0 DSPOINC
    $resA2 = execute_level1_fountain_claim($pdo, 'user_zero_gold', 'TesterA', 'sess_a');
    if ($resA2['already_claimed'] !== true) {
        throw new RuntimeException('Expected already_claimed=true on replay for User A');
    }
    $cntA2 = (int)$pdo->query("SELECT COUNT(*) FROM tbl_user_genetic_items WHERE user_id = 'user_zero_gold' AND catalog_id = 62")->fetchColumn();
    if ($cntA2 !== 1) {
        throw new RuntimeException('Replay created duplicate Gold item');
    }

    // 3. User B with 2 Gold -> gets 50,000 DSPOINC compensation
    $pdo->exec("
        INSERT INTO tbl_user_genetic_items (user_id, catalog_id, trait_type, trait_value) VALUES
        ('user_two_gold', 62, 'Accessories', 'Gold'),
        ('user_two_gold', 62, 'Accessories', 'Gold');
    ");
    $resB1 = execute_level1_fountain_claim($pdo, 'user_two_gold', 'TesterB', 'sess_b');
    if ($resB1['already_claimed'] !== false || $resB1['reward_type'] !== 'dspoinc' || (int)$resB1['dspoinc_awarded'] !== 50000) {
        throw new RuntimeException('Expected 50,000 DSPOINC compensation for 2-gold user');
    }
    $sumB = (int)$pdo->query("SELECT COALESCE(SUM(score), 0) FROM tbl_user_scores WHERE user_id = 'user_two_gold'")->fetchColumn();
    if ($sumB !== 50000) {
        throw new RuntimeException("Expected 50000 DSPOINC in tbl_user_scores, got {$sumB}");
    }

    // 4. Replay by User B -> idempotent already_claimed, DSPOINC stays 50,000
    $resB2 = execute_level1_fountain_claim($pdo, 'user_two_gold', 'TesterB', 'sess_b');
    if ($resB2['already_claimed'] !== true) {
        throw new RuntimeException('Expected already_claimed=true on replay for User B');
    }
    $sumB2 = (int)$pdo->query("SELECT COALESCE(SUM(score), 0) FROM tbl_user_scores WHERE user_id = 'user_two_gold'")->fetchColumn();
    if ($sumB2 !== 50000) {
        throw new RuntimeException("Replay doubled DSPOINC to {$sumB2}");
    }

    // Historical copies of the same exact trait also count toward the two-copy cap.
    $pdo->exec("INSERT INTO tbl_user_genetic_items (user_id,catalog_id,trait_type,trait_value) VALUES ('legacy_gold',999,'Accessories','Gold'),('legacy_gold',62,'Accessories','Gold')");
    $legacy = execute_level1_fountain_claim($pdo, 'legacy_gold');
    if ($legacy['reward_type'] !== 'dspoinc' || (int)$legacy['gold_count_before'] !== 2) throw new RuntimeException('Exact-trait copies were not counted');

    // A missing active season must not credit compensation or create a receipt.
    $pdo->exec("INSERT INTO tbl_user_genetic_items (user_id,catalog_id,trait_type,trait_value) VALUES ('missing_season',62,'Accessories','Gold'),('missing_season',62,'Accessories','Gold')");
    $pdo->exec('UPDATE tbl_seasons SET is_active=0');
    $failed = false;
    try { execute_level1_fountain_claim($pdo, 'missing_season'); } catch (Throwable $e) { $failed = true; }
    if (!$failed || (int)$pdo->query("SELECT COUNT(*) FROM tbl_user_scores WHERE user_id='missing_season'")->fetchColumn() !== 0 || (int)$pdo->query("SELECT COUNT(*) FROM tbl_riddle_completions WHERE discord_id='missing_season'")->fetchColumn() !== 0) throw new RuntimeException('Missing season did not fail closed');
    $pdo->exec('UPDATE tbl_seasons SET is_active=1');

    // A reverse proxy must never activate the local identity fallback.
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $_SERVER['HTTP_HOST'] = 'localhost.attacker.example';
    $_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.1';
    if (fountain_is_local_loopback()) throw new RuntimeException('Proxied localhost spoof accepted');

    // Missing audit storage must roll back both the reward and receipt.
    $pdo->exec("INSERT INTO tbl_user_genetic_items (user_id,catalog_id,trait_type,trait_value) VALUES ('rollback_score',62,'Accessories','Gold'),('rollback_score',62,'Accessories','Gold')");
    $pdo->exec('DROP TABLE tbl_score_adjustments');
    $failed = false;
    try { execute_level1_fountain_claim($pdo, 'rollback_score'); } catch (Throwable $e) { $failed = true; }
    if (!$failed || (int)$pdo->query("SELECT COUNT(*) FROM tbl_user_scores WHERE user_id='rollback_score'")->fetchColumn() !== 0 || (int)$pdo->query("SELECT COUNT(*) FROM tbl_riddle_completions WHERE discord_id='rollback_score'")->fetchColumn() !== 0) {
        throw new RuntimeException('Missing score audit did not roll back the reward');
    }
    $pdo->exec('DROP TABLE tbl_genetic_item_history');
    $failed = false;
    try { execute_level1_fountain_claim($pdo, 'rollback_genetic'); } catch (Throwable $e) { $failed = true; }
    if (!$failed || (int)$pdo->query("SELECT COUNT(*) FROM tbl_user_genetic_items WHERE user_id='rollback_genetic'")->fetchColumn() !== 0 || (int)$pdo->query("SELECT COUNT(*) FROM tbl_riddle_completions WHERE discord_id='rollback_genetic'")->fetchColumn() !== 0) {
        throw new RuntimeException('Missing genetic history did not roll back the reward');
    }

    echo "PASS: Level 1 Welcome Fountain Reward V1 (0-gold #62 drop, 2-gold 50k DSPOINC compensation, BEGIN IMMEDIATE idempotent replay)\n";
} finally {
    if (file_exists($tmpDb)) {
        @unlink($tmpDb);
    }
}
