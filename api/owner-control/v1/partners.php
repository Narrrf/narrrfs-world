<?php
declare(strict_types=1);

define('NARRRFS_SESSION_READ_ONLY', true);
require_once __DIR__ . '/../../config/admin-authorization.php';
narrrfs_require_admin_request('owner_control.partner_management.read.v1');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) === 'HEAD') exit;

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/owner-partner-management-v1.php';
$db = null;
try {
    $path = getDatabasePath();
    if (!is_file($path) || !is_readable($path)) throw new RuntimeException('Database unavailable.');
    $db = new SQLite3($path, SQLITE3_OPEN_READONLY);
    if (!$db->exec('PRAGMA query_only = ON')) throw new RuntimeException('Read-only enforcement unavailable.');
    $result = narrrfs_owner_partner_list($db, $_GET);
    $intake = (($_GET['include_intake'] ?? '') === '1') ? narrrfs_partner_intake_list($db) : [];
    echo json_encode([
        'success' => true, 'capability' => 'owner_control_partner_management_read',
        'version' => 1, 'writes' => false,
    ] + $result + $intake, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
} catch (OwnerPartnerManagementException $e) {
    http_response_code($e->status);
    echo json_encode(['success' => false, 'error' => $e->publicCode]);
} catch (Throwable) {
    error_log('[OWNER CONTROL] Partner read unavailable.');
    http_response_code(503);
    echo json_encode(['success' => false, 'error' => 'partner_management_unavailable']);
} finally {
    if ($db instanceof SQLite3) $db->close();
}
