<?php
declare(strict_types=1);

/** Disposable SQLite coverage for owner Partner metadata, audit and replay. */
require_once __DIR__ . '/api/lib/owner-partner-management-v1.php';

function partner_test_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('ASSERTION FAILED: ' . $message);
    }
}

$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'narrrfs-partners-' . bin2hex(random_bytes(6));
$dbPath = $root . '.sqlite';
$mediaDir = $root . '-media';
$db = new SQLite3($dbPath, SQLITE3_OPEN_READWRITE | SQLITE3_OPEN_CREATE);
$db->enableExceptions(true);

try {
    $db->exec(<<<'SQL'
CREATE TABLE tbl_partners (
 id INTEGER PRIMARY KEY AUTOINCREMENT, partner_name TEXT NOT NULL,
 partner_slug TEXT UNIQUE NOT NULL, logo_filename TEXT, banner_filename TEXT,
 short_description TEXT, long_description TEXT, partner_type TEXT,
 discord_url TEXT, twitter_url TEXT, website_url TEXT, additional_info TEXT,
 is_featured INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1,
 display_order INTEGER DEFAULT 0, created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME DEFAULT CURRENT_TIMESTAMP, gallery_images TEXT, youtube_url TEXT
);
SQL);
    $db->exec((string)file_get_contents(__DIR__ . '/db/migrations/20261130_owner_control_partners_v1.sql'));

    $input = [
        'idempotency_key' => 'partner-create-key-0001',
        'partner_name' => 'Test Partner', 'partner_slug' => 'test-partner',
        'short_description' => 'Disposable partner record.', 'long_description' => '',
        'partner_type' => 'Community', 'discord_url' => '', 'twitter_url' => '',
        'website_url' => 'https://example.test/partner', 'youtube_url' => '',
        'additional_info' => '', 'logo_filename' => '', 'banner_filename' => '',
        'gallery_items' => [], 'is_featured' => false, 'is_active' => true,
        'display_order' => 4,
    ];
    $created = narrrfs_owner_partner_save($db, $input, '123456789012345678');
    partner_test_assert($created['replayed'] === false, 'create is not replayed');
    partner_test_assert((int)$created['partner']['owner_revision'] === 1, 'new partner starts revision one');
    partner_test_assert((int)$db->querySingle('SELECT COUNT(*) FROM tbl_owner_partner_audit') === 1, 'create audit exists');
    partner_test_assert((int)$db->querySingle('SELECT COUNT(*) FROM tbl_owner_partner_receipts') === 1, 'create receipt exists');

    $replay = narrrfs_owner_partner_save($db, $input, '123456789012345678');
    partner_test_assert($replay['replayed'] === true, 'same idempotency request replays');
    partner_test_assert((int)$db->querySingle('SELECT COUNT(*) FROM tbl_owner_partner_audit') === 1, 'replay creates no audit');

    $changed = $input;
    $changed['idempotency_key'] = 'partner-update-key-0001';
    $changed['id'] = (int)$created['partner']['id'];
    $changed['expected_fingerprint'] = (string)$created['partner']['edit_fingerprint'];
    $changed['is_active'] = false;
    $changed['gallery_items'] = [['type' => 'youtube', 'video_id' => 'dQw4w9WgXcQ']];
    $updated = narrrfs_owner_partner_save($db, $changed, '123456789012345678');
    partner_test_assert($updated['partner']['is_active'] === false, 'update toggles visibility');
    partner_test_assert($updated['partner']['partner_slug'] === 'test-partner', 'validated slug remains unchanged');
    partner_test_assert((int)$updated['partner']['owner_revision'] === 2, 'update advances revision');

    $stale = $changed;
    $stale['idempotency_key'] = 'partner-stale-key-00001';
    $stale['is_featured'] = true;
    try {
        narrrfs_owner_partner_save($db, $stale, '123456789012345678');
        throw new RuntimeException('stale update accepted');
    } catch (OwnerPartnerManagementException $e) {
        partner_test_assert($e->status === 409 && $e->publicCode === 'version_conflict', 'stale update conflicts');
    }
    partner_test_assert((int)$db->querySingle('SELECT owner_revision FROM tbl_partners WHERE id = 1') === 2, 'stale update rolled back');

    $reused = $changed;
    $reused['is_featured'] = true;
    try {
        narrrfs_owner_partner_save($db, $reused, '123456789012345678');
        throw new RuntimeException('changed replay key accepted');
    } catch (OwnerPartnerManagementException $e) {
        partner_test_assert($e->status === 409 && $e->publicCode === 'idempotency_key_reused', 'changed replay refused');
    }

    $bad = $input;
    $bad['idempotency_key'] = 'partner-bad-key-000001';
    $bad['partner_name'] = 'Duplicate slug must rollback';
    try {
        narrrfs_owner_partner_save($db, $bad, '123456789012345678');
        throw new RuntimeException('duplicate slug accepted');
    } catch (OwnerPartnerManagementException $e) {
        partner_test_assert($e->status === 409 && $e->publicCode === 'partner_conflict', 'duplicate slug conflicts');
    }
    partner_test_assert((int)$db->querySingle('SELECT COUNT(*) FROM tbl_partners') === 1, 'failed insert rolls back');
    partner_test_assert((int)$db->querySingle('SELECT COUNT(*) FROM tbl_owner_partner_receipts') === 2, 'failed insert creates no receipt');

    $legacyInfo = str_repeat('x', 2001);
    $legacyInsert = $db->prepare('INSERT INTO tbl_partners (partner_name, partner_slug, logo_filename, short_description, long_description, partner_type, discord_url, twitter_url, website_url, youtube_url, additional_info, gallery_images, is_featured, is_active, display_order) VALUES (:name, :slug, :logo, :short, :long, :type, :discord, :twitter, :website, :youtube, :info, :gallery, :featured, :active, :order)');
    $legacyInsert->bindValue(':name', 'Legacy Partner');
    $legacyInsert->bindValue(':slug', 'Legacy Partner');
    $legacyInsert->bindValue(':logo', 'legacy logo.png');
    $legacyInsert->bindValue(':short', 'Legacy metadata must remain editable for visibility.');
    $legacyInsert->bindValue(':long', '');
    $legacyInsert->bindValue(':type', 'Community');
    $legacyInsert->bindValue(':discord', '');
    $legacyInsert->bindValue(':twitter', '');
    $legacyInsert->bindValue(':website', '');
    $legacyInsert->bindValue(':youtube', '');
    $legacyInsert->bindValue(':info', $legacyInfo);
    $legacyInsert->bindValue(':gallery', '[]');
    $legacyInsert->bindValue(':featured', 0, SQLITE3_INTEGER);
    $legacyInsert->bindValue(':active', 1, SQLITE3_INTEGER);
    $legacyInsert->bindValue(':order', 6, SQLITE3_INTEGER);
    $legacyInsert->execute();
    $legacyInsert->close();
    $legacy = narrrfs_owner_partner_fetch($db, (int)$db->lastInsertRowID());
    partner_test_assert($legacy !== null, 'legacy fixture exists');
    $legacyUpdate = [
        'id' => (int)$legacy['id'], 'expected_fingerprint' => narrrfs_owner_partner_public($legacy)['edit_fingerprint'],
        'idempotency_key' => 'partner-legacy-toggle-01', 'partner_name' => $legacy['partner_name'],
        'partner_slug' => $legacy['partner_slug'], 'short_description' => $legacy['short_description'],
        'long_description' => $legacy['long_description'], 'partner_type' => $legacy['partner_type'],
        'discord_url' => $legacy['discord_url'], 'twitter_url' => $legacy['twitter_url'],
        'website_url' => $legacy['website_url'], 'youtube_url' => $legacy['youtube_url'],
        'additional_info' => $legacy['additional_info'], 'logo_filename' => $legacy['logo_filename'],
        'banner_filename' => $legacy['banner_filename'], 'gallery_items' => json_decode((string)$legacy['gallery_images'], true) ?: [],
        'is_featured' => $legacy['is_featured'], 'is_active' => false, 'display_order' => $legacy['display_order'],
    ];
    $legacySaved = narrrfs_owner_partner_save($db, $legacyUpdate, '123456789012345678');
    partner_test_assert($legacySaved['partner']['is_active'] === false, 'legacy visibility toggle succeeds');
    partner_test_assert($legacySaved['partner']['partner_slug'] === 'Legacy Partner', 'legacy slug is preserved without rewrite');
    partner_test_assert($legacySaved['partner']['logo_filename'] === 'legacy logo.png', 'legacy image filename is preserved without rewrite');
    partner_test_assert($legacySaved['partner']['additional_info'] === $legacyInfo, 'legacy additional information is preserved without rewrite');
    $legacyChangedMedia = $legacyUpdate;
    $legacyChangedMedia['idempotency_key'] = 'partner-legacy-media-02';
    $legacyChangedMedia['expected_fingerprint'] = $legacySaved['partner']['edit_fingerprint'];
    $legacyChangedMedia['logo_filename'] = 'legacy-logo.mp4';
    try {
        narrrfs_owner_partner_save($db, $legacyChangedMedia, '123456789012345678');
        throw new RuntimeException('invalid changed legacy media accepted');
    } catch (OwnerPartnerManagementException $e) {
        partner_test_assert($e->publicCode === 'invalid_image_filename', 'changed legacy media remains validated');
    }

    $inactive = narrrfs_owner_partner_list($db, ['status' => 'inactive', 'search' => 'test']);
    partner_test_assert(count($inactive['partners']) === 1, 'filtered list finds inactive partner');
    try {
        $unknown = $input;
        $unknown['idempotency_key'] = 'partner-unknown-key-01';
        $unknown['unexpected'] = 'not accepted';
        narrrfs_owner_partner_save($db, $unknown, '123456789012345678');
        throw new RuntimeException('unknown request field accepted');
    } catch (OwnerPartnerManagementException $e) {
        partner_test_assert($e->publicCode === 'invalid_request_field', 'unknown request field rejected');
    }

    mkdir($mediaDir);
    $png = $root . '.png';
    file_put_contents($png, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVQIHWP4z8DwHwAFgAI/ScL8VwAAAABJRU5ErkJggg==', true));
    $filename = narrrfs_owner_partner_store_media(
        ['error' => UPLOAD_ERR_OK, 'tmp_name' => $png, 'size' => filesize($png)],
        'logo',
        static fn(string $path): bool => is_file($path),
        static fn(string $source, string $destination): bool => rename($source, $destination),
        $mediaDir
    );
    partner_test_assert(is_file($mediaDir . DIRECTORY_SEPARATOR . $filename), 'validated logo saved in disposable directory');
    $mediaAttach = $changed;
    $mediaAttach['idempotency_key'] = 'partner-media-key-00001';
    $mediaAttach['expected_fingerprint'] = $updated['partner']['edit_fingerprint'];
    $mediaAttach['logo_filename'] = $filename;
    $attached = narrrfs_owner_partner_save($db, $mediaAttach, '123456789012345678', 'media_upload');
    partner_test_assert($attached['partner']['logo_filename'] === $filename, 'media filename attaches to reviewed revision');
    partner_test_assert((string)$db->querySingle('SELECT operation FROM tbl_owner_partner_audit ORDER BY audit_id DESC LIMIT 1') === 'media_upload', 'media attachment is audited distinctly');
    try {
        narrrfs_owner_partner_image_filename('partner-gallery-x.mp4');
        throw new RuntimeException('video accepted as banner/logo');
    } catch (OwnerPartnerManagementException $e) {
        partner_test_assert($e->publicCode === 'invalid_image_filename', 'logo/banner video is rejected');
    }

    $page = (string)file_get_contents(__DIR__ . '/owner-control/v1/partner-management.php');
    partner_test_assert(str_contains($page, "if(preserveLegacyAdditionalInfo)el.removeAttribute('maxlength')"), 'legacy additional information removes the browser length cap before assignment');
    partner_test_assert(str_contains($page, 'id===\'additionalInfo\'&&preserveLegacyAdditionalInfo?text(editing?.additional_info):$(id).value.trim()'), 'untouched legacy additional information is submitted from the authoritative loaded record');

    echo "PASS owner partner management disposable tests\n";
} finally {
    $db->close();
    foreach (glob($mediaDir . DIRECTORY_SEPARATOR . '*') ?: [] as $file) { @unlink($file); }
    @rmdir($mediaDir);
    @unlink($dbPath);
}
