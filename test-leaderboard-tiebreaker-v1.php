<?php
declare(strict_types=1);

// Disposable tie-breaker test for get-leaderboard.php:
// Verifies that when two players tie on MAX(score), the player who achieved
// that top score FIRST ranks higher — even if the 2nd player had an earlier low-score run.

$tmpDb = tempnam(sys_get_temp_dir(), 'narrrfs_lb_tie_') . '.sqlite';
try {
    $pdo = new PDO('sqlite:' . $tmpDb);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("
        CREATE TABLE tbl_tetris_scores (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            discord_id TEXT NOT NULL,
            discord_name TEXT,
            game TEXT NOT NULL,
            score INTEGER NOT NULL,
            season TEXT NOT NULL,
            timestamp DATETIME NOT NULL
        );
        -- Player A: low score on Day 1, hits 50000 on Day 10
        INSERT INTO tbl_tetris_scores (discord_id, discord_name, game, score, season, timestamp) VALUES
        ('player_a', 'PlayerA', 'labyrinth_blast', 1000, 'Season 1', '2026-01-01 10:00:00'),
        ('player_a', 'PlayerA', 'labyrinth_blast', 50000, 'Season 1', '2026-01-10 10:00:00');
        -- Player B: hits 50000 on Day 2 (FIRST to reach 50000!)
        INSERT INTO tbl_tetris_scores (discord_id, discord_name, game, score, season, timestamp) VALUES
        ('player_b', 'PlayerB', 'labyrinth_blast', 50000, 'Season 1', '2026-01-02 10:00:00');
    ");

    $stmt = $pdo->prepare("
        WITH ranked_runs AS (
            SELECT
                id,
                discord_id,
                discord_name,
                score,
                timestamp,
                ROW_NUMBER() OVER (
                    PARTITION BY discord_id
                    ORDER BY score DESC, timestamp ASC, id ASC
                ) AS rn
            FROM tbl_tetris_scores
            WHERE game = ? AND season = ?
        )
        SELECT discord_id, discord_name, score, timestamp
        FROM ranked_runs
        WHERE rn = 1
        ORDER BY score DESC, timestamp ASC, id ASC
        LIMIT 10
    ");
    $stmt->execute(['labyrinth_blast', 'Season 1']);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (count($rows) !== 2) {
        throw new RuntimeException('Expected 2 leaderboard rows');
    }
    if ($rows[0]['discord_id'] !== 'player_b' || $rows[0]['timestamp'] !== '2026-01-02 10:00:00') {
        throw new RuntimeException('Expected player_b (first to achieve 50000) to rank #1, got ' . json_encode($rows));
    }
    if ($rows[1]['discord_id'] !== 'player_a' || $rows[1]['timestamp'] !== '2026-01-10 10:00:00') {
        throw new RuntimeException('Expected player_a (achieved 50000 later) to rank #2, got ' . json_encode($rows));
    }

    // Two achievements in the same timestamp are ordered by insertion id.
    $pdo->exec("INSERT INTO tbl_tetris_scores (discord_id,discord_name,game,score,season,timestamp) VALUES ('player_c','C','labyrinth_blast',60000,'Season 1','2026-01-03 10:00:00'),('player_d','D','labyrinth_blast',60000,'Season 1','2026-01-03 10:00:00')");
    $stmt->execute(['labyrinth_blast', 'Season 1']);
    $sameTime = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if ($sameTime[0]['discord_id'] !== 'player_c' || $sameTime[1]['discord_id'] !== 'player_d') throw new RuntimeException('Same-second first achiever ordering failed');

    echo "PASS: Leaderboard Tie-Breaker V1 (first achiever of tied top score ranks #1)\n";
} finally {
    if (file_exists($tmpDb)) {
        @unlink($tmpDb);
    }
}
