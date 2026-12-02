<?php
declare(strict_types=1);

// Fixed owner-only database metadata. No table contents, arbitrary SQL, or writes.
define('NARRRFS_SESSION_READ_ONLY', true);
require_once __DIR__ . '/../../config/admin-authorization.php';
narrrfs_require_admin_request('owner_control.database_overview.read.v1');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) === 'HEAD') {
    exit;
}

try {
    require_once __DIR__ . '/../../config/database.php';
    require_once __DIR__ . '/../../lib/owner-database-overview-v1.php';

    $overview = narrrfs_owner_database_overview_v1(getDatabasePath());
    echo json_encode([
        'success' => true,
        'capability' => 'owner_control_database_overview',
        'version' => 1,
        'mode' => 'read_only',
        'writes' => false,
        'snapshot_download_enabled' => getenv('NARRRFS_OWNER_DATABASE_DOWNLOAD_ENABLED') === '1',
        'overview' => $overview,
    ], JSON_UNESCAPED_SLASHES);
} catch (Throwable $error) {
    error_log('[OWNER CONTROL] Database overview unavailable: ' . $error->getMessage());
    http_response_code(503);
    echo json_encode(['success' => false, 'error' => 'database_overview_unavailable'], JSON_UNESCAPED_SLASHES);
}
