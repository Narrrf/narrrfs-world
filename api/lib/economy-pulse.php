<?php
declare(strict_types=1);

/**
 * Returns fixed, public ecosystem aggregates using the legacy holder semantics.
 *
 * This helper is deliberately limited to numbers that are meaningful without
 * exposing a person, an account balance, a wallet, or an individual ledger row.
 * It is called through a read-only SQLite connection by economy-pulse.php.
 */
function narrrfs_public_economy_pulse(SQLite3 $db): array
{
    $total = $db->querySingle('SELECT COALESCE(SUM(score), 0) FROM tbl_user_scores');
    if ($total === false || $total === null) {
        throw new RuntimeException('Aggregate unavailable');
    }
    // A funded participant is defined by its ledger user_id with a positive
    // net dSPOINC balance. Do not join tbl_users here:
    // the old outer join multiplied this public aggregate before grouping and
    // made a read-only homepage request unnecessarily expensive.
    $rows = $db->query("SELECT COALESCE(SUM(score), 0) AS balance
        FROM tbl_user_scores
        GROUP BY user_id HAVING balance > 0");
    if ($rows === false) {
        throw new RuntimeException('Aggregate unavailable');
    }
    $count = 0;
    $sum = 0;
    while (($row = $rows->fetchArray(SQLITE3_ASSOC)) !== false) {
        $count++;
        $sum += (int)$row['balance'];
    }
    $communityPlayers = $db->querySingle('SELECT COUNT(*) FROM tbl_users');
    $scoreRecords = $db->querySingle('SELECT COUNT(*) FROM tbl_user_scores');
    $completedMousefights = $db->querySingle("SELECT COUNT(*) FROM tbl_mousefights WHERE status = 'finished'");
    $frozenDspoinc = $db->querySingle("SELECT COALESCE(SUM(amount), 0) FROM tbl_dspoinc_stakes WHERE status = 'active'");

    foreach ([
        $communityPlayers,
        $scoreRecords,
        $completedMousefights,
        $frozenDspoinc,
    ] as $value) {
        if ($value === false || $value === null || !is_numeric($value)) {
            throw new RuntimeException('Aggregate unavailable');
        }
    }

    // Keep game-source eligibility aligned with discord/commands/winners.js.
    // Reward Chamber and Advent write a companion score row, so they are read
    // from their own authoritative completion tables below and never counted
    // twice as generic game rewards.
    $gameRewardWhere = "(
        (game = 'twitter_mission' AND source = 'mission_reward' AND score > 0)
        OR (game = 'cheese_race' AND source IN ('race_winner', 'lucky_loser') AND score > 0)
        OR (game = 'cheese_rumble' AND source IN ('rumble_winner', 'first_out_reward') AND score > 0)
        OR (game = 'cheese_temple_riddles' AND source = 'riddle_completion' AND score > 0)
        OR (source = 'quest_completion' AND score > 0)
        OR (game = 'snake' AND score > 0)
        OR (game = 'tetris' AND score > 0)
        OR (game = 'cheeseman' AND score > 0)
        OR (game = 'space_invaders' AND score > 0)
        OR (game = 'genetic_marketplace_sale' AND score > 0)
        OR (game = 'discord' AND source = 'admin_prize' AND score > 0)
    )";
    // Each UNION branch is one durable award event. This is a public activity
    // count, not a payout amount, and exposes neither identities nor balances.
    $rewardEventRows = $db->query("WITH reward_events AS (
            SELECT CAST(user_id AS TEXT) AS user_id
            FROM tbl_user_scores
            WHERE timestamp >= datetime('now', '-7 days')
              AND timestamp <= datetime('now')
              AND {$gameRewardWhere}
            UNION ALL
            SELECT CAST(user_id AS TEXT) AS user_id
            FROM tbl_christmas_advent_2026_claims
            WHERE claimed_at >= datetime('now', '-7 days')
              AND claimed_at <= datetime('now')
            UNION ALL
            SELECT CAST(user_id AS TEXT) AS user_id
            FROM tbl_reward_box_open_history
            WHERE open_status = 'completed'
              AND opened_at >= datetime('now', '-7 days')
              AND opened_at <= datetime('now')
            UNION ALL
            SELECT CAST(r.discord_id AS TEXT) AS user_id
            FROM tbl_airdrop_recipients r
            INNER JOIN tbl_airdrop_batches b ON b.batch_id = r.batch_id
            WHERE b.status = 'executed'
              AND r.status = 'sent'
              AND b.executed_at >= datetime('now', '-7 days')
              AND b.executed_at <= datetime('now')
        )
        SELECT COUNT(*) AS rewards, COUNT(DISTINCT user_id) AS members
        FROM reward_events");
    if ($rewardEventRows === false || ($rewardEventSummary = $rewardEventRows->fetchArray(SQLITE3_ASSOC)) === false) {
        throw new RuntimeException('Aggregate unavailable');
    }

    $lootboxRows = $db->query("SELECT
            COUNT(*) AS opens,
            COUNT(DISTINCT user_id) AS winners
        FROM tbl_reward_box_open_history
        WHERE open_status = 'completed'
          AND opened_at >= datetime('now', '-7 days')
          AND opened_at <= datetime('now')");
    if ($lootboxRows === false || ($lootboxSummary = $lootboxRows->fetchArray(SQLITE3_ASSOC)) === false) {
        throw new RuntimeException('Aggregate unavailable');
    }

    $airdropRows = $db->query("SELECT
            COUNT(*) AS recipients,
            COUNT(DISTINCT r.discord_id) AS members,
            COUNT(DISTINCT b.batch_id) AS batches
        FROM tbl_airdrop_recipients r
        INNER JOIN tbl_airdrop_batches b ON b.batch_id = r.batch_id
        WHERE b.status = 'executed'
          AND r.status = 'sent'
          AND b.executed_at >= datetime('now', '-7 days')
          AND b.executed_at <= datetime('now')");
    if ($airdropRows === false || ($airdropSummary = $airdropRows->fetchArray(SQLITE3_ASSOC)) === false) {
        throw new RuntimeException('Aggregate unavailable');
    }

    foreach ([
        $rewardEventSummary['members'] ?? null,
        $rewardEventSummary['rewards'] ?? null,
        $lootboxSummary['opens'] ?? null,
        $lootboxSummary['winners'] ?? null,
        $airdropSummary['recipients'] ?? null,
        $airdropSummary['members'] ?? null,
        $airdropSummary['batches'] ?? null,
    ] as $value) {
        if (!is_numeric($value)) {
            throw new RuntimeException('Aggregate unavailable');
        }
    }

    $totalSupply = (int)$total;
    $stakedPercentBps = $totalSupply > 0
        ? (int)round(((int)$frozenDspoinc * 10000) / $totalSupply)
        : 0;

    return [
        'total_supply' => $totalSupply,
        'average_balance' => $count > 0 ? (int)round($sum / $count) : 0,
        // This mirrors the owner economy overview's funded-user definition
        // without exposing a person, Discord account, or balance.
        'funded_users' => $count,
        'community_players' => (int)$communityPlayers,
        'score_records' => (int)$scoreRecords,
        'completed_mousefights' => (int)$completedMousefights,
        'frozen_dspoinc' => (int)$frozenDspoinc,
        'staked_percent_bps' => $stakedPercentBps,
        'reward_members_7d' => (int)$rewardEventSummary['members'],
        'reward_events_7d' => (int)$rewardEventSummary['rewards'],
        'lootbox_opens_7d' => (int)$lootboxSummary['opens'],
        'lootbox_winners_7d' => (int)$lootboxSummary['winners'],
        'airdrop_recipients_7d' => (int)$airdropSummary['recipients'],
        'airdrop_members_7d' => (int)$airdropSummary['members'],
        'airdrop_batches_7d' => (int)$airdropSummary['batches'],
    ];
}
