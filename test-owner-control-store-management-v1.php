<?php
declare(strict_types=1);

ini_set('session.save_path', sys_get_temp_dir());
require_once __DIR__ . '/api/config/admin-authorization.php';
require_once __DIR__ . '/api/lib/owner-store-management-v1.php';

function store_test_assert(bool $ok, string $label): void
{
    if (!$ok) {
        throw new RuntimeException('FAIL: ' . $label);
    }
}

function store_test_fixture(): SQLite3
{
    $db = new SQLite3(':memory:');
    $db->enableExceptions(true);
    $db->exec(
        "CREATE TABLE tbl_store_items (
            item_id INTEGER PRIMARY KEY AUTOINCREMENT,
            item_name TEXT NOT NULL,
            description TEXT,
            price INTEGER NOT NULL,
            image_url TEXT,
            is_active BOOLEAN DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            active INTEGER DEFAULT 1,
            quantity INTEGER DEFAULT 0
        );
        INSERT INTO tbl_store_items (item_id, item_name, description, price, image_url, is_active, active, quantity)
        VALUES (19, 'Mad SkullZ NFT SOL', 'Legacy remote image row', 2000000, 'https://narrrfs.world/img/partners/4_logo_1761798045.webp', 1, 1, 3);"
    );
    $db->exec((string)file_get_contents(__DIR__ . '/db/migrations/20261128_owner_control_store_genetic_v1.sql'));
    return $db;
}

// 1. Policy default-off, owner-only, method, origin, and CSRF boundaries
$flags = [
    'NARRRFS_OWNER_STORE_MANAGEMENT_UI_ENABLED',
    'NARRRFS_OWNER_STORE_MANAGEMENT_READ_ENABLED',
    'NARRRFS_OWNER_STORE_MANAGEMENT_WRITE_ENABLED',
    'NARRRFS_OWNER_STORE_MANAGEMENT_UPLOAD_ENABLED',
];
$prior = [];
foreach ($flags as $flag) {
    $prior[$flag] = getenv($flag);
    putenv($flag);
}
$policiesOff = (require __DIR__ . '/api/config/admin-route-policies.php')['routes'];
foreach ([
    'owner_control.store_management.ui.v1',
    'owner_control.store_management.read.v1',
    'owner_control.store_management.csrf.v1',
    'owner_control.store_management.save.v1',
    'owner_control.store_management.toggle.v1',
    'owner_control.store_management.media_upload.v1',
] as $key) {
    store_test_assert(($policiesOff[$key]['enabled'] ?? null) === false, 'default off ' . $key);
}

foreach ($flags as $flag) {
    putenv($flag . '=1');
}
$policiesOn = (require __DIR__ . '/api/config/admin-route-policies.php')['routes'];
$owner = '111111111111111111';
$now = 2000000000;
$token = str_repeat('a', 64);
foreach (['save', 'toggle', 'media_upload'] as $op) {
    $scope = 'owner_control.store_management.' . $op . '.v1';
    $policy = $policiesOn[$scope];
    $session = [
        'discord_id' => $owner,
        NARRRFS_ADMIN_PROVENANCE_SESSION_KEY => NARRRFS_ADMIN_AUTH_PROVENANCE,
        NARRRFS_ADMIN_AUTH_ISSUED_AT_SESSION_KEY => $now,
        NARRRFS_ADMIN_AUTH_LAST_SEEN_AT_SESSION_KEY => $now,
        NARRRFS_ADMIN_AUTH_EXPIRES_AT_SESSION_KEY => $now + NARRRFS_ADMIN_AUTH_ABSOLUTE_SECONDS,
        NARRRFS_ADMIN_CSRF_SESSION_KEY => $token,
        NARRRFS_ADMIN_CSRF_ISSUED_AT_SESSION_KEY => $now,
        NARRRFS_ADMIN_CSRF_SCOPE_SESSION_KEY => $scope,
    ];
    $ct = $op === 'media_upload' ? 'multipart/form-data' : 'application/json';
    $req = ['method' => 'POST', 'contentType' => $ct, 'origin' => 'https://narrrfs.world', 'csrfToken' => $token];
    store_test_assert(narrrfs_admin_authorization_decision($policy, $session, $req, [$owner], $now)['allowed'] === true, 'owner allowed ' . $op);
    store_test_assert(narrrfs_admin_authorization_decision($policy, [], $req, [$owner], $now)['status'] === 401, 'anon denied ' . $op);
    $other = $session;
    $other['discord_id'] = '222222222222222222';
    store_test_assert(narrrfs_admin_authorization_decision($policy, $other, $req, [$owner], $now)['status'] === 403, 'nonowner denied ' . $op);
    store_test_assert(narrrfs_admin_authorization_decision($policy, $session, array_replace($req, ['origin' => 'https://evil.invalid']), [$owner], $now)['status'] === 403, 'bad origin denied ' . $op);
    $wrongScope = $session;
    $wrongScope[NARRRFS_ADMIN_CSRF_SCOPE_SESSION_KEY] = 'owner_control.store_management.other.v1';
    store_test_assert(narrrfs_admin_authorization_decision($policy, $wrongScope, $req, [$owner], $now)['status'] === 403, 'wrong CSRF scope denied ' . $op);
}
foreach ($flags as $flag) {
    $prior[$flag] === false ? putenv($flag) : putenv($flag . '=' . $prior[$flag]);
}

// 2. Create, list, update, toggle, replay, conflict, and rollback
$db = store_test_fixture();
$createPayload = [
    'item_name' => 'Cheese VIP Crate',
    'description' => 'Grants one special crate perk',
    'price' => 150000,
    'quantity' => 10,
    'image_url' => '/public/store-items/crate.png',
    'is_active' => 0,
    'idempotency_key' => 'store_create_key_0001',
];
$created = narrrfs_owner_store_item_save($db, $createPayload, $owner);
store_test_assert($created['replayed'] === false && $created['action'] === 'created', 'create returns created');
store_test_assert($created['item']['item_id'] === 20 && $created['item']['is_active'] === false, 'created draft inactive');
store_test_assert((int)$db->querySingle('SELECT active FROM tbl_store_items WHERE item_id = 20') === 0, 'active col synced on create');

$replayed = narrrfs_owner_store_item_save($db, $createPayload, $owner);
store_test_assert($replayed['replayed'] === true && $replayed['item']['item_id'] === 20, 'create idempotency replay');

try {
    $conflict = $createPayload;
    $conflict['price'] = 150001;
    narrrfs_owner_store_item_save($db, $conflict, $owner);
    throw new RuntimeException('mismatched replay accepted');
} catch (OwnerStoreManagementException $e) {
    store_test_assert($e->publicCode === 'idempotency_key_reused', 'mismatched replay rejected');
}

// Edit existing item #19 keeping legacy HTTPS image URL unchanged, then verify bad new URL is rejected
$updateLegacy = narrrfs_owner_store_item_save($db, [
    'item_id' => 19,
    'expected_fingerprint' => narrrfs_owner_store_public_item(narrrfs_owner_store_fetch_item($db, 19, true, true), true, true)['edit_fingerprint'],
    'item_name' => 'Mad SkullZ NFT SOL (Edited)',
    'description' => 'Updated description',
    'price' => 2100000,
    'quantity' => 4,
    'image_url' => 'https://narrrfs.world/img/partners/4_logo_1761798045.webp',
    'is_active' => 1,
    'idempotency_key' => 'store_update_legacy_0001',
], $owner);
store_test_assert($updateLegacy['action'] === 'updated' && $updateLegacy['item']['price'] === 2100000, 'legacy HTTPS URL allowed unchanged on edit');

// Two editors begin with the same snapshot; only the first may replace it.
$snapshot = $updateLegacy['item']['edit_fingerprint'];
$edit = [
    'item_id' => 19, 'expected_fingerprint' => $snapshot,
    'item_name' => 'Mad SkullZ NFT SOL (Edited)', 'description' => 'Updated description',
    'price' => 2100000, 'quantity' => 3,
    'image_url' => 'https://narrrfs.world/img/partners/4_logo_1761798045.webp',
    'is_active' => 1, 'idempotency_key' => 'store_stale_editor_0001',
];
$firstEdit = narrrfs_owner_store_item_save($db, $edit, $owner);
$retryEdit = narrrfs_owner_store_item_save($db, $edit, $owner);
store_test_assert($retryEdit['replayed'] === true && $retryEdit['audit_id'] === $firstEdit['audit_id'], 'successful edit replay retains receipt');
$auditCount = (int)$db->querySingle('SELECT COUNT(*) FROM tbl_owner_store_catalog_audit');
$receiptCount = (int)$db->querySingle('SELECT COUNT(*) FROM tbl_owner_store_catalog_receipts');
$edit['idempotency_key'] = 'store_stale_editor_0002';
$edit['quantity'] = 9;
try {
    narrrfs_owner_store_item_save($db, $edit, $owner);
    throw new RuntimeException('stale edit accepted');
} catch (OwnerStoreManagementException $e) {
    store_test_assert($e->publicCode === 'version_conflict', 'stale edit rejected');
}
store_test_assert((int)$db->querySingle('SELECT quantity FROM tbl_store_items WHERE item_id = 19') === 3, 'stale edit cannot overwrite quantity');
store_test_assert((int)$db->querySingle('SELECT COUNT(*) FROM tbl_owner_store_catalog_audit') === $auditCount, 'stale edit adds no audit');
store_test_assert((int)$db->querySingle('SELECT COUNT(*) FROM tbl_owner_store_catalog_receipts') === $receiptCount, 'stale edit adds no receipt');

try {
    narrrfs_owner_store_item_save($db, [
        'item_id' => 20,
        'expected_fingerprint' => $created['item']['edit_fingerprint'],
        'item_name' => 'Bad Image',
        'description' => 'Should fail',
        'price' => 100,
        'quantity' => 1,
        'image_url' => '/public/store-items/../../etc/passwd.png',
        'is_active' => 0,
        'idempotency_key' => 'store_bad_img_0001',
    ], $owner);
    throw new RuntimeException('traversal url accepted');
} catch (OwnerStoreManagementException $e) {
    store_test_assert($e->publicCode === 'invalid_image_url', 'traversal image url rejected');
}

// Soft toggle item 20 active -> inactive
$toggledOn = narrrfs_owner_store_item_toggle($db, [
    'item_id' => 20,
    'is_active' => 1,
    'idempotency_key' => 'store_toggle_on_0001',
], $owner);
store_test_assert($toggledOn['item']['is_active'] === true, 'toggle activates item');
store_test_assert((int)$db->querySingle('SELECT active FROM tbl_store_items WHERE item_id = 20') === 1, 'active synced on toggle');

$listActive = narrrfs_owner_store_list($db, ['status' => 'active', 'search' => 'Crate']);
store_test_assert(count($listActive['items']) === 1 && $listActive['items'][0]['item_id'] === 20, 'filtered list returns toggled crate');
store_test_assert($listActive['summary']['total'] === 2 && $listActive['summary']['active'] === 2, 'summary totals accurate');
$db->close();

// 3. Rollback on audit/receipt trigger abort
foreach (['tbl_owner_store_catalog_audit', 'tbl_owner_store_catalog_receipts'] as $table) {
    $db = store_test_fixture();
    $db->exec("CREATE TRIGGER fail_{$table} BEFORE INSERT ON {$table} BEGIN SELECT RAISE(ABORT, 'abort_test'); END;");
    try {
        narrrfs_owner_store_item_save($db, [
            'item_name' => 'Rollback Item',
            'description' => 'Must roll back',
            'price' => 999,
            'quantity' => 1,
            'image_url' => '',
            'is_active' => 1,
            'idempotency_key' => 'store_rollback_0001',
        ], $owner);
        throw new RuntimeException('rollback failure not raised');
    } catch (Throwable $e) {
        if ($e->getMessage() === 'rollback failure not raised') {
            throw $e;
        }
    }
    store_test_assert((int)$db->querySingle('SELECT COUNT(*) FROM tbl_store_items') === 1, 'store write rolled back on ' . $table);
    store_test_assert((int)$db->querySingle('SELECT COUNT(*) FROM tbl_owner_store_catalog_audit') === 0, 'store audit clean on ' . $table);
    $db->close();
}

// 4. Image upload validation (valid 1x1 PNG vs invalid binary payload)
$tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'narrrfs_store_upload_' . bin2hex(random_bytes(6));
mkdir($tmpDir, 0775, true);
try {
    $pngSrc = $tmpDir . DIRECTORY_SEPARATOR . 'src.png';
    $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true);
    file_put_contents($pngSrc, $pngBytes);
    $uploadedUrl = narrrfs_owner_store_media_upload(
        ['error' => UPLOAD_ERR_OK, 'tmp_name' => $pngSrc, 'size' => strlen((string)$pngBytes)],
        static fn(string $p): bool => is_file($p),
        static fn(string $s, string $d): bool => copy($s, $d),
        $tmpDir
    );
    store_test_assert(preg_match('#^/public/store-items/store-item-[a-f0-9]{32}\.png$#', $uploadedUrl) === 1, 'valid PNG uploaded cleanly');

    $badSrc = $tmpDir . DIRECTORY_SEPARATOR . 'fake.png';
    file_put_contents($badSrc, 'not-an-image');
    try {
        narrrfs_owner_store_media_upload(
            ['error' => UPLOAD_ERR_OK, 'tmp_name' => $badSrc, 'size' => 12],
            static fn(string $p): bool => is_file($p),
            static fn(string $s, string $d): bool => copy($s, $d),
            $tmpDir
        );
        throw new RuntimeException('fake png accepted');
    } catch (OwnerStoreManagementException $e) {
        store_test_assert($e->publicCode === 'invalid_image', 'fake png rejected');
    }
} finally {
    foreach (glob($tmpDir . DIRECTORY_SEPARATOR . '*') ?: [] as $f) {
        @unlink($f);
    }
    @rmdir($tmpDir);
}

echo "PASS: Owner Control Store Management V1 (policies, CRUD, audit/receipt rollback, media upload)\n";
