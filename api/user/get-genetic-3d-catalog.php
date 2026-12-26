<?php
/**
 * Read-only Genetic 3D Catalog endpoint for Cheese Temple Level 2 Gallery.
 * Returns active, visible Genetic Catalog items and their linked 3D .glb paths.
 */

declare(strict_types=1);

error_reporting(0);
ini_set('display_errors', '0');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

require_once __DIR__ . '/../config/database.php';

try {
    $path = getDatabasePath();
    if (!is_file($path)) throw new RuntimeException('catalog unavailable');
    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY,
    ]);
    $pdo->exec('PRAGMA query_only = ON');
    $pdo->exec('BEGIN DEFERRED TRANSACTION');

    $stmt = $pdo->query("
        SELECT
            catalog_id,
            trait_type,
            trait_value,
            display_title,
            rarity_tier,
            is_active,
            is_visible,
            image_type,
            image_path,
            preview_path
        FROM tbl_genetic_trait_catalog
        ORDER BY trait_type ASC, display_title ASC, catalog_id ASC
        LIMIT 501
    ");
    $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

    $pdo->exec('COMMIT');
    if (count($rows) > 500) throw new RuntimeException('catalog exceeds gallery limit');

    $activeItems = [];
    $disabledItems = [];
    foreach ($rows as $row) {
        $isActive = (int)($row['is_active'] ?? 1) === 1;
        $isVisible = (int)($row['is_visible'] ?? 1) === 1;
        if ($isActive && $isVisible) {
            $activeItems[] = $row;
        } else {
            $disabledItems[] = $row;
        }
    }

    echo json_encode([
        'success' => true,
        'items' => $activeItems,
        'disabled_items' => $disabledItems,
        'count' => count($activeItems),
        'disabled_count' => count($disabledItems)
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    if (isset($pdo)) {
        try {
            $pdo->exec('ROLLBACK');
        } catch (Throwable $ignored) {
        }
    }
    http_response_code(503);
    echo json_encode([
        'success' => false,
        'error' => 'Genetic 3D catalog temporarily unavailable'
    ]);
}
