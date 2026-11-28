<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../config/admin-authorization.php';

narrrfs_require_admin_request('owner_control.genetic_catalog_manager.asset_upload.v1');

require_once __DIR__ . '/../../../lib/owner-genetic-catalog-v1.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

try {
    $traitType = (string)($_POST['trait_type'] ?? '');
    $assetKind = (string)($_POST['asset_kind'] ?? '');
    $slugHint = isset($_POST['slug']) && is_string($_POST['slug']) ? $_POST['slug'] : null;
    $file = is_array($_FILES['asset'] ?? null) ? $_FILES['asset'] : [];

    $uploaded = narrrfs_owner_genetic_asset_upload($file, $traitType, $assetKind, $slugHint);
    echo json_encode([
        'success' => true,
        'capability' => 'owner_control_genetic_catalog_asset_upload',
        'version' => 1,
        'writes' => true,
        'database_writes' => false,
    ] + $uploaded, JSON_UNESCAPED_SLASHES);
} catch (OwnerGeneticCatalogException $e) {
    http_response_code($e->status);
    echo json_encode(['success' => false, 'error' => $e->publicCode], JSON_UNESCAPED_SLASHES);
} catch (Throwable $error) {
    error_log('[OWNER CONTROL] Genetic asset upload unavailable: ' . $error->getMessage());
    http_response_code(503);
    echo json_encode(['success' => false, 'error' => 'genetic_asset_unavailable'], JSON_UNESCAPED_SLASHES);
}
