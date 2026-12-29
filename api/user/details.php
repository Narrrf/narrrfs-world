<?php
session_start();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$userId = $_GET['user_id'] ?? '';
if (!$userId && isset($_SESSION['discord_id'])) {
    $userId = $_SESSION['discord_id'];
}

// Handle legacy LOCAL_TEST_DISCORD string for local development
$isLocal = $_SERVER['HTTP_HOST'] === 'localhost' || strpos($_SERVER['HTTP_HOST'], '127.0.0.1') !== false;
if ($isLocal && $userId === 'LOCAL_TEST_DISCORD') {
    // Convert to Narrrf's actual Discord ID for local testing
    $userId = '328601656659017732';
}

if (empty($userId)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'User ID required and no active session found.'
    ]);
    exit;
}

$isProduction = strpos($_SERVER['HTTP_HOST'] ?? '', 'narrrfs.world') !== false;
$dbPath = $isProduction
    ? '/var/www/html/db/narrrf_world.sqlite'
    : __DIR__ . '/../../db/narrrf_world.sqlite';

try {
    $db = new PDO("sqlite:$dbPath");
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Database connection failed'
    ]);
    exit;
}

try {
    $userStmt = $db->prepare("SELECT discord_id, username, avatar_url, created_at FROM tbl_users WHERE discord_id = ?");
    $userStmt->execute([$userId]);
    $user = $userStmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'error' => 'User not found'
        ]);
        exit;
    }

    // Query balance from tbl_user_scores (user_id field contains Discord ID)
    $balanceStmt = $db->prepare("SELECT COALESCE(SUM(score), 0) AS total FROM tbl_user_scores WHERE user_id = ?");
    $balanceStmt->execute([$userId]);
    $balanceRow = $balanceStmt->fetch(PDO::FETCH_ASSOC);
    $balance = (int)($balanceRow['total'] ?? 0);

    // Fail-closed frozen stake check: missing tbl_dspoinc_stakes or query failure throws into 500 handler
    $frozenStmt = $db->prepare("SELECT COALESCE(SUM(amount), 0) AS frozen_balance FROM tbl_dspoinc_stakes WHERE user_id = ? AND status = 'active'");
    $frozenStmt->execute([$userId]);
    $frozenRow = $frozenStmt->fetch(PDO::FETCH_ASSOC);
    $frozenBalance = (int)($frozenRow['frozen_balance'] ?? 0);
    $availableBalance = max(0, $balance - $frozenBalance);

    // Admin God Mode policy:
    // - Local dev requires Windows non-Render runtime, loopback REMOTE_ADDR, and no proxy forwarding headers
    // - Production requires verified PHP Discord session matching the queried user in the 2-admin allowlist
    $godModeAdminIds = [
        '328601656659017732', // Narrrf (Owner)
        '1224428436928594015', // Justme (Game Tester)
    ];
    $remoteAddr = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
    $hasProxyHeaders = !empty($_SERVER['HTTP_X_FORWARDED_FOR']) || !empty($_SERVER['HTTP_CF_CONNECTING_IP']) || !empty($_SERVER['HTTP_X_REAL_IP']);
    $isLocalRuntime = (PHP_OS_FAMILY === 'Windows') && (getenv('RENDER') === false) && !$isProduction && !$hasProxyHeaders && in_array($remoteAddr, ['127.0.0.1', '::1'], true);
    $sessionDiscordId = trim((string)($_SESSION['discord_id'] ?? ''));
    $isAllowlistedSession = false;
    if ($sessionDiscordId !== '' && hash_equals($sessionDiscordId, (string)$user['discord_id'])) {
        foreach ($godModeAdminIds as $allowedId) {
            if (hash_equals($allowedId, $sessionDiscordId)) {
                $isAllowlistedSession = true;
                break;
            }
        }
    }
    $godModeAllowed = $isLocalRuntime || $isAllowlistedSession;
    
    // Debug logging for local development
    if ($isLocal) {
        error_log("🔍 [DETAILS API] User balance query: userId=$userId, balance=$balance, frozen=$frozenBalance, available=$availableBalance");
    }

    $rolesStmt = $db->prepare("SELECT role_name FROM tbl_user_roles WHERE user_id = ?");
    $rolesStmt->execute([$userId]);
    $roles = $rolesStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

    $traitsStmt = $db->prepare("SELECT trait FROM tbl_user_traits WHERE user_id = ?");
    $traitsStmt->execute([$userId]);
    $traits = $traitsStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

    echo json_encode([
        'success' => true,
        'user' => [
            'discord_id' => $user['discord_id'],
            'username' => $user['username'],
            'avatar_url' => $user['avatar_url'] ?? '',
            'member_since' => $user['created_at'] ?? '',
            'balance' => $balance,
            'total_balance' => $balance,
            'frozen_balance' => $frozenBalance,
            'available_balance' => $availableBalance,
            'god_mode_allowed' => $godModeAllowed,
            'roles' => $roles,
            'traits' => $traits
        ]
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Failed to load user details'
    ]);
}