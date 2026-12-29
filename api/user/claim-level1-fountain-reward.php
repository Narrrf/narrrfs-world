<?php
// ⛲ Level 1 Welcome Fountain Reward API (Option A Live Server Claim)
// Grants #62 · Gold (if user owns < 2) OR 50,000 DSPOINC compensation (if user owns >= 2).
// Protected by narrrfs_sqlite_begin_immediate($pdo) + unique tbl_riddle_completions lock.

declare(strict_types=1);

error_reporting(0);
ini_set('display_errors', '0');
date_default_timezone_set('UTC');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../config/database.php';

if (realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__ && session_status() !== PHP_SESSION_ACTIVE) {
    require_once __DIR__ . '/../config/session.php';
}

const LEVEL1_FOUNTAIN_RIDDLE_ID = 'LEVEL1_FOUNTAIN_SANCTUARY_WELCOME_01';
const LEVEL1_FOUNTAIN_LEVEL_ID = 'LEVEL1_FOUNTAIN_SANCTUARY';
const LEVEL1_FOUNTAIN_CATALOG_ID = 62; // #62 · Gold
const LEVEL1_FOUNTAIN_COMPENSATION_DSPOINC = 50000;
const LEVEL1_FOUNTAIN_LOCAL_FALLBACK_ID = '328601656659017732';

function fountain_json_response(array $payload, int $status = 200): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function fountain_is_local_loopback(): bool {
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $remote = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $hasProxyHeaders = !empty($_SERVER['HTTP_X_FORWARDED_FOR']) || !empty($_SERVER['HTTP_CF_CONNECTING_IP']) || !empty($_SERVER['HTTP_X_REAL_IP']);
    return PHP_OS_FAMILY === 'Windows' && getenv('RENDER') === false && !$hasProxyHeaders
        && preg_match('/\A(?:localhost|127\.0\.0\.1)(?::[0-9]{1,5})?\z/D', $host) === 1
        && in_array($remote, ['127.0.0.1', '::1'], true);
}

function fountain_resolve_user_id(array $request): string {
    $sessionUserId = trim((string)($_SESSION['discord_id'] ?? ''));
    $reqUserId = trim((string)($request['user_id'] ?? $request['discord_id'] ?? ''));

    if ($sessionUserId !== '') {
        if (preg_match('/\A[0-9]{17,20}\z/D', $sessionUserId) !== 1) {
            fountain_json_response(['success' => false, 'error' => 'Discord authentication required'], 401);
        }
        if ($reqUserId !== '' && !hash_equals($sessionUserId, $reqUserId)) {
            fountain_json_response(['success' => false, 'error' => 'Unauthorized: user_id mismatch'], 403);
        }
        return $sessionUserId;
    }

    if (fountain_is_local_loopback()) {
        return $reqUserId !== '' ? $reqUserId : LEVEL1_FOUNTAIN_LOCAL_FALLBACK_ID;
    }

    fountain_json_response(['success' => false, 'error' => 'Discord authentication required'], 401);
    return '';
}

function fountain_table_exists(PDO $pdo, string $tableName): bool {
    $stmt = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = ? LIMIT 1");
    $stmt->execute([$tableName]);
    return (bool)$stmt->fetchColumn();
}

function fountain_ensure_completions_table(PDO $pdo): void {
    if (!fountain_table_exists($pdo, 'tbl_riddle_completions')) {
        throw new RuntimeException('Riddle completions table unavailable');
    }
}

/**
 * Core atomic claim handler (extracted for deterministic disposable DB testing).
 */
function execute_level1_fountain_claim(PDO $pdo, string $userId, ?string $discordName = null, ?string $sessionId = null): array {
    fountain_ensure_completions_table($pdo);

    narrrfs_sqlite_begin_immediate($pdo);
    try {
        // 1. In-lock idempotency check
        $chk = $pdo->prepare("
            SELECT id, total_reward, completed_at, metadata
            FROM tbl_riddle_completions
            WHERE discord_id = ? AND riddle_id = ?
            LIMIT 1
        ");
        $chk->execute([$userId, LEVEL1_FOUNTAIN_RIDDLE_ID]);
        $existing = $chk->fetch(PDO::FETCH_ASSOC);
        if ($existing) {
            narrrfs_sqlite_rollback($pdo);
            $meta = json_decode((string)($existing['metadata'] ?? '{}'), true);
            if (!is_array($meta)) {
                $meta = [];
            }
            return [
                'success' => true,
                'already_claimed' => true,
                'reward_type' => $meta['reward_type'] ?? ((int)$existing['total_reward'] > 0 ? 'dspoinc' : 'genetic_item'),
                'catalog_id' => LEVEL1_FOUNTAIN_CATALOG_ID,
                'dspoinc_awarded' => (int)$existing['total_reward'],
                'completed_at' => $existing['completed_at'] ?? null,
                'message' => 'You have already claimed the Welcome Fountain blessing!',
            ];
        }

        // 2. Count owned #62 · Gold inside the immediate lock
        if (!fountain_table_exists($pdo, 'tbl_user_genetic_items')) {
            throw new RuntimeException('tbl_user_genetic_items table not found');
        }
        $cntStmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM tbl_user_genetic_items
            WHERE user_id = ? AND (catalog_id = ? OR (trait_type = 'Accessories' AND trait_value = 'Gold'))
        ");
        $cntStmt->execute([$userId, LEVEL1_FOUNTAIN_CATALOG_ID]);
        $goldCount = (int)$cntStmt->fetchColumn();

        if ($goldCount < 2) {
            // Branch A: Grant #62 · Gold
            $catStmt = $pdo->prepare("
                SELECT catalog_id, trait_type, trait_value, display_title
                FROM tbl_genetic_trait_catalog
                WHERE catalog_id = ?
                LIMIT 1
            ");
            $catStmt->execute([LEVEL1_FOUNTAIN_CATALOG_ID]);
            $catRow = $catStmt->fetch(PDO::FETCH_ASSOC);
            if (!$catRow) {
                throw new RuntimeException('Catalog item #62 (Gold) not found');
            }

            $traitType = trim((string)($catRow['trait_type'] ?? 'Accessories'));
            $traitValue = trim((string)($catRow['trait_value'] ?? 'Gold'));
            $displayTitle = trim((string)($catRow['display_title'] ?? 'Gold'));

            $insItem = $pdo->prepare("
                INSERT INTO tbl_user_genetic_items (
                    user_id,
                    catalog_id,
                    trait_type,
                    trait_value,
                    current_level,
                    upgrade_status,
                    acquired_method,
                    is_listed_for_sale,
                    created_at,
                    updated_at,
                    last_owner_user_id
                ) VALUES (?, ?, ?, ?, 1, 'idle', 'level1_fountain_sanctuary', 0, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, ?)
            ");
            $insItem->execute([$userId, LEVEL1_FOUNTAIN_CATALOG_ID, $traitType, $traitValue, $userId]);
            $geneticItemId = (int)$pdo->lastInsertId();

            if (!fountain_table_exists($pdo, 'tbl_genetic_item_history')) {
                throw new RuntimeException('Genetic item audit unavailable');
            }
            {
                $histStmt = $pdo->prepare("
                    INSERT INTO tbl_genetic_item_history (
                        genetic_item_id,
                        listing_id,
                        user_id,
                        action_type,
                        old_value_json,
                        new_value_json,
                        admin_user_id,
                        created_at
                    ) VALUES (?, NULL, ?, 'level1_fountain_drop', ?, ?, 'system_level1_fountain', CURRENT_TIMESTAMP)
                ");
                $histStmt->execute([
                    $geneticItemId,
                    $userId,
                    json_encode([], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    json_encode([
                        'catalog_id' => LEVEL1_FOUNTAIN_CATALOG_ID,
                        'trait_type' => $traitType,
                        'trait_value' => $traitValue,
                        'display_title' => $displayTitle,
                        'gold_count_before' => $goldCount,
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]);
            }

            $meta = [
                'reward_type' => 'genetic_item',
                'catalog_id' => LEVEL1_FOUNTAIN_CATALOG_ID,
                'genetic_item_id' => $geneticItemId,
                'trait_type' => $traitType,
                'trait_value' => $traitValue,
                'gold_count_before' => $goldCount,
                'gold_count_after' => $goldCount + 1,
            ];

            $insComp = $pdo->prepare("
                INSERT INTO tbl_riddle_completions (
                    discord_id, discord_name, riddle_id, level_id,
                    base_reward, multiplier, total_reward, session_id, metadata
                ) VALUES (?, ?, ?, ?, 0, 1.0, 0, ?, ?)
            ");
            $insComp->execute([
                $userId,
                $discordName,
                LEVEL1_FOUNTAIN_RIDDLE_ID,
                LEVEL1_FOUNTAIN_LEVEL_ID,
                $sessionId,
                json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);

            narrrfs_sqlite_commit($pdo);

            return [
                'success' => true,
                'already_claimed' => false,
                'reward_type' => 'genetic_item',
                'catalog_id' => LEVEL1_FOUNTAIN_CATALOG_ID,
                'genetic_item_id' => $geneticItemId,
                'item_label' => "#62 · {$displayTitle}",
                'gold_count_before' => $goldCount,
                'gold_count_after' => $goldCount + 1,
                'dspoinc_awarded' => 0,
                'message' => "🧬 Genetic Item Drop Unlocked: #62 · {$displayTitle}! Check your [I] Genetic Bag & Lab!",
            ];
        }

        // Branch B: Already holds >= 2 Gold -> 50,000 DSPOINC compensation
        if (!fountain_table_exists($pdo, 'tbl_seasons')) {
            throw new RuntimeException('Active season unavailable');
        }
        $activeSeasons = $pdo->query("SELECT season_name FROM tbl_seasons WHERE is_active = 1 ORDER BY start_date DESC LIMIT 2")->fetchAll(PDO::FETCH_COLUMN);
        if (count($activeSeasons) !== 1 || trim((string)$activeSeasons[0]) === '') {
            throw new RuntimeException('Active season unavailable');
        }
        $season = trim((string)$activeSeasons[0]);

        $scoreStmt = $pdo->prepare("
            INSERT INTO tbl_user_scores (user_id, score, game, source, season, timestamp)
            VALUES (?, ?, 'cheese_temple_riddles', 'level1_fountain_gold_compensation', ?, CURRENT_TIMESTAMP)
        ");
        $scoreStmt->execute([$userId, LEVEL1_FOUNTAIN_COMPENSATION_DSPOINC, $season]);

        if (!fountain_table_exists($pdo, 'tbl_score_adjustments')) {
            throw new RuntimeException('Score audit unavailable');
        }
        {
            $adjStmt = $pdo->prepare("
                INSERT INTO tbl_score_adjustments (user_id, admin_id, amount, action, reason, timestamp)
                VALUES (?, 'system_level1_fountain', ?, 'add', ?, CURRENT_TIMESTAMP)
            ");
            $adjStmt->execute([
                $userId,
                LEVEL1_FOUNTAIN_COMPENSATION_DSPOINC,
                sprintf(
                    'Level 1 Welcome Fountain: user already owns %d x #62 Gold -> %d DSPOINC compensation',
                    $goldCount,
                    LEVEL1_FOUNTAIN_COMPENSATION_DSPOINC
                ),
            ]);
        }

        $meta = [
            'reward_type' => 'dspoinc',
            'catalog_id' => LEVEL1_FOUNTAIN_CATALOG_ID,
            'gold_count_before' => $goldCount,
            'dspoinc_awarded' => LEVEL1_FOUNTAIN_COMPENSATION_DSPOINC,
        ];

        $insComp = $pdo->prepare("
            INSERT INTO tbl_riddle_completions (
                discord_id, discord_name, riddle_id, level_id,
                base_reward, multiplier, total_reward, session_id, metadata
            ) VALUES (?, ?, ?, ?, ?, 1.0, ?, ?, ?)
        ");
        $insComp->execute([
            $userId,
            $discordName,
            LEVEL1_FOUNTAIN_RIDDLE_ID,
            LEVEL1_FOUNTAIN_LEVEL_ID,
            LEVEL1_FOUNTAIN_COMPENSATION_DSPOINC,
            LEVEL1_FOUNTAIN_COMPENSATION_DSPOINC,
            $sessionId,
            json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        narrrfs_sqlite_commit($pdo);

        return [
            'success' => true,
            'already_claimed' => false,
            'reward_type' => 'dspoinc',
            'catalog_id' => LEVEL1_FOUNTAIN_CATALOG_ID,
            'gold_count_before' => $goldCount,
            'gold_count_after' => $goldCount,
            'dspoinc_awarded' => LEVEL1_FOUNTAIN_COMPENSATION_DSPOINC,
            'message' => '💰 You already hold 2+ #62 · Gold! As compensation, the Welcome Fountain awarded +50,000 dSPOINC!',
        ];
    } catch (Throwable $e) {
        narrrfs_sqlite_rollback($pdo);
        throw $e;
    }
}

if (realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($method === 'POST') {
        $type = strtolower(trim(explode(';', (string)($_SERVER['CONTENT_TYPE'] ?? ''), 2)[0]));
        $origin = strtolower(rtrim(trim((string)($_SERVER['HTTP_ORIGIN'] ?? '')), '/'));
        $site = strtolower(trim((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '')));
        if ($type !== 'application/json' || ($origin !== '' && !in_array($origin, ['https://narrrfs.world', 'http://localhost', 'http://127.0.0.1'], true)) || ($site !== '' && !in_array($site, ['same-origin', 'same-site', 'none'], true))) {
            fountain_json_response(['success' => false, 'error' => 'Request rejected'], 403);
        }
    }
    $raw = file_get_contents('php://input');
    $json = json_decode($raw ?: '[]', true);
    $request = is_array($json) ? $json : ($_POST ?: $_GET ?: []);
    $userId = fountain_resolve_user_id($request);

    try {
        $pdo = getPDOConnection();
        if ($method === 'GET') {
            fountain_ensure_completions_table($pdo);
            $chk = $pdo->prepare("SELECT id, total_reward, metadata, completed_at FROM tbl_riddle_completions WHERE discord_id = ? AND riddle_id = ? LIMIT 1");
            $chk->execute([$userId, LEVEL1_FOUNTAIN_RIDDLE_ID]);
            $row = $chk->fetch(PDO::FETCH_ASSOC);

            $cnt = $pdo->prepare("SELECT COUNT(*) FROM tbl_user_genetic_items WHERE user_id = ? AND (catalog_id = ? OR (trait_type = 'Accessories' AND trait_value = 'Gold'))");
            $cnt->execute([$userId, LEVEL1_FOUNTAIN_CATALOG_ID]);
            $goldCount = (int)$cnt->fetchColumn();

            fountain_json_response([
                'success' => true,
                'already_claimed' => (bool)$row,
                'gold_count' => $goldCount,
                'next_reward_type' => $goldCount < 2 ? 'genetic_item' : 'dspoinc',
                'compensation_dspoinc' => LEVEL1_FOUNTAIN_COMPENSATION_DSPOINC,
            ]);
        }

        if ($method !== 'POST') {
            fountain_json_response(['success' => false, 'error' => 'Method not allowed'], 405);
        }

        $discordName = isset($request['discord_name']) ? trim((string)$request['discord_name']) : ($_SESSION['discord_name'] ?? null);
        $sessionId = isset($request['session_id']) ? trim((string)$request['session_id']) : null;
        $result = execute_level1_fountain_claim($pdo, $userId, $discordName ?: null, $sessionId ?: null);
        fountain_json_response($result, 200);
    } catch (Throwable $e) {
        error_log('claim-level1-fountain-reward error: ' . $e->getMessage());
        fountain_json_response(['success' => false, 'error' => 'Failed to process fountain reward'], 500);
    }
}
