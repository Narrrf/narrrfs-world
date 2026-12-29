<?php
/**
 * Owned Genesis Selection V1
 *
 * This endpoint is the minimal read-only selection source for the Genesis
 * Player Bootstrap. It exposes only selectable, verified Genesis descriptors
 * for the authenticated session. It never persists a selection.
 */

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

const OWNED_GENESIS_SELECTION_V1_CONTRACT_VERSION = 'owned_genesis_selection_v1';
const OWNED_GENESIS_SELECTION_V1_COLLECTION = 'genesis';

/**
 * Send one minimal selection response and stop execution.
 */
function owned_genesis_selection_v1_response(int $status, string $state, array $data = []): void
{
    http_response_code($status);
    echo json_encode(array_merge([
        'state' => $state,
        'contract_version' => OWNED_GENESIS_SELECTION_V1_CONTRACT_VERSION
    ], $data));
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    owned_genesis_selection_v1_response(405, 'method_not_allowed');
}

$userId = trim((string)($_SESSION['discord_id'] ?? ''));
if ($userId === '') {
    owned_genesis_selection_v1_response(401, 'unauthenticated');
}

try {
    $pdo = getDatabaseConnection();
    // One deferred SQLite read transaction keeps this selection list isolated
    // from writes and makes no permanent selection, Lab, or ownership change.
    $pdo->exec('BEGIN DEFERRED TRANSACTION');

    $stmt = $pdo->prepare("
        SELECT token_id, nft_name, image_url
        FROM tbl_nft_ownership
        WHERE user_id = ?
          AND LOWER(COALESCE(collection, '')) = 'genesis'
          AND COALESCE(is_verified, 0) = 1
        ORDER BY token_id ASC
    ");
    $stmt->execute([$userId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $tokenIds = [];
    foreach ($rows as $r) {
        $tid = trim((string)($r['token_id'] ?? ''));
        if ($tid !== '') {
            $tokenIds[$tid] = $tid;
        }
    }
    $tokenIdList = array_values($tokenIds);
    $abilitiesByToken = [];
    $traitsCountByToken = [];

    if ($tokenIdList !== []) {
        $placeholders = implode(',', array_fill(0, count($tokenIdList), '?'));
        $abStmt = $pdo->prepare("
            SELECT token_id, UPPER(TRIM(ability_key)) AS ability_key, current_level
            FROM tbl_nft_ability_upgrades
            WHERE token_id IN ({$placeholders})
              AND LOWER(COALESCE(collection, '')) = 'genesis'
        ");
        $abStmt->execute($tokenIdList);
        foreach ($abStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $ab) {
            $tid = (string)$ab['token_id'];
            $k = (string)$ab['ability_key'];
            if ($k !== '') {
                $abilitiesByToken[$tid][$k] = max(1, (int)($ab['current_level'] ?? 1));
            }
        }

        $trStmt = $pdo->prepare("
            SELECT token_id, COUNT(*) AS cnt
            FROM tbl_nft_traits
            WHERE token_id IN ({$placeholders})
              AND LOWER(COALESCE(collection, '')) = 'genesis'
            GROUP BY token_id
        ");
        $trStmt->execute($tokenIdList);
        foreach ($trStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $tr) {
            $traitsCountByToken[(string)$tr['token_id']] = (int)($tr['cnt'] ?? 0);
        }
    }

    $pdo->exec('COMMIT');
} catch (Throwable $error) {
    if (isset($pdo)) {
        try {
            $pdo->exec('ROLLBACK');
        } catch (Throwable $rollbackError) {
            // The original read failure determines the safe unavailable state.
        }
    }

    owned_genesis_selection_v1_response(503, 'ownership_verification_unavailable');
}

$genesis = [];
$seenTokenIds = [];
foreach ($rows as $row) {
    $tokenId = trim((string)($row['token_id'] ?? ''));
    if ($tokenId === '' || isset($seenTokenIds[$tokenId])) {
        continue;
    }

    $seenTokenIds[$tokenId] = true;
    $displayName = trim((string)($row['nft_name'] ?? ''));
    $imageUrl = trim((string)($row['image_url'] ?? ''));

    $abilityKeys = ['HP', 'SPEED', 'AIR', 'ATK', 'DEF', 'SPECIAL', 'SPELLS', 'CRAFTING', 'EXPANSION'];
    $abilities = [];
    $abilityPower = 0;
    foreach ($abilityKeys as $ak) {
        $lvl = (int)($abilitiesByToken[$tokenId][$ak] ?? 1);
        $abilities[$ak] = $lvl;
        $abilityPower += $lvl;
    }
    $traitsCount = (int)($traitsCountByToken[$tokenId] ?? 0);

    // Staked and frozen verified Genesis remain selectable: this route does
    // not join or filter on staking, Freezer, Lab, or temporary game state.
    $genesis[] = [
        'token_id' => $tokenId,
        'collection' => OWNED_GENESIS_SELECTION_V1_COLLECTION,
        'display_name' => $displayName !== '' ? $displayName : ('Genesis Mouse #' . $tokenId),
        'image_url' => $imageUrl !== '' ? $imageUrl : null,
        'abilities' => $abilities,
        'traits_count' => $traitsCount,
        'ability_power' => $abilityPower,
    ];
}

owned_genesis_selection_v1_response(200, $genesis === [] ? 'no_verified_genesis' : 'verified_genesis_available', [
    'genesis' => $genesis
]);
