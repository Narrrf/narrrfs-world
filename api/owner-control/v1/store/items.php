<?php
declare(strict_types=1);

define('NARRRFS_SESSION_READ_ONLY', true);

require_once __DIR__ . '/../../../config/admin-authorization.php';

narrrfs_require_admin_request('owner_control.store_management.read.v1');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) === 'HEAD') {
    exit;
}

require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../lib/owner-store-management-v1.php';

$db = null;
try {
    $databasePath = getDatabasePath();
    if (!is_file($databasePath) || !is_readable($databasePath)) {
        throw new RuntimeException('Database unavailable.');
    }

    $db = new SQLite3($databasePath, SQLITE3_OPEN_READONLY);
    if (!$db->exec('PRAGMA query_only = ON')) {
        throw new RuntimeException('Read-only enforcement unavailable.');
    }

    $result = narrrfs_owner_store_list($db, $_GET);
    echo json_encode([
        'success' => true,
        'capability' => 'owner_control_store_management_read',
        'version' => 1,
        'mode' => 'read_only',
        'writes' => false,
    ] + $result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
} catch (OwnerStoreManagementException $e) {
    http_response_code($e->status);
    echo json_encode(['success' => false, 'error' => $e->publicCode], JSON_UNESCAPED_SLASHES);
} catch (Throwable) {
    error_log('[OWNER CONTROL] Store management read unavailable.');
    http_response_code(503);
    echo json_encode(['success' => false, 'error' => 'store_management_unavailable'], JSON_UNESCAPED_SLASHES);
} finally {
    if ($db instanceof SQLite3) {
        $db->close();
    }
}
