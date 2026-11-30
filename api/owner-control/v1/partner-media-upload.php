<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/admin-authorization.php';
$actor = narrrfs_require_admin_request('owner_control.partner_management.media_upload.v1');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/owner-partner-management-v1.php';

$db = null;
$createdPath = null;
try {
    $id = filter_input(INPUT_POST, 'partner_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $expected = $_POST['expected_fingerprint'] ?? null;
    $key = $_POST['idempotency_key'] ?? null;
    $slot = $_POST['slot'] ?? null;
    if (!is_int($id) || !is_string($expected) || !is_string($key) || !is_string($slot)) {
        throw new OwnerPartnerManagementException(400, 'invalid_request');
    }

    $db = new SQLite3(getDatabasePath(), SQLITE3_OPEN_READWRITE);
    $current = narrrfs_owner_partner_fetch($db, $id);
    if (!$current) throw new OwnerPartnerManagementException(404, 'partner_not_found');
    $public = narrrfs_owner_partner_public($current);
    if (!hash_equals($public['edit_fingerprint'], $expected)) {
        throw new OwnerPartnerManagementException(409, 'version_conflict');
    }

    $filename = narrrfs_owner_partner_store_media(
        is_array($_FILES['media'] ?? null) ? $_FILES['media'] : [],
        $slot
    );
    $createdPath = narrrfs_owner_partner_media_directory() . DIRECTORY_SEPARATOR . $filename;
    $input = [
        'id' => $id, 'expected_fingerprint' => $expected, 'idempotency_key' => $key,
        'partner_name' => $public['partner_name'], 'partner_slug' => $public['partner_slug'],
        'short_description' => $public['short_description'], 'long_description' => $public['long_description'],
        'partner_type' => $public['partner_type'], 'discord_url' => $public['discord_url'],
        'twitter_url' => $public['twitter_url'], 'website_url' => $public['website_url'],
        'youtube_url' => $public['youtube_url'], 'additional_info' => $public['additional_info'],
        'logo_filename' => $public['logo_filename'], 'banner_filename' => $public['banner_filename'],
        'gallery_items' => $public['gallery_images'], 'is_featured' => $public['is_featured'],
        'is_active' => $public['is_active'], 'display_order' => $public['display_order'],
    ];
    if ($slot === 'gallery') {
        $input['gallery_items'][] = ['type' => 'file', 'filename' => $filename];
    } else {
        $input[$slot . '_filename'] = $filename;
    }
    $result = narrrfs_owner_partner_save($db, $input, $actor, 'media_upload');
    echo json_encode([
        'success' => true, 'capability' => 'owner_control_partner_management_media_upload',
        'version' => 1, 'writes' => true, 'filename' => $filename,
    ] + $result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
} catch (OwnerPartnerManagementException $e) {
    if ($createdPath && is_file($createdPath)) @unlink($createdPath);
    http_response_code($e->status);
    echo json_encode(['success' => false, 'error' => $e->publicCode]);
} catch (Throwable) {
    if ($createdPath && is_file($createdPath)) @unlink($createdPath);
    error_log('[OWNER CONTROL] Partner media unavailable.');
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'partner_media_unavailable']);
} finally {
    if ($db instanceof SQLite3) $db->close();
}
