<?php
// 🧬 Start NFT Trait Upgrade API
// Starts a timed upgrade for one verified Genesis NFT trait.
// Stability-first rules:
// - Only verified Genesis NFTs may upgrade
// - Exact trait value must exist on the NFT
// - Only one active upgrade per NFT
// - Upgrade belongs to NFT token + exact trait value
// - Localhost may use request user_id or Narrrf fallback
// - Production stays session-first with mismatch protection

error_reporting(0);
ini_set('display_errors', 0);

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../config/database.php';

$localDiscordSecretPath = __DIR__ . '/../config/discord-secret.php';
if (file_exists($localDiscordSecretPath)) {
    include $localDiscordSecretPath;
}

session_start();

$LOCAL_TEST_DISCORD_ID = '328601656659017732'; // Narrrf local fallback

function json_response($payload, $code = 200) {
    http_response_code($code);
    echo json_encode($payload);
    exit;
}

function is_localhost_env() {
    $host = $_SERVER['HTTP_HOST'] ?? '';
    return strpos($host, 'localhost') !== false || strpos($host, '127.0.0.1') !== false;
}

function get_request_data() {
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $cached = [];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $raw = file_get_contents('php://input');
        $json = json_decode($raw, true);

        if (is_array($json)) {
            $cached = $json;
        } elseif (!empty($_POST) && is_array($_POST)) {
            $cached = $_POST;
        }
    } else {
        $cached = $_GET ?? [];
    }

    return is_array($cached) ? $cached : [];
}

function resolve_user_id() {
    global $LOCAL_TEST_DISCORD_ID;

    $session_user_id = $_SESSION['discord_id'] ?? '';
    $request = get_request_data();
    $request_user_id = trim((string)($request['user_id'] ?? ''));

    $isLocalhost = is_localhost_env();

    if ($isLocalhost && $request_user_id !== '') {
        error_log("🧬 Start Trait Upgrade: Using request user_id for localhost testing: {$request_user_id}");
        return $request_user_id;
    }

    $user_id = $session_user_id;

    if ($request_user_id !== '' && $session_user_id !== '' && $request_user_id !== $session_user_id) {
        error_log("🚨 SECURITY: Start Trait Upgrade - user_id mismatch. Session: {$session_user_id}, Request: {$request_user_id}");
        json_response([
            'success' => false,
            'error' => 'Unauthorized: user_id mismatch'
        ], 403);
    }

    if (!$user_id && $isLocalhost) {
        error_log("🧬 Start Trait Upgrade: Using local test user (Narrrf) for localhost");
        return $LOCAL_TEST_DISCORD_ID;
    }

    return $user_id;
}

function normalize_trait_type($raw) {
    $t = trim((string)$raw);
    if ($t === '') {
        return '';
    }

    $lower = strtolower($t);

    if (in_array($lower, ['sub trait', 'sub-trait', 'subtrait'], true)) {
        return 'Sub-Trait';
    }

    if (in_array($lower, ['special trait', 'special'], true)) {
        return 'Special';
    }

    $parts = explode(' ', $t);
    $parts = array_map(function ($part) {
        return $part === '' ? $part : strtoupper(substr($part, 0, 1)) . substr($part, 1);
    }, $parts);

    return str_replace('Sub-trait', 'Sub-Trait', implode(' ', $parts));
}

function normalize_traits_array($rawTraits) {
    if (!is_array($rawTraits)) {
        return [];
    }

    $seen = [];
    $normalized = [];

    foreach ($rawTraits as $trait) {
        if (!is_array($trait)) {
            continue;
        }

        $traitType = normalize_trait_type($trait['trait_type'] ?? $trait['type'] ?? $trait['trait'] ?? '');
        $traitValue = trim((string)($trait['trait_value'] ?? $trait['value'] ?? ''));

        if ($traitType === '' || $traitValue === '') {
            continue;
        }

        $key = $traitType . '::' . $traitValue;
        if (isset($seen[$key])) {
            continue;
        }

        $seen[$key] = true;
        $normalized[] = [
            'trait_type' => $traitType,
            'trait_value' => $traitValue
        ];
    }

    return $normalized;
}

function normalize_nft_row($nft) {
    if (!is_array($nft)) {
        return null;
    }

    $tokenId = trim((string)($nft['token_id'] ?? $nft['tokenId'] ?? $nft['mint'] ?? $nft['mintAddress'] ?? $nft['address'] ?? ''));
    $collection = strtolower(trim((string)($nft['collection'] ?? '')));

    if ($tokenId === '' || $collection !== 'genesis') {
        return null;
    }

    $rawTraits = [];
    if (isset($nft['traits']) && is_array($nft['traits'])) {
        $rawTraits = $nft['traits'];
    } elseif (isset($nft['attributes']) && is_array($nft['attributes'])) {
        $rawTraits = $nft['attributes'];
    }

    return [
        'token_id' => $tokenId,
        'collection' => 'genesis',
        'nft_name' => $nft['nft_name'] ?? $nft['name'] ?? 'Unnamed NFT',
        'image_url' => $nft['image_url'] ?? $nft['image'] ?? '',
        'traits' => normalize_traits_array($rawTraits)
    ];
}

function dedupe_nfts_by_token($nfts) {
    $map = [];

    foreach ($nfts as $nft) {
        if (!is_array($nft)) {
            continue;
        }

        $tokenId = $nft['token_id'] ?? '';
        if ($tokenId === '') {
            continue;
        }

        $map[$tokenId] = $nft;
    }

    return array_values($map);
}

function ensure_upgrade_table(PDO $pdo) {
    $existsStmt = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='tbl_nft_trait_upgrades'");
    $exists = $existsStmt ? $existsStmt->fetch(PDO::FETCH_ASSOC) : false;

    if (!$exists) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS tbl_nft_trait_upgrades (
                upgrade_id INTEGER PRIMARY KEY AUTOINCREMENT,
                token_id TEXT NOT NULL,
                collection TEXT NOT NULL,
                trait_type TEXT NOT NULL,
                trait_value TEXT NOT NULL,
                current_level INTEGER NOT NULL DEFAULT 1,
                upgrade_status TEXT NOT NULL DEFAULT 'idle',
                upgrade_started_at DATETIME NULL,
                upgrade_ends_at DATETIME NULL,
                last_completed_at DATETIME NULL,
                last_owner_user_id TEXT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE(token_id, collection, trait_type, trait_value)
            )
        ");

        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_trait_upgrades_token ON tbl_nft_trait_upgrades(token_id)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_trait_upgrades_collection ON tbl_nft_trait_upgrades(collection)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_trait_upgrades_status ON tbl_nft_trait_upgrades(upgrade_status)");

        error_log("🧬 Start Trait Upgrade: Created tbl_nft_trait_upgrades");
    }
}

function load_verified_genesis_from_db(PDO $pdo, $user_id) {
    $candidateTables = [
        'tbl_verified_nft_scans',
        'tbl_nft_verification_scans',
        'tbl_user_verified_nfts',
        'tbl_verified_wallet_scans',
        'tbl_nft_ownership'
    ];

    $allNfts = [];

    foreach ($candidateTables as $table) {
        $existsStmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type='table' AND name = ?");
        $existsStmt->execute([$table]);
        $exists = $existsStmt->fetch(PDO::FETCH_ASSOC);

        if (!$exists) {
            continue;
        }

        $columnsStmt = $pdo->query("PRAGMA table_info({$table})");
        $columnsRaw = $columnsStmt ? $columnsStmt->fetchAll(PDO::FETCH_ASSOC) : [];
        $columns = array_map(function ($col) {
            return $col['name'] ?? '';
        }, $columnsRaw);

        $userColumn = null;
        foreach (['user_id', 'discord_id', 'owner_user_id'] as $candidate) {
            if (in_array($candidate, $columns, true)) {
                $userColumn = $candidate;
                break;
            }
        }

        if (!$userColumn) {
            continue;
        }

        $jsonColumn = null;
        foreach (['genesis_nfts', 'nfts', 'nfts_json', 'verified_nfts', 'scan_data'] as $candidate) {
            if (in_array($candidate, $columns, true)) {
                $jsonColumn = $candidate;
                break;
            }
        }

        if ($jsonColumn) {
            $stmt = $pdo->prepare("SELECT {$jsonColumn} AS nft_json_blob FROM {$table} WHERE {$userColumn} = ? ORDER BY rowid DESC LIMIT 10");
            $stmt->execute([$user_id]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($rows as $row) {
                $decoded = json_decode($row['nft_json_blob'] ?? '', true);
                if (!is_array($decoded)) {
                    continue;
                }

                $nfts = [];
                if (isset($decoded['genesis_nfts']) && is_array($decoded['genesis_nfts'])) {
                    $nfts = $decoded['genesis_nfts'];
                } elseif (array_is_list($decoded)) {
                    $nfts = $decoded;
                }

                foreach ($nfts as $nft) {
                    $item = normalize_nft_row($nft);
                    if ($item) {
                        $allNfts[] = $item;
                    }
                }
            }

            continue;
        }

        if (in_array('token_id', $columns, true) && in_array('collection', $columns, true)) {
            $traitColumn = null;
            foreach (['traits', 'traits_json', 'attributes', 'attributes_json', 'metadata_json'] as $candidate) {
                if (in_array($candidate, $columns, true)) {
                    $traitColumn = $candidate;
                    break;
                }
            }

            $selectFields = "token_id, collection";
            if (in_array('nft_name', $columns, true)) {
                $selectFields .= ", nft_name";
            }
            if (in_array('name', $columns, true)) {
                $selectFields .= ", name";
            }
            if (in_array('image_url', $columns, true)) {
                $selectFields .= ", image_url";
            }
            if (in_array('image', $columns, true)) {
                $selectFields .= ", image";
            }
            if ($traitColumn) {
                $selectFields .= ", {$traitColumn} AS raw_traits";
            }

            $whereParts = [
                "{$userColumn} = ?",
                "LOWER(collection) = 'genesis'"
            ];
            $params = [$user_id];

            if (in_array('is_verified', $columns, true)) {
                $whereParts[] = 'is_verified = 1';
            }

            $whereSql = implode(' AND ', $whereParts);
            $stmt = $pdo->prepare("SELECT {$selectFields} FROM {$table} WHERE {$whereSql}");
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($rows as $row) {
                $rawTraits = [];
                if (!empty($row['raw_traits'])) {
                    $decodedTraits = json_decode($row['raw_traits'], true);
                    if (is_array($decodedTraits)) {
                        $rawTraits = $decodedTraits;
                    }
                }

                $item = normalize_nft_row([
                    'token_id' => $row['token_id'] ?? '',
                    'collection' => $row['collection'] ?? '',
                    'nft_name' => $row['nft_name'] ?? $row['name'] ?? 'Unnamed NFT',
                    'image_url' => $row['image_url'] ?? $row['image'] ?? '',
                    'traits' => $rawTraits
                ]);

                if ($item) {
                    $allNfts[] = $item;
                }
            }
        }
    }

    return dedupe_nfts_by_token($allNfts);
}

function find_verified_nft_by_token(PDO $pdo, $user_id, $token_id) {
    $verifiedNfts = load_verified_genesis_from_db($pdo, $user_id);

    foreach ($verifiedNfts as $nft) {
        if ((string)($nft['token_id'] ?? '') === (string)$token_id) {
            return $nft;
        }
    }

    return null;
}

function trait_exists_on_nft($nft, $trait_type, $trait_value) {
    $traits = $nft['traits'] ?? [];
    $normalizedType = normalize_trait_type($trait_type);

    foreach ($traits as $trait) {
        $rowType = normalize_trait_type($trait['trait_type'] ?? '');
        $rowValue = (string)($trait['trait_value'] ?? '');

        if ($rowType === $normalizedType && $rowValue === (string)$trait_value) {
            return true;
        }
    }

    return false;
}

function get_existing_upgrade_row(PDO $pdo, $token_id, $collection, $trait_type, $trait_value) {
    $stmt = $pdo->prepare("
        SELECT *
        FROM tbl_nft_trait_upgrades
        WHERE token_id = ?
          AND collection = ?
          AND trait_type = ?
          AND trait_value = ?
        LIMIT 1
    ");
    $stmt->execute([$token_id, $collection, $trait_type, $trait_value]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return $row ?: null;
}

function nft_has_active_upgrade(PDO $pdo, $token_id, $collection) {
    $stmt = $pdo->prepare("
        SELECT *
        FROM tbl_nft_trait_upgrades
        WHERE token_id = ?
          AND collection = ?
          AND upgrade_status = 'upgrading'
        LIMIT 1
    ");
    $stmt->execute([$token_id, $collection]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        return null;
    }

    $endTs = !empty($row['upgrade_ends_at']) ? strtotime($row['upgrade_ends_at']) : false;
    if ($endTs && $endTs <= time()) {
        return null;
    }

    return $row;
}

/**
 * Return pending Trait research for one Genesis mouse.
 *
 * A completed row is still permanent Lab progression awaiting its existing
 * claim transaction. It must block every new Trait start on the same token
 * and collection until that claim succeeds. "ready" remains included as the
 * legacy alias already accepted by the read and claim paths.
 */
function nft_has_pending_trait_research(PDO $pdo, $token_id, $collection) {
    $stmt = $pdo->prepare("
        SELECT *
        FROM tbl_nft_trait_upgrades
        WHERE token_id = ?
          AND collection = ?
          AND upgrade_status IN ('upgrading', 'ready_to_claim', 'ready')
        ORDER BY CASE upgrade_status
            WHEN 'ready_to_claim' THEN 0
            WHEN 'ready' THEN 0
            ELSE 1
        END
        LIMIT 1
    ");
    $stmt->execute([$token_id, $collection]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return $row ?: null;
}

/**
 * Return true when a SQLite table exists.
 */
function sqlite_table_exists(PDO $pdo, string $tableName): bool {
    $stmt = $pdo->prepare("
        SELECT name
        FROM sqlite_master
        WHERE type = 'table'
          AND name = ?
        LIMIT 1
    ");
    $stmt->execute([$tableName]);

    return (bool)$stmt->fetch(PDO::FETCH_ASSOC);
}

/**
 * Return canonical available DSPOINC = total score - active frozen stakes.
 */
function get_user_available_dspoinc(PDO $pdo, string $userId): int {
    if ($userId === '') {
        return 0;
    }

    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(score), 0)
        FROM tbl_user_scores
        WHERE user_id = ?
    ");
    $stmt->execute([$userId]);
    $total = (int)$stmt->fetchColumn();

    if (!sqlite_table_exists($pdo, 'tbl_dspoinc_stakes')) {
        return max(0, $total);
    }

    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(amount), 0)
        FROM tbl_dspoinc_stakes
        WHERE user_id = ?
          AND status = 'active'
    ");
    $stmt->execute([$userId]);
    $frozen = (int)$stmt->fetchColumn();

    return max(0, $total - $frozen);
}

/**
 * Compute cost for the next trait level.
 * This keeps the current live trait-start lane aligned with the existing Lab economy.
 */
function calculate_trait_upgrade_cost_dspoinc(int $currentLevel): int {
    $level = max(1, $currentLevel);
    $nextLevel = $level + 1;

    return max(100, ($nextLevel - 1) * 100);
}

/**
 * Mirror trait start spend into the profile/admin audit layer when available.
 */
function insert_optional_score_adjustment_audit(PDO $pdo, string $userId, int $amount, string $reason): void {
    if (!sqlite_table_exists($pdo, 'tbl_score_adjustments')) {
        return;
    }

    $userExistsStmt = $pdo->prepare("
        SELECT discord_id
        FROM tbl_users
        WHERE discord_id = ?
        LIMIT 1
    ");
    $userExistsStmt->execute([$userId]);

    if (!$userExistsStmt->fetch(PDO::FETCH_ASSOC)) {
        return;
    }

    $auditStmt = $pdo->prepare("
        INSERT INTO tbl_score_adjustments (
            user_id,
            admin_id,
            amount,
            action,
            reason,
            timestamp
        ) VALUES (?, ?, ?, 'remove', ?, CURRENT_TIMESTAMP)
    ");
    $auditStmt->execute([
        $userId,
        $userId,
        -abs($amount),
        $reason
    ]);
}

/**
 * Record one trait-upgrade spend in both:
 * - tbl_user_scores (authoritative ledger)
 * - tbl_score_adjustments (profile/admin audit layer)
 */
function record_trait_upgrade_spend(
    PDO $pdo,
    string $userId,
    int $amount,
    string $reason,
    string $tokenId,
    string $traitType,
    string $traitValue
): void {
    $amount = abs($amount);
    if ($amount <= 0) {
        return;
    }

    $stmt = $pdo->prepare("
        INSERT INTO tbl_user_scores (
            user_id,
            score,
            game,
            season,
            timestamp
        ) VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP)
    ");
    $stmt->execute([
        $userId,
        -$amount,
        'lab_trait_upgrade',
        'Genesis Lab'
    ]);

    $fullReason = $reason . ' (token ' . $tokenId . ', ' . $traitType . ' → ' . $traitValue . ')';

    insert_optional_score_adjustment_audit(
        $pdo,
        $userId,
        $amount,
        $fullReason
    );
}

function calculate_upgrade_duration_hours($currentLevel) {
    $level = max(1, (int)$currentLevel);

    // 1→2 = 24h, 2→3 = 48h, 3→4 = 96h, 4→5 = 192h
    if ($level <= 4) {
        return 24 * pow(2, $level - 1);
    }

    // 5→6 bis 15→16: +24h pro Stufe
    if ($level <= 15) {
        return 192 + (($level - 4) * 24);
    }

    // ab 16→17: +1h pro Stufe
    return 456 + ($level - 15);
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_response([
            'success' => false,
            'error' => 'Method not allowed'
        ], 405);
    }

    $user_id = resolve_user_id();
    if (!$user_id) {
        json_response([
            'success' => false,
            'error' => 'Not logged in'
        ], 401);
    }

    $request = get_request_data();

    $token_id = trim((string)($request['token_id'] ?? ''));
    $collection = strtolower(trim((string)($request['collection'] ?? '')));
    $trait_type = normalize_trait_type($request['trait_type'] ?? '');
    $trait_value = trim((string)($request['trait_value'] ?? ''));

    if ($token_id === '' || $collection === '' || $trait_type === '' || $trait_value === '') {
        json_response([
            'success' => false,
            'error' => 'Missing required fields: token_id, collection, trait_type, trait_value'
        ], 400);
    }

    if ($collection !== 'genesis') {
        json_response([
            'success' => false,
            'error' => 'Only verified Genesis NFTs can be upgraded'
        ], 400);
    }

    $pdo = getDatabaseConnection();
    ensure_upgrade_table($pdo);

    $verifiedNft = find_verified_nft_by_token($pdo, $user_id, $token_id);
    if (!$verifiedNft) {
        json_response([
            'success' => false,
            'error' => 'This NFT is not currently verified to the current player'
        ], 403);
    }

    if (!trait_exists_on_nft($verifiedNft, $trait_type, $trait_value)) {
        json_response([
            'success' => false,
            'error' => 'The requested trait does not exist on this verified NFT'
        ], 400);
    }

    $pendingTraitResearch = nft_has_pending_trait_research($pdo, $token_id, 'genesis');
    if ($pendingTraitResearch) {
        $pendingStatus = strtolower((string)($pendingTraitResearch['upgrade_status'] ?? 'upgrading'));
        $pendingEndsAt = !empty($pendingTraitResearch['upgrade_ends_at'])
            ? strtotime($pendingTraitResearch['upgrade_ends_at'])
            : false;
        $pendingIsReadyToClaim = $pendingStatus === 'ready_to_claim'
            || $pendingStatus === 'ready'
            || ($pendingStatus === 'upgrading' && $pendingEndsAt && $pendingEndsAt <= time());

        json_response([
            'success' => false,
            'error' => $pendingIsReadyToClaim
                ? 'A completed trait on this NFT must be claimed before starting another upgrade'
                : 'Another trait on this NFT is already upgrading',
            'pending_trait_research' => [
                'trait_type' => normalize_trait_type($pendingTraitResearch['trait_type'] ?? ''),
                'trait_value' => (string)($pendingTraitResearch['trait_value'] ?? ''),
                'upgrade_status' => $pendingIsReadyToClaim ? 'ready_to_claim' : 'upgrading',
                'upgrade_ends_at' => $pendingTraitResearch['upgrade_ends_at'] ?? null
            ]
        ], 409);
    }

    $availableDspoinc = get_user_available_dspoinc($pdo, $user_id);
    $existingRow = get_existing_upgrade_row($pdo, $token_id, 'genesis', $trait_type, $trait_value);

    if ($existingRow) {
        $status = strtolower((string)($existingRow['upgrade_status'] ?? 'idle'));
        $currentLevel = max(1, (int)($existingRow['current_level'] ?? 1));
        $endTs = !empty($existingRow['upgrade_ends_at']) ? strtotime($existingRow['upgrade_ends_at']) : false;

        if ($status === 'upgrading' && $endTs && $endTs > time()) {
            json_response([
                'success' => false,
                'error' => 'This trait is already upgrading',
                'data' => [
                    'token_id' => $token_id,
                    'collection' => 'genesis',
                    'trait_type' => $trait_type,
                    'trait_value' => $trait_value,
                    'current_level' => $currentLevel,
                    'upgrade_status' => 'upgrading',
                    'upgrade_started_at' => $existingRow['upgrade_started_at'] ?? null,
                    'upgrade_ends_at' => $existingRow['upgrade_ends_at'] ?? null
                ]
            ], 409);
        }

        if (($status === 'ready' || $status === 'ready_to_claim') || ($status === 'upgrading' && $endTs && $endTs <= time())) {
            json_response([
                'success' => false,
                'error' => 'This trait is ready to claim before starting another upgrade',
                'data' => [
                    'token_id' => $token_id,
                    'collection' => 'genesis',
                    'trait_type' => $trait_type,
                    'trait_value' => $trait_value,
                    'current_level' => $currentLevel,
                    'upgrade_status' => 'ready_to_claim',
                    'upgrade_started_at' => $existingRow['upgrade_started_at'] ?? null,
                    'upgrade_ends_at' => $existingRow['upgrade_ends_at'] ?? null
                ]
            ], 409);
        }

        $upgradeCost = calculate_trait_upgrade_cost_dspoinc($currentLevel);

        if ($availableDspoinc < $upgradeCost) {
            json_response([
                'success' => false,
                'error' => 'Not enough available DSPOINC for this trait upgrade',
                'data' => [
                    'available_dspoinc' => $availableDspoinc,
                    'required_dspoinc' => $upgradeCost
                ]
            ], 409);
        }

        $durationHours = calculate_upgrade_duration_hours($currentLevel);
        $startedAt = gmdate('Y-m-d H:i:s');
        $endsAt = gmdate('Y-m-d H:i:s', time() + ($durationHours * 3600));

        narrrfs_sqlite_begin_immediate($pdo);

        $updateStmt = $pdo->prepare("
            UPDATE tbl_nft_trait_upgrades
            SET upgrade_status = 'upgrading',
                upgrade_started_at = ?,
                upgrade_ends_at = ?,
                last_owner_user_id = ?,
                ready_claim_notified_at = NULL,
                ready_claim_notification_count = 0,
                updated_at = CURRENT_TIMESTAMP
            WHERE upgrade_id = ?
        ");
        $updateStmt->execute([$startedAt, $endsAt, $user_id, $existingRow['upgrade_id']]);

        record_trait_upgrade_spend(
            $pdo,
            $user_id,
            $upgradeCost,
            'Genesis trait upgrade spend',
            $token_id,
            $trait_type,
            $trait_value
        );

        narrrfs_sqlite_commit($pdo);

        json_response([
            'success' => true,
            'message' => 'Trait upgrade started successfully',
            'data' => [
                'upgrade_id' => $existingRow['upgrade_id'],
                'token_id' => $token_id,
                'collection' => 'genesis',
                'trait_type' => $trait_type,
                'trait_value' => $trait_value,
                'current_level' => $currentLevel,
                'next_level' => $currentLevel + 1,
                'upgrade_status' => 'upgrading',
                'upgrade_started_at' => $startedAt,
                'upgrade_ends_at' => $endsAt,
                'duration_hours' => $durationHours,
                'spent_dspoinc' => $upgradeCost,
                'available_dspoinc_after' => max(0, $availableDspoinc - $upgradeCost),
                'source' => 'updated_existing_row'
            ]
        ]);
    }

    $currentLevel = 1;
    $upgradeCost = calculate_trait_upgrade_cost_dspoinc($currentLevel);

    if ($availableDspoinc < $upgradeCost) {
        json_response([
            'success' => false,
            'error' => 'Not enough available DSPOINC for this trait upgrade',
            'data' => [
                'available_dspoinc' => $availableDspoinc,
                'required_dspoinc' => $upgradeCost
            ]
        ], 409);
    }

    $durationHours = calculate_upgrade_duration_hours($currentLevel);
    $startedAt = gmdate('Y-m-d H:i:s');
    $endsAt = gmdate('Y-m-d H:i:s', time() + ($durationHours * 3600));

    narrrfs_sqlite_begin_immediate($pdo);

    $insertStmt = $pdo->prepare("
        INSERT INTO tbl_nft_trait_upgrades (
            token_id,
            collection,
            trait_type,
            trait_value,
            current_level,
            upgrade_status,
            upgrade_started_at,
            upgrade_ends_at,
            last_completed_at,
            last_owner_user_id,
            ready_claim_notified_at,
            ready_claim_notification_count,
            created_at,
            updated_at
        ) VALUES (?, ?, ?, ?, ?, 'upgrading', ?, ?, NULL, ?, NULL, 0, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
    ");
    $insertStmt->execute([
        $token_id,
        'genesis',
        $trait_type,
        $trait_value,
        $currentLevel,
        $startedAt,
        $endsAt,
        $user_id
    ]);

    $upgradeId = $pdo->lastInsertId();

    record_trait_upgrade_spend(
        $pdo,
        $user_id,
        $upgradeCost,
        'Genesis trait upgrade spend',
        $token_id,
        $trait_type,
        $trait_value
    );

    narrrfs_sqlite_commit($pdo);

    json_response([
        'success' => true,
        'message' => 'Trait upgrade started successfully',
        'data' => [
            'upgrade_id' => $upgradeId,
            'token_id' => $token_id,
            'collection' => 'genesis',
            'trait_type' => $trait_type,
            'trait_value' => $trait_value,
            'current_level' => $currentLevel,
            'next_level' => $currentLevel + 1,
            'upgrade_status' => 'upgrading',
            'upgrade_started_at' => $startedAt,
            'upgrade_ends_at' => $endsAt,
            'duration_hours' => $durationHours,
            'spent_dspoinc' => $upgradeCost,
            'available_dspoinc_after' => max(0, $availableDspoinc - $upgradeCost),
            'source' => 'inserted_new_row'
        ]
    ]);
} catch (Exception $e) {
    if (isset($pdo) && $pdo instanceof PDO && narrrfs_sqlite_in_transaction($pdo)) {
        narrrfs_sqlite_rollback($pdo);
    }

    json_response([
        'success' => false,
        'error' => 'Failed to start NFT trait upgrade',
        'details' => $e->getMessage()
    ], 500);
}
