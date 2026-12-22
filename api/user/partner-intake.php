<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../lib/owner-partner-management-v1.php';

/** Convert a PHP upload limit to bytes; zero means no configured limit. */
function narrrfs_partner_ini_bytes(string $value): int {
    $value = trim($value);
    if (!preg_match('/^(\d+)\s*([KMG]?)$/i', $value, $match)) return 0;
    $factor = ['' => 1, 'K' => 1024, 'M' => 1048576, 'G' => 1073741824][strtoupper($match[2])];
    return (int)$match[1] * $factor;
}

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$db = null;
$uploadedPaths = [];
$transactionOpen = false;

try {
    $path = getDatabasePath();
    if (!is_file($path) || !is_readable($path)) {
        throw new RuntimeException('Database unavailable.');
    }

    if ($method === 'GET' || $method === 'HEAD') {
        $db = new SQLite3($path, SQLITE3_OPEN_READONLY);
        $db->exec('PRAGMA query_only = ON');
        $enabled = narrrfs_partner_intake_is_enabled($db);
        if ($method === 'HEAD') exit;
        echo json_encode([
            'success' => true,
            'intake_enabled' => $enabled,
            'limits' => [
                'image_max_bytes' => NARRRFS_OWNER_PARTNER_IMAGE_MAX_BYTES,
                'video_max_bytes' => NARRRFS_OWNER_PARTNER_VIDEO_MAX_BYTES,
                'max_gallery_items' => NARRRFS_OWNER_PARTNER_MAX_GALLERY_ITEMS,
                'php_upload_max_bytes' => narrrfs_partner_ini_bytes((string)ini_get('upload_max_filesize')),
                'php_post_max_bytes' => narrrfs_partner_ini_bytes((string)ini_get('post_max_size')),
                'text_length_mode' => function_exists('mb_strlen') ? 'characters' : 'utf8_bytes',
            ],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($method !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'method_not_allowed']);
        exit;
    }

    $db = new SQLite3($path, SQLITE3_OPEN_READWRITE);
    $db->enableExceptions(true);
    $db->busyTimeout(5000);
    // Anonymous requests cannot create tables or write anything while closed.
    if (!narrrfs_partner_intake_is_enabled($db)) {
        throw new OwnerPartnerManagementException(403, 'partner_intake_closed');
    }
    // Serialize the gate and queue limit with the insert: concurrent public
    // uploads cannot evade the cap. The owner must review/archive old entries.
    $db->exec('BEGIN IMMEDIATE');
    $transactionOpen = true;
    if (!narrrfs_partner_intake_is_enabled($db)) {
        throw new OwnerPartnerManagementException(403, 'partner_intake_closed');
    }
    if (!narrrfs_partner_intake_table_exists($db, 'tbl_partner_submissions')) {
        throw new RuntimeException('Partner intake schema unavailable.');
    }
    if ((int)$db->querySingle("SELECT COUNT(*) FROM tbl_partner_submissions WHERE status = 'pending'") >= 100) {
        throw new OwnerPartnerManagementException(429, 'partner_intake_queue_full');
    }

    $contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
    $isJson = str_contains($contentType, 'application/json');
    $input = $isJson
        ? (json_decode((string)file_get_contents('php://input'), true, 16, JSON_THROW_ON_ERROR) ?: [])
        : $_POST;
    if (!is_array($input)) {
        throw new OwnerPartnerManagementException(400, 'invalid_request');
    }

    // Silent anti-bot honeypot field
    if (trim((string)($input['company_fax'] ?? '')) !== '') {
        throw new OwnerPartnerManagementException(400, 'invalid_request');
    }

    $mediaDir = narrrfs_owner_partner_media_directory();
    $logoFilename = '';
    if (!$isJson && is_array($_FILES['logo_file'] ?? null) && (int)($_FILES['logo_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $logoFilename = narrrfs_owner_partner_store_media($_FILES['logo_file'], 'logo');
        $uploadedPaths[] = $mediaDir . DIRECTORY_SEPARATOR . $logoFilename;
    }

    $bannerFilename = '';
    if (!$isJson && is_array($_FILES['banner_file'] ?? null) && (int)($_FILES['banner_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $bannerFilename = narrrfs_owner_partner_store_media($_FILES['banner_file'], 'banner');
        $uploadedPaths[] = $mediaDir . DIRECTORY_SEPARATOR . $bannerFilename;
    }

    $galleryItems = [];
    if (!$isJson && is_array($_FILES['gallery_files'] ?? null) && is_array($_FILES['gallery_files']['error'] ?? null)) {
        $count = count($_FILES['gallery_files']['error']);
        for ($i = 0; $i < $count; $i++) {
            $err = (int)($_FILES['gallery_files']['error'][$i] ?? UPLOAD_ERR_NO_FILE);
            if ($err === UPLOAD_ERR_NO_FILE) continue;
            if (count($galleryItems) >= NARRRFS_OWNER_PARTNER_MAX_GALLERY_ITEMS) {
                throw new OwnerPartnerManagementException(400, 'invalid_gallery_items');
            }
            $file = [
                'name' => $_FILES['gallery_files']['name'][$i] ?? '',
                'type' => $_FILES['gallery_files']['type'][$i] ?? '',
                'tmp_name' => $_FILES['gallery_files']['tmp_name'][$i] ?? '',
                'error' => $err,
                'size' => (int)($_FILES['gallery_files']['size'][$i] ?? 0),
            ];
            $fname = narrrfs_owner_partner_store_media($file, 'gallery');
            $uploadedPaths[] = $mediaDir . DIRECTORY_SEPARATOR . $fname;
            $galleryItems[] = ['type' => 'file', 'filename' => $fname];
        }
    }

    $ytRaw = trim((string)($input['gallery_youtube_urls'] ?? ''));
    if ($ytRaw !== '') {
        foreach (preg_split('/[\r\n,]+/', $ytRaw) ?: [] as $line) {
            $vid = narrrfs_partner_intake_extract_youtube_id((string)$line);
            if ($vid === null) continue;
            if (count($galleryItems) >= NARRRFS_OWNER_PARTNER_MAX_GALLERY_ITEMS) {
                throw new OwnerPartnerManagementException(400, 'invalid_gallery_items');
            }
            $galleryItems[] = ['type' => 'youtube', 'video_id' => $vid];
        }
    }

    $payload = [
        'partner_name' => (string)($input['partner_name'] ?? ''),
        'partner_slug' => (string)($input['partner_slug'] ?? ''),
        'partner_type' => (string)($input['partner_type'] ?? ''),
        'short_description' => (string)($input['short_description'] ?? ''),
        'long_description' => (string)($input['long_description'] ?? ''),
        'website_url' => (string)($input['website_url'] ?? ''),
        'discord_url' => (string)($input['discord_url'] ?? ''),
        'twitter_url' => (string)($input['twitter_url'] ?? ''),
        'youtube_url' => (string)($input['youtube_url'] ?? ''),
        'additional_info' => (string)($input['additional_info'] ?? ''),
        'contact_handle' => (string)($input['contact_handle'] ?? ''),
        'logo_filename' => $logoFilename,
        'banner_filename' => $bannerFilename,
        'gallery_items' => $galleryItems,
    ];

    $saved = narrrfs_partner_intake_submit($db, $payload);
    $db->exec('COMMIT');
    $transactionOpen = false;
    echo json_encode([
        'success' => true,
        'submission' => $saved,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
} catch (JsonException) {
    foreach ($uploadedPaths as $p) {
        if (is_file($p)) @unlink($p);
    }
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_request']);
} catch (OwnerPartnerManagementException $e) {
    foreach ($uploadedPaths as $p) {
        if (is_file($p)) @unlink($p);
    }
    http_response_code($e->status);
    echo json_encode(['success' => false, 'error' => $e->publicCode]);
} catch (Throwable) {
    foreach ($uploadedPaths as $p) {
        if (is_file($p)) @unlink($p);
    }
    error_log('[PARTNER INTAKE] Submission failed.');
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'partner_intake_unavailable']);
} finally {
    if ($db instanceof SQLite3 && $transactionOpen) { try { $db->exec('ROLLBACK'); } catch (Throwable) {} }
    if ($db instanceof SQLite3) $db->close();
}
