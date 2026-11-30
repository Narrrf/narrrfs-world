<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config/admin-authorization.php';
$actor = narrrfs_require_admin_request('owner_control.partner_management.save.v1');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/owner-partner-management-v1.php';

$db = null;
try {
    $input = json_decode((string)file_get_contents('php://input'), true, 16, JSON_THROW_ON_ERROR);
    if (!is_array($input)) throw new JsonException('Invalid JSON body.');
    $db = new SQLite3(getDatabasePath(), SQLITE3_OPEN_READWRITE);
    $result = narrrfs_owner_partner_save($db, $input, $actor);
    echo json_encode([
        'success' => true, 'capability' => 'owner_control_partner_management_save',
        'version' => 1, 'writes' => true,
    ] + $result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
} catch (JsonException) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_request']);
} catch (OwnerPartnerManagementException $e) {
    http_response_code($e->status);
    echo json_encode(['success' => false, 'error' => $e->publicCode]);
} catch (Throwable) {
    error_log('[OWNER CONTROL] Partner save unavailable.');
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'partner_save_unavailable']);
} finally {
    if ($db instanceof SQLite3) $db->close();
}
