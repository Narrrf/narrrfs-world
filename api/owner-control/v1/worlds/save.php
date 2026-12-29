<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../config/admin-authorization.php';

$actor = narrrfs_require_admin_request('owner_control.world_foundry.save.v1');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../lib/owner-world-blueprints-v1.php';

$db = null;
try {
    $raw = (string)file_get_contents('php://input', false, null, 0, NARRRFS_WORLD_BLUEPRINT_MAX_JSON_BYTES + 8192);
    if (strlen($raw) > NARRRFS_WORLD_BLUEPRINT_MAX_JSON_BYTES + 4096) {
        throw new OwnerWorldBlueprintException(413, 'request_too_large');
    }
    $input = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
    if (!is_array($input)) {
        throw new JsonException('Invalid JSON body.');
    }

    $db = new SQLite3(getDatabasePath(), SQLITE3_OPEN_READWRITE);
    $result = narrrfs_owner_world_save($db, $input, $actor);
    echo json_encode([
        'success' => true,
        'capability' => 'owner_control_world_foundry_save',
        'version' => 1,
        'writes' => true,
    ] + $result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
} catch (JsonException) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_request'], JSON_UNESCAPED_SLASHES);
} catch (OwnerWorldBlueprintException $e) {
    http_response_code($e->status);
    echo json_encode(['success' => false, 'error' => $e->publicCode], JSON_UNESCAPED_SLASHES);
} catch (Throwable) {
    error_log('[OWNER CONTROL] World Foundry blueprint save failed');
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'world_blueprint_save_unavailable'], JSON_UNESCAPED_SLASHES);
} finally {
    if ($db instanceof SQLite3) {
        $db->close();
    }
}
