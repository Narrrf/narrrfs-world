<?php
declare(strict_types=1);

/**
 * Public Read-Only 3D World Blueprints Delivery Endpoint (blueprint_schema_v1).
 *
 * Serves ONLY published (is_published = 1) blueprints from tbl_threejs_world_blueprints
 * using SQLITE3_OPEN_READONLY + PRAGMA query_only = ON. No session cookie or write
 * access is required or opened.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method === 'HEAD') {
    exit;
}
if ($method !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'method_not_allowed'], JSON_UNESCAPED_SLASHES);
    exit;
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../lib/owner-world-blueprints-v1.php';

$db = null;
try {
    $databasePath = getDatabasePath();
    if (!is_file($databasePath) || !is_readable($databasePath)) {
        echo json_encode([
            'success' => true,
            'schema_version' => NARRRFS_WORLD_BLUEPRINT_SCHEMA_VERSION,
            'blueprints' => [],
        ], JSON_UNESCAPED_SLASHES);
        exit;
    }

    $db = new SQLite3($databasePath, SQLITE3_OPEN_READONLY);
    if (!$db->exec('PRAGMA query_only = ON')) {
        throw new RuntimeException('Read-only enforcement unavailable.');
    }

    $levelParam = isset($_GET['level']) && is_string($_GET['level']) ? $_GET['level'] : null;
    $result = narrrfs_public_world_published_list($db, $levelParam);

    echo json_encode([
        'success' => true,
        'schema_version' => NARRRFS_WORLD_BLUEPRINT_SCHEMA_VERSION,
        'blueprints' => $result['blueprints'],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
} catch (OwnerWorldBlueprintException $e) {
    http_response_code($e->status);
    echo json_encode(['success' => false, 'error' => $e->publicCode], JSON_UNESCAPED_SLASHES);
} catch (Throwable) {
    error_log('[THREEJS WORLD BLUEPRINTS] Public read-only delivery fallback');
    echo json_encode([
        'success' => true,
        'schema_version' => NARRRFS_WORLD_BLUEPRINT_SCHEMA_VERSION,
        'blueprints' => [],
    ], JSON_UNESCAPED_SLASHES);
} finally {
    if ($db instanceof SQLite3) {
        $db->close();
    }
}
