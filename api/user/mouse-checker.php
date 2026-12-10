<?php
declare(strict_types=1);

/**
 * Public read-only Genesis Mouse Checker API.
 * Looks up a Genesis mouse by NFT number (e.g. 900, #900) or Mint Address (token_id)
 * and returns public progression stats + First-1K Freezer cohort status.
 * Never exposes owner wallets, Discord IDs, or personal data.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'method_not_allowed']);
    exit;
}

$rawQuery = trim((string)($_GET['q'] ?? ''));
$rawQuery = ltrim($rawQuery, '#');
if ($rawQuery === '' || !preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $rawQuery)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_query']);
    exit;
}

$cohortFile = __DIR__ . '/../config/genesis-first-1k-cohort.php';
if (!is_file($cohortFile)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'cohort_unavailable']);
    exit;
}

$cohortJson = require $cohortFile;
$cohortByToken = [];
$cohortByNumber = [];
foreach (($cohortJson['tokens'] ?? []) as $entry) {
    $tid = (string)($entry['token_id'] ?? '');
    if ($tid === '') continue;
    $cohortByToken[$tid] = $entry;
    if (isset($entry['number']) && is_int($entry['number'])) {
        $cohortByNumber[(string)$entry['number']] = $entry;
    }
}

// A mint can itself contain only Base58 digits; long addresses are not NFT numbers.
$isNumeric = ctype_digit($rawQuery) && strlen($rawQuery) < 32;
$expectedNftName = $isNumeric ? 'NarrrfsWorldGenesis' . $rawQuery : $rawQuery;

$tokenId = null;
$cohortEntry = null;
if ($isNumeric && isset($cohortByNumber[$rawQuery])) {
    $cohortEntry = $cohortByNumber[$rawQuery];
    $tokenId = $cohortEntry['token_id'];
} elseif (isset($cohortByToken[$rawQuery])) {
    $cohortEntry = $cohortByToken[$rawQuery];
    $tokenId = $cohortEntry['token_id'];
}

try {
    require_once __DIR__ . '/../config/database.php';
    $pdo = new PDO('sqlite:' . getDatabasePath(), null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY,
    ]);
    $pdo->exec('PRAGMA query_only=ON; PRAGMA busy_timeout=1500;');

    $ownership = null;
    if ($tokenId !== null) {
        $stmt = $pdo->prepare("SELECT ownership_id, token_id, nft_name, image_url FROM tbl_nft_ownership WHERE token_id = ? AND LOWER(collection) = 'genesis' ORDER BY is_verified DESC, ownership_id DESC LIMIT 1");
        $stmt->execute([$tokenId]);
        $ownership = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } else {
        $stmt = $pdo->prepare("SELECT ownership_id, token_id, nft_name, image_url FROM tbl_nft_ownership WHERE LOWER(collection) = 'genesis' AND (token_id = ? OR LOWER(nft_name) = LOWER(?)) ORDER BY is_verified DESC, ownership_id DESC LIMIT 1");
        $stmt->execute([$rawQuery, $expectedNftName]);
        $ownership = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($ownership) {
            $tokenId = (string)$ownership['token_id'];
            $cohortEntry = $cohortByToken[$tokenId] ?? null;
        }
    }

    $onChainFallback = null;
    $providerFailed = false;
    $providerAvailable = false;
    $lookupIncomplete = false;
    if ($tokenId === null) {
        $heliusKey = getenv('HELIUS_API_KEY');
        if (!is_string($heliusKey) || $heliusKey === '') {
            $kf = __DIR__ . '/../config/helius-api-key.php';
            if (is_file($kf)) { require $kf; $heliusKey = $HELIUS_API_KEY ?? ''; }
        }
        if (is_string($heliusKey) && $heliusKey !== '' && $heliusKey !== 'YOUR_HELIUS_API_KEY_HERE' && function_exists('curl_init')) {
            $providerAvailable = true;
            $collectionAddr = 'AtJCkW4as31C7cF4zQbZdvTt488ejUuacgynZpohVmML';
            $rpcCall = static function (string $method, array $params) use ($heliusKey, &$providerFailed): ?array {
                $ch = curl_init('https://mainnet.helius-rpc.com/?api-key=' . rawurlencode($heliusKey));
                curl_setopt_array($ch, [
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => json_encode(['jsonrpc' => '2.0', 'id' => 'mc-1', 'method' => $method, 'params' => $params]),
                    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_CONNECTTIMEOUT => 5,
                    CURLOPT_TIMEOUT => 12,
                ]);
                $raw = curl_exec($ch);
                $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                curl_close($ch);
                if (!is_string($raw) || $code !== 200) { $providerFailed = true; return null; }
                $j = json_decode($raw, true);
                if (!is_array($j['result'] ?? null)) { $providerFailed = true; return null; }
                return $j['result'];
            };

            $asset = null;
            if (!$isNumeric && strlen($rawQuery) >= 32) {
                $res = $rpcCall('getAsset', ['id' => $rawQuery]);
                if ($res && ($res['id'] ?? '') === $rawQuery && empty($res['burnt'])) {
                    foreach (($res['grouping'] ?? []) as $grp) {
                        if (($grp['group_key'] ?? '') === 'collection' && ($grp['group_value'] ?? '') === $collectionAddr) {
                            $asset = $res;
                            break;
                        }
                    }
                }
            } else {
                // Scan newest page(s) via getAssetsByGroup for newly minted #number
                for ($pg = 1; $pg <= 3 && !$asset; $pg++) {
                    $res = $rpcCall('getAssetsByGroup', [
                        'groupKey' => 'collection',
                        'groupValue' => $collectionAddr,
                        'page' => $pg,
                        'limit' => 1000,
                        'displayOptions' => ['showUnverifiedCollections' => false],
                    ]);
                    $items = $res['items'] ?? [];
                    if ($providerFailed) break;
                    if (!is_array($items) || !array_is_list($items) || count($items) > 1000) { $providerFailed = true; break; }
                    foreach ($items as $item) {
                        if (!empty($item['burnt'])) continue;
                        $inGenesis = false;
                        foreach (($item['grouping'] ?? []) as $group) {
                            if (($group['group_key'] ?? '') === 'collection' && ($group['group_value'] ?? '') === $collectionAddr) { $inGenesis = true; break; }
                        }
                        if (!$inGenesis) continue;
                        $nm = trim((string)($item['content']['metadata']['name'] ?? ''));
                        if (strcasecmp($nm, $expectedNftName) === 0 || ($isNumeric && preg_match('/(?:^|#|Genesis)' . preg_quote($rawQuery, '/') . '\z/i', $nm))) {
                            $asset = $item;
                            break;
                        }
                    }
                    if (count($items) < 1000) break;
                    if ($pg === 3 && !$asset) $lookupIncomplete = true;
                }
            }

            if ($asset) {
                $tokenId = (string)$asset['id'];
                $cohortEntry = $cohortByToken[$tokenId] ?? null;
                $onChainFallback = $asset;
            }
        }
    }

    if ($tokenId === null) {
        if ($lookupIncomplete) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'lookup_incomplete']);
            exit;
        }
        if (!$providerAvailable || $providerFailed) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'lookup_provider_unavailable']);
            exit;
        }
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'mouse_not_found']);
        exit;
    }

    $isFirst1k = $cohortEntry !== null;
    $nftName = (string)($ownership['nft_name'] ?? $cohortEntry['name'] ?? ($onChainFallback['content']['metadata']['name'] ?? $expectedNftName));
    $imageUrl = (string)($ownership['image_url'] ?? ($onChainFallback['content']['links']['image'] ?? ($onChainFallback['content']['files'][0]['uri'] ?? '')));

    // Custom name (if any holder named it)
    $nameStmt = $pdo->prepare("SELECT custom_name FROM tbl_nft_custom_names WHERE token_id = ? AND LOWER(collection) = 'genesis' AND TRIM(custom_name) <> '' ORDER BY rowid DESC LIMIT 1");
    $nameStmt->execute([$tokenId]);
    $customName = (string)($nameStmt->fetchColumn() ?: '');

    // Freezer status (check if currently frozen without exposing user_id)
    $freezeStmt = $pdo->prepare("SELECT 1 FROM tbl_genesis_nft_stakes WHERE token_id = ? AND LOWER(status) IN ('active','frozen') LIMIT 1");
    $freezeStmt->execute([$tokenId]);
    $isFrozen = (bool)$freezeStmt->fetchColumn();

    // Genesis traits + upgraded levels
    $traits = [];
    if (!empty($ownership['ownership_id'])) {
        $tStmt = $pdo->prepare("SELECT t.trait_type, t.trait_value, COALESCE(u.current_level, 1) AS current_level FROM tbl_nft_traits t LEFT JOIN tbl_nft_trait_upgrades u ON u.token_id = t.token_id AND LOWER(u.collection) = 'genesis' AND u.trait_type = t.trait_type AND u.trait_value = t.trait_value WHERE t.ownership_id = ?");
        $tStmt->execute([(int)$ownership['ownership_id']]);
        $traits = $tStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } elseif ($onChainFallback && is_array($onChainFallback['content']['metadata']['attributes'] ?? null)) {
        foreach ($onChainFallback['content']['metadata']['attributes'] as $attr) {
            $tt = trim((string)($attr['trait_type'] ?? ''));
            $tv = trim((string)($attr['value'] ?? ''));
            if ($tt !== '' && $tv !== '') {
                $traits[] = ['trait_type' => $tt, 'trait_value' => $tv, 'current_level' => 1];
            }
        }
    }

    $multipliers = ['special' => 2.2, 'accessories' => 2.0, 'outfit' => 1.8, 'background' => 1.6];
    $highestTrait = 1;
    $weightedTraitPower = 0.0;
    $background = '';
    foreach ($traits as &$tr) {
        $tr['current_level'] = max(1, (int)$tr['current_level']);
        $highestTrait = max($highestTrait, $tr['current_level']);
        $k = strtolower(trim((string)$tr['trait_type']));
        if ($k === 'background' && $background === '') {
            $background = (string)$tr['trait_value'];
        }
        $weightedTraitPower += $tr['current_level'] * ($multipliers[$k] ?? 1.0);
    }
    unset($tr);

    // Order specialty traits first
    usort($traits, static function (array $a, array $b): int {
        $rank = ['special' => 1, 'accessories' => 2, 'outfit' => 3, 'background' => 4];
        $ra = $rank[strtolower(trim((string)$a['trait_type']))] ?? 9;
        $rb = $rank[strtolower(trim((string)$b['trait_type']))] ?? 9;
        if ($ra !== $rb) return $ra <=> $rb;
        return $b['current_level'] <=> $a['current_level'];
    });

    // All 9 abilities (base Lv 1)
    $abilities = ['HP' => 1, 'SPEED' => 1, 'AIR' => 1, 'ATK' => 1, 'DEF' => 1, 'SPECIAL' => 1, 'SPELLS' => 1, 'CRAFTING' => 1, 'EXPANSION' => 1];
    $aStmt = $pdo->prepare("SELECT ability_key, MAX(current_level) AS lvl FROM tbl_nft_ability_upgrades WHERE token_id = ? AND LOWER(collection) = 'genesis' GROUP BY ability_key");
    $aStmt->execute([$tokenId]);
    foreach ($aStmt->fetchAll(PDO::FETCH_ASSOC) as $ar) {
        $k = strtoupper(trim((string)$ar['ability_key']));
        if (isset($abilities[$k])) {
            $abilities[$k] = max(1, (int)$ar['lvl']);
        }
    }

    $abilityAboveBase = 0;
    foreach ($abilities as $lvl) {
        $abilityAboveBase += max(0, $lvl - 1);
    }
    $weightedTraitInt = (int)round($weightedTraitPower);
    $mousepower = 100 + ($weightedTraitInt * 5) + ($abilityAboveBase * 3);

    echo json_encode([
        'success' => true,
        'mouse'   => [
            'token_id'             => $tokenId,
            'nft_name'             => $nftName,
            'custom_name'          => $customName !== '' ? $customName : null,
            'background'           => $background !== '' ? $background : 'Unknown',
            'image_url'            => $imageUrl,
            'is_first_1k'          => $isFirst1k,
            'is_frozen'            => $isFrozen,
            'in_local_db'          => $ownership !== null,
            'highest_trait'        => $highestTrait,
            'weighted_trait_power' => $weightedTraitInt,
            'hp_level'             => $abilities['HP'],
            'ability_total'        => $abilityAboveBase,
            'mousepower'           => $mousepower,
            'traits'               => $traits,
            'abilities'            => $abilities,
        ],
    ], JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'lookup_failed']);
}
