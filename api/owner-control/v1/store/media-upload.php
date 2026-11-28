<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../config/admin-authorization.php';

narrrfs_require_admin_request('owner_control.store_management.media_upload.v1');

require_once __DIR__ . '/../../../lib/owner-store-management-v1.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

try {
    $imageUrl = narrrfs_owner_store_media_upload(is_array($_FILES['image'] ?? null) ? $_FILES['image'] : []);
    echo json_encode([
        'success' => true,
        'capability' => 'owner_control_store_management_media_upload',
        'version' => 1,
        'writes' => true,
        'database_writes' => false,
        'image_url' => $imageUrl,
    ], JSON_UNESCAPED_SLASHES);
} catch (OwnerStoreManagementException $e) {
    http_response_code($e->status);
    echo json_encode(['success' => false, 'error' => $e->publicCode], JSON_UNESCAPED_SLASHES);
} catch (Throwable $error) {
    error_log('[OWNER CONTROL] Store media upload unavailable: ' . $error->getMessage());
    http_response_code(503);
    echo json_encode(['success' => false, 'error' => 'store_media_unavailable'], JSON_UNESCAPED_SLASHES);
}
