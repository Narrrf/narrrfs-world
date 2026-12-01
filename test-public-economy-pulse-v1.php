<?php
declare(strict_types=1);
require_once __DIR__ . '/api/lib/economy-pulse.php';

function pulse_assert(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
$path = tempnam(sys_get_temp_dir(), 'economy-pulse-');
if ($path === false) throw new RuntimeException('fixture unavailable');
try {
    $db = new SQLite3($path);
    $db->exec('CREATE TABLE tbl_users (discord_id TEXT, username TEXT)');
    $db->exec('CREATE TABLE tbl_user_scores (user_id TEXT, game TEXT, score INTEGER, timestamp TEXT, source TEXT)');
    $db->exec('CREATE TABLE tbl_mousefights (fight_id TEXT, status TEXT)');
    $db->exec('CREATE TABLE tbl_dspoinc_stakes (amount INTEGER, status TEXT)');
    $db->exec('CREATE TABLE tbl_christmas_advent_2026_claims (user_id TEXT, claimed_at TEXT)');
    $db->exec('CREATE TABLE tbl_reward_box_open_history (user_id TEXT, open_status TEXT, opened_at TEXT)');
    $db->exec('CREATE TABLE tbl_airdrop_batches (batch_id INTEGER, status TEXT, executed_at TEXT)');
    $db->exec('CREATE TABLE tbl_airdrop_recipients (batch_id INTEGER, discord_id TEXT, status TEXT)');
    $db->exec("INSERT INTO tbl_users VALUES ('1','One'),('2','Two'),('3','Three'),('4','Four')");
    $db->exec("INSERT INTO tbl_user_scores VALUES
        ('1','tetris',10,datetime('now'),'game_score'),
        ('1','snake',5,datetime('now'),'game_score'),
        ('2','reward_box',8,datetime('now'),'reward_grant'),
        ('2','store',-8,datetime('now'),'purchase'),
        ('3','store',-4,datetime('now'),'purchase'),
        ('4','cheese_race',99,datetime('now','-8 days'),'race_winner'),
        ('4','store',-99,datetime('now','-8 days'),'purchase')");
    $db->exec("INSERT INTO tbl_mousefights VALUES ('a','finished'),('b','finished'),('c','cancelled')");
    $db->exec("INSERT INTO tbl_dspoinc_stakes VALUES (1,'active'),(10,'completed')");
    $db->exec("INSERT INTO tbl_christmas_advent_2026_claims VALUES ('1',datetime('now')),('3',datetime('now')),('4',datetime('now','-8 days'))");
    $db->exec("INSERT INTO tbl_reward_box_open_history VALUES ('1','completed',datetime('now')),('2','completed',datetime('now')),('3','pending',datetime('now')),('4','completed',datetime('now','-8 days'))");
    $db->exec("INSERT INTO tbl_airdrop_batches VALUES (1,'executed',datetime('now')),(2,'executed',datetime('now','-8 days')),(3,'execute_failed',datetime('now'))");
    $db->exec("INSERT INTO tbl_airdrop_recipients VALUES (1,'1','sent'),(1,'2','sent'),(2,'3','sent'),(3,'4','sent')");
    $db->exec('PRAGMA query_only=ON');
    $before = (int)$db->querySingle('SELECT total_changes()');
    $data = narrrfs_public_economy_pulse($db);
    pulse_assert($data === [
        'total_supply' => 11,
        'average_balance' => 15,
        'funded_users' => 1,
        'community_players' => 4,
        'score_records' => 7,
        'completed_mousefights' => 2,
        'frozen_dspoinc' => 1,
        'staked_percent_bps' => 909,
        'reward_members_7d' => 3,
        'reward_events_7d' => 8,
        'lootbox_opens_7d' => 2,
        'lootbox_winners_7d' => 2,
        'airdrop_recipients_7d' => 2,
        'airdrop_members_7d' => 2,
        'airdrop_batches_7d' => 1,
    ], 'public aggregates preserve legacy supply semantics and expose only fixed ecosystem totals');
    pulse_assert((int)$db->querySingle('SELECT total_changes()') === $before, 'aggregate helper performs no writes');
    $plan = $db->query('EXPLAIN QUERY PLAN SELECT COALESCE(SUM(score), 0) FROM tbl_user_scores');
    pulse_assert($plan !== false, 'query plan is available on representative fixture');
    $db->close();
    $empty = new SQLite3(':memory:');
    $empty->exec('CREATE TABLE tbl_users (discord_id TEXT, username TEXT)');
    $empty->exec('CREATE TABLE tbl_user_scores (user_id TEXT, game TEXT, score INTEGER, timestamp TEXT, source TEXT)');
    $empty->exec('CREATE TABLE tbl_mousefights (fight_id TEXT, status TEXT)');
    $empty->exec('CREATE TABLE tbl_dspoinc_stakes (amount INTEGER, status TEXT)');
    $empty->exec('CREATE TABLE tbl_christmas_advent_2026_claims (user_id TEXT, claimed_at TEXT)');
    $empty->exec('CREATE TABLE tbl_reward_box_open_history (user_id TEXT, open_status TEXT, opened_at TEXT)');
    $empty->exec('CREATE TABLE tbl_airdrop_batches (batch_id INTEGER, status TEXT, executed_at TEXT)');
    $empty->exec('CREATE TABLE tbl_airdrop_recipients (batch_id INTEGER, discord_id TEXT, status TEXT)');
    $empty->exec('PRAGMA query_only=ON');
    $emptyPulse = narrrfs_public_economy_pulse($empty);
    pulse_assert($emptyPulse['total_supply'] === 0 && $emptyPulse['lootbox_opens_7d'] === 0 && $emptyPulse['airdrop_recipients_7d'] === 0, 'empty fixture returns zero public totals');
    $empty->close();
    $invalid = new SQLite3(':memory:');
    $invalid->enableExceptions(true);
    try { narrrfs_public_economy_pulse($invalid); throw new RuntimeException('missing table accepted'); }
    catch (Throwable $error) { pulse_assert($error->getMessage() !== 'missing table accepted', 'unavailable database result fails closed'); }
    $invalid->close();
    echo "PASS: public economy pulse V2\n";
} finally { if (isset($db) && $db instanceof SQLite3) $db->close(); if (is_file($path)) unlink($path); }
