<?php
declare(strict_types=1);

// Owner-only snapshot delivery. The runtime database is never streamed directly.
define('NARRRFS_SESSION_READ_ONLY', true);
require_once __DIR__ . '/../../config/admin-authorization.php';
narrrfs_require_admin_request('owner_control.database_download.read.v1');

header('Cache-Control: no-store, private, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Cross-Origin-Resource-Policy: same-origin');

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) === 'HEAD') {
    exit;
}

$snapshotPath = null;
try {
    require_once __DIR__ . '/../../config/database.php';
    require_once __DIR__ . '/../../lib/owner-database-overview-v1.php';

    $snapshotPath = tempnam(sys_get_temp_dir(), 'narrrfs-owner-db-');
    if ($snapshotPath === false) {
        throw new RuntimeException('Snapshot unavailable.');
    }
    @chmod($snapshotPath, 0600);

    $snapshot = narrrfs_owner_database_snapshot_v1(getDatabasePath(), $snapshotPath);
    $filename = 'narrrfs-owner-snapshot-' . gmdate('Ymd-His') . '.sqlite';

    header('Content-Type: application/vnd.sqlite3');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . $snapshot['size_bytes']);

    if (readfile($snapshotPath) === false) {
        throw new RuntimeException('Snapshot unavailable.');
    }
} catch (Throwable $error) {
    error_log('[OWNER CONTROL] Database snapshot unavailable: ' . $error->getMessage());
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(503);
        echo json_encode(['success' => false, 'error' => 'database_snapshot_unavailable'], JSON_UNESCAPED_SLASHES);
    }
} finally {
    if (is_string($snapshotPath) && is_file($snapshotPath)) {
        @unlink($snapshotPath);
    }
}
