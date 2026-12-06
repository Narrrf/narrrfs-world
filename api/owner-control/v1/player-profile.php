<?php
declare(strict_types=1);
// Owner Control Player Profile Center V2: account, verified Genesis, inventory,
// Genetic Item and slot visibility. SELECT-only views are not authority.
define('NARRRFS_SESSION_READ_ONLY', true);
require_once __DIR__ . '/../../config/admin-authorization.php';
narrrfs_require_admin_request('owner_control.profile_read.v1');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) === 'HEAD') { exit; }
$userId = $_GET['user_id'] ?? null;
if (!is_string($userId) || preg_match('/^\d{17,20}$/D', $userId) !== 1) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_user_id']);
    exit;
}
$db = null;
try {
    require_once __DIR__ . '/../../config/database.php';
    $path = getDatabasePath();
    if (!is_file($path)) { throw new RuntimeException('Database unavailable.'); }
    $db = new SQLite3($path, SQLITE3_OPEN_READONLY);
    $db->enableExceptions(true);
    $db->busyTimeout(5000);
    if (!$db->exec('PRAGMA query_only = ON')) { throw new RuntimeException('Read-only enforcement failed.'); }

    require_once __DIR__ . '/../../lib/owner-player-profile-v2.php';
    $profile = narrrfs_owner_player_profile_v2($db, $userId);
    if ($profile === null) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'player_not_found']);
        exit;
    }
    // Local sandbox only. This optional read must never alter or replace the
    // authoritative profile and must not make it fail if the preview is off.
    if (PHP_OS_FAMILY === 'Windows') {
        try {
            require_once __DIR__ . '/../../lib/mouse-missions-http.php';
            require_once __DIR__ . '/../../lib/holder-sync-service-v1.php';
            $preview = mm_preview_settings();
            $sandbox = mm_open($preview['db_path']);
            $sandbox->exec('PRAGMA query_only=ON');
            $profile['holder_preview'] = ['wallets'=>holder_sync_status($sandbox,$userId)];
        } catch (Throwable $previewError) {
            // Preview unavailable; the existing owner profile remains usable.
        }
    }
    echo json_encode([
        'success' => true,
        'capability' => 'owner_control_player_profile',
        'version' => 2,
        'mode' => 'read_only',
        'writes' => false,
    ] + $profile, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    error_log('[OWNER CONTROL] player profile unavailable: ' . $error->getMessage());
    http_response_code(503);
    echo json_encode(['success' => false, 'error' => 'profile_unavailable']);
} finally {
    if ($db instanceof SQLite3) { $db->close(); }
}
