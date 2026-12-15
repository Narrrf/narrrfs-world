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
    $action = (string)($input['action'] ?? '');
    if ($action === 'set_intake_enabled') {
        $enabled = narrrfs_owner_partner_bool($input['enabled'] ?? false, 'enabled') === 1;
        $intake = narrrfs_partner_intake_set_enabled($db, $enabled, $actor);
        echo json_encode([
            'success' => true, 'capability' => 'owner_control_partner_management_save',
            'version' => 1, 'writes' => true,
        ] + $intake, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($action === 'update_submission_status') {
        $sid = filter_var($input['submission_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $pid = isset($input['approved_partner_id']) ? filter_var($input['approved_partner_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : null;
        if (!is_int($sid)) throw new OwnerPartnerManagementException(400, 'invalid_submission_id');
        $updated = narrrfs_partner_intake_set_status($db, $sid, (string)($input['status'] ?? ''), is_int($pid) ? $pid : null);
        echo json_encode([
            'success' => true, 'capability' => 'owner_control_partner_management_save',
            'version' => 1, 'writes' => true,
        ] + $updated, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }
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
