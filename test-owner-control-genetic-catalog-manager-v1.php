<?php
declare(strict_types=1);

ini_set('session.save_path', sys_get_temp_dir());
require_once __DIR__ . '/api/config/admin-authorization.php';
require_once __DIR__ . '/api/lib/owner-genetic-catalog-v1.php';

function genetic_mgr_assert(bool $ok, string $label): void
{
    if (!$ok) {
        throw new RuntimeException('FAIL: ' . $label);
    }
}

function build_test_glb(array $gltfJson, string $binData = ''): string
{
    $json = json_encode($gltfJson, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    while ((strlen($json) % 4) !== 0) {
        $json .= ' ';
    }
    $chunks = pack('VV', strlen($json), 0x4E4F534A) . $json;
    if ($binData !== '') {
        while ((strlen($binData) % 4) !== 0) {
            $binData .= "\0";
        }
        $chunks .= pack('VV', strlen($binData), 0x004E4942) . $binData;
    }
    return pack('VVV', 0x46546C67, 2, 12 + strlen($chunks)) . $chunks;
}

function genetic_mgr_fixture(): SQLite3
{
    $db = new SQLite3(':memory:');
    $db->enableExceptions(true);
    $db->exec(
        "CREATE TABLE tbl_genetic_trait_catalog (
            catalog_id INTEGER PRIMARY KEY AUTOINCREMENT,
            trait_type TEXT NOT NULL,
            trait_value TEXT NOT NULL,
            display_title TEXT NOT NULL,
            description TEXT NOT NULL DEFAULT '',
            rarity_tier TEXT NOT NULL DEFAULT 'common',
            rarity_count INTEGER NOT NULL DEFAULT 0,
            base_price_dspoinc INTEGER NOT NULL DEFAULT 0,
            image_type TEXT NOT NULL DEFAULT 'png',
            image_path TEXT NOT NULL DEFAULT '',
            preview_path TEXT NOT NULL DEFAULT '',
            source_origin TEXT NOT NULL DEFAULT 'mint_seed',
            effect_metadata_json TEXT NOT NULL DEFAULT '{}',
            is_active INTEGER NOT NULL DEFAULT 1,
            is_visible INTEGER NOT NULL DEFAULT 1,
            sort_order INTEGER NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(trait_type, trait_value)
        );
        INSERT INTO tbl_genetic_trait_catalog
            (catalog_id, trait_type, trait_value, display_title, description, rarity_tier, rarity_count, base_price_dspoinc, image_type, image_path, preview_path, source_origin, effect_metadata_json, is_active, is_visible, sort_order)
        VALUES
            (49, 'Accessories', 'Angel Wings', 'Angel Wings', 'Divine wings', 'legendary', 12, 1500000, 'glb', '/public/three.js/public/genetic/accessories/angel-wings.glb', '/public/three.js/public/genetic/previews/accessories/angel-wings.png', 'mint_seed', '{\"lab_bonus\":{\"speed\":5}}', 1, 1, 10);"
    );
    $db->exec((string)file_get_contents(__DIR__ . '/db/migrations/20261128_owner_control_store_genetic_v1.sql'));
    return $db;
}

// 1. Default-off policies & CSRF/Origin gates
$flags = [
    'NARRRFS_OWNER_GENETIC_CATALOG_MANAGER_UI_ENABLED',
    'NARRRFS_OWNER_GENETIC_CATALOG_MANAGER_READ_ENABLED',
    'NARRRFS_OWNER_GENETIC_CATALOG_MANAGER_WRITE_ENABLED',
    'NARRRFS_OWNER_GENETIC_CATALOG_MANAGER_UPLOAD_ENABLED',
];
$prior = [];
foreach ($flags as $flag) {
    $prior[$flag] = getenv($flag);
    putenv($flag);
}
$policiesOff = (require __DIR__ . '/api/config/admin-route-policies.php')['routes'];
foreach ([
    'owner_control.genetic_catalog_manager.ui.v1',
    'owner_control.genetic_catalog_manager.read.v1',
    'owner_control.genetic_catalog_manager.csrf.v1',
    'owner_control.genetic_catalog_manager.save.v1',
    'owner_control.genetic_catalog_manager.toggle.v1',
    'owner_control.genetic_catalog_manager.asset_upload.v1',
] as $key) {
    genetic_mgr_assert(($policiesOff[$key]['enabled'] ?? null) === false, 'default off ' . $key);
}
foreach ($flags as $flag) {
    putenv($flag . '=1');
}
$policiesOn = (require __DIR__ . '/api/config/admin-route-policies.php')['routes'];
$owner = '111111111111111111';
$now = 2000000000;
$token = str_repeat('b', 64);
foreach (['save', 'toggle', 'asset_upload'] as $op) {
    $scope = 'owner_control.genetic_catalog_manager.' . $op . '.v1';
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
    $ct = $op === 'asset_upload' ? 'multipart/form-data' : 'application/json';
    $req = ['method' => 'POST', 'contentType' => $ct, 'origin' => 'http://localhost', 'csrfToken' => $token];
    genetic_mgr_assert(narrrfs_admin_authorization_decision($policy, $session, $req, [$owner], $now)['allowed'] === true, 'owner allowed ' . $op);
    genetic_mgr_assert(narrrfs_admin_authorization_decision($policy, [], $req, [$owner], $now)['status'] === 401, 'anon denied ' . $op);
}
foreach ($flags as $flag) {
    $prior[$flag] === false ? putenv($flag) : putenv($flag . '=' . $prior[$flag]);
}

// 2. Create draft, prevent duplicate identity, prevent live without media, update with immutable check + threejs preserve
$db = genetic_mgr_fixture();
$draftInput = [
    'trait_type' => 'Accessories',
    'trait_value' => 'Cheese Jetpack',
    'display_title' => 'Cheese Jetpack',
    'description' => '3D wearable thruster',
    'rarity_tier' => 'rare',
    'rarity_count' => 25,
    'base_price_dspoinc' => 750000,
    'image_type' => 'glb',
    'image_path' => '/public/three.js/public/genetic/accessories/cheese-jetpack.glb',
    'preview_path' => '/public/three.js/public/genetic/previews/accessories/cheese-jetpack.png',
    'is_active' => 0,
    'is_visible' => 0,
    'sort_order' => 5,
    'threejs' => ['socket' => 'back', 'scale' => 1.25, 'offset' => [0.0, 0.2, -0.15], 'rotation' => [0.0, 180.0, 0.0]],
    'idempotency_key' => 'gen_create_key_0001',
];
$created = narrrfs_owner_genetic_item_save($db, $draftInput, $owner);
genetic_mgr_assert($created['action'] === 'created' && $created['item']['source_origin'] === 'owner_catalog', 'new item sets owner_catalog');
genetic_mgr_assert($created['item']['threejs']['socket'] === 'back', 'threejs socket stored');
$newId = $created['item']['catalog_id'];

// Replay create
genetic_mgr_assert(narrrfs_owner_genetic_item_save($db, $draftInput, $owner)['replayed'] === true, 'genetic create replay');

// Duplicate case-insensitive trait_type + trait_value rejected
try {
    $dup = $draftInput;
    $dup['trait_value'] = 'cheese jetpack';
    $dup['idempotency_key'] = 'gen_dup_key_000002';
    narrrfs_owner_genetic_item_save($db, $dup, $owner);
    throw new RuntimeException('duplicate accepted');
} catch (OwnerGeneticCatalogException $e) {
    genetic_mgr_assert($e->publicCode === 'duplicate_genetic_trait', 'case-insensitive duplicate rejected');
}

// Live-media guard rejects active+visible without .glb or preview
try {
    $noMedia = $draftInput;
    $noMedia['trait_value'] = 'No Preview Crown';
    $noMedia['image_path'] = '';
    $noMedia['preview_path'] = '';
    $noMedia['is_active'] = 1;
    $noMedia['is_visible'] = 1;
    $noMedia['idempotency_key'] = 'gen_nomedia_000003';
    narrrfs_owner_genetic_item_save($db, $noMedia, $owner);
    throw new RuntimeException('live without media accepted');
} catch (OwnerGeneticCatalogException $e) {
    genetic_mgr_assert($e->publicCode === 'missing_required_live_media', 'live media guard enforces preview + glb');
}

// Updating #49 preserves lab_bonus in effect_metadata_json while adding threejs, and blocks changing trait_value
try {
    narrrfs_owner_genetic_item_save($db, [
        'catalog_id' => 49,
        'expected_fingerprint' => narrrfs_owner_genetic_public_item(narrrfs_owner_genetic_fetch_item($db, 49))['edit_fingerprint'],
        'trait_type' => 'Accessories',
        'trait_value' => 'Renamed Wings',
        'display_title' => 'Angel Wings',
        'rarity_tier' => 'legendary',
        'base_price_dspoinc' => 1500000,
        'image_type' => 'glb',
        'image_path' => '/public/three.js/public/genetic/accessories/angel-wings.glb',
        'preview_path' => '/public/three.js/public/genetic/previews/accessories/angel-wings.png',
        'is_active' => 1,
        'is_visible' => 1,
        'idempotency_key' => 'gen_rename_000004',
    ], $owner);
    throw new RuntimeException('identity rename accepted');
} catch (OwnerGeneticCatalogException $e) {
    genetic_mgr_assert($e->publicCode === 'trait_identity_immutable', 'immutable trait_value enforced on update');
}

$updated49 = narrrfs_owner_genetic_item_save($db, [
    'catalog_id' => 49,
    'expected_fingerprint' => narrrfs_owner_genetic_public_item(narrrfs_owner_genetic_fetch_item($db, 49))['edit_fingerprint'],
    'display_title' => 'Angel Wings Mk II',
    'description' => 'Divine wings upgraded',
    'rarity_tier' => 'legendary',
    'rarity_count' => 12,
    'base_price_dspoinc' => 1600000,
    'image_type' => 'glb',
    'image_path' => '/public/three.js/public/genetic/accessories/angel-wings.glb',
    'preview_path' => '/public/three.js/public/genetic/previews/accessories/angel-wings.png',
    'is_active' => 1,
    'is_visible' => 1,
    'sort_order' => 1,
    'threejs' => ['socket' => 'back', 'scale' => 1.5, 'offset' => [0.0, 0.1, -0.2], 'rotation' => [0.0, 0.0, 0.0]],
    'idempotency_key' => 'gen_upd49_000005',
], $owner);
genetic_mgr_assert($updated49['action'] === 'updated' && $updated49['item']['threejs']['scale'] === 1.5, 'threejs updated');
$rawMeta49 = json_decode((string)$db->querySingle('SELECT effect_metadata_json FROM tbl_genetic_trait_catalog WHERE catalog_id = 49'), true);
genetic_mgr_assert(($rawMeta49['lab_bonus']['speed'] ?? null) === 5 && ($rawMeta49['threejs']['socket'] ?? null) === 'back', 'existing non-threejs metadata keys preserved');

// Two editors must not overwrite each other's reviewed catalog values.
$edit = [
    'catalog_id' => 49, 'expected_fingerprint' => $updated49['item']['edit_fingerprint'],
    'display_title' => 'Angel Wings Mk III', 'description' => 'Divine wings upgraded',
    'rarity_tier' => 'legendary', 'rarity_count' => 12, 'base_price_dspoinc' => 1600000,
    'image_type' => 'glb', 'image_path' => '/public/three.js/public/genetic/accessories/angel-wings.glb',
    'preview_path' => '/public/three.js/public/genetic/previews/accessories/angel-wings.png',
    'is_active' => 1, 'is_visible' => 1, 'sort_order' => 1,
    'idempotency_key' => 'gen_stale_editor_0001',
];
$firstEdit = narrrfs_owner_genetic_item_save($db, $edit, $owner);
$retryEdit = narrrfs_owner_genetic_item_save($db, $edit, $owner);
genetic_mgr_assert($retryEdit['replayed'] && $retryEdit['audit_id'] === $firstEdit['audit_id'], 'unchanged edit replay returns same receipt');
$auditCount = (int)$db->querySingle('SELECT COUNT(*) FROM tbl_owner_genetic_catalog_audit');
$receiptCount = (int)$db->querySingle('SELECT COUNT(*) FROM tbl_owner_genetic_catalog_receipts');
$edit['idempotency_key'] = 'gen_stale_editor_0002';
$edit['display_title'] = 'Stale edit';
try {
    narrrfs_owner_genetic_item_save($db, $edit, $owner);
    throw new RuntimeException('stale edit accepted');
} catch (OwnerGeneticCatalogException $e) {
    genetic_mgr_assert($e->publicCode === 'version_conflict', 'stale genetic edit rejected');
}
genetic_mgr_assert($db->querySingle('SELECT display_title FROM tbl_genetic_trait_catalog WHERE catalog_id = 49') === 'Angel Wings Mk III', 'stale edit cannot overwrite newer value');
genetic_mgr_assert((int)$db->querySingle('SELECT COUNT(*) FROM tbl_owner_genetic_catalog_audit') === $auditCount, 'stale edit adds no audit');
genetic_mgr_assert((int)$db->querySingle('SELECT COUNT(*) FROM tbl_owner_genetic_catalog_receipts') === $receiptCount, 'stale edit adds no receipt');
// Even metadata not exposed by the editor participates in stale-write detection.
$edit['expected_fingerprint'] = $firstEdit['item']['edit_fingerprint'];
$edit['idempotency_key'] = 'gen_stale_metadata_001';
$db->exec("UPDATE tbl_genetic_trait_catalog SET effect_metadata_json = '{\"lab_bonus\":{\"speed\":7}}' WHERE catalog_id = 49");
try {
    narrrfs_owner_genetic_item_save($db, $edit, $owner);
    throw new RuntimeException('stale metadata accepted');
} catch (OwnerGeneticCatalogException $e) {
    genetic_mgr_assert($e->publicCode === 'version_conflict', 'unexposed metadata change rejects stale edit');
}

// Toggle visibility on created jetpack
$toggled = narrrfs_owner_genetic_item_toggle($db, [
    'catalog_id' => $newId,
    'is_active' => 1,
    'is_visible' => 1,
    'idempotency_key' => 'gen_toggle_000006',
], $owner);
genetic_mgr_assert($toggled['item']['is_active'] === true && $toggled['item']['is_visible'] === true, 'toggle publishes item');
$listed = narrrfs_owner_genetic_list($db, ['search' => 'Jetpack', 'visibility' => 'live']);
genetic_mgr_assert(count($listed['items']) === 1 && $listed['summary']['owner_created'] === 1, 'filtered genetic list accurate');
$db->close();

// 3. Rollback on audit/receipt trigger abort
foreach (['tbl_owner_genetic_catalog_audit', 'tbl_owner_genetic_catalog_receipts'] as $table) {
    $db = genetic_mgr_fixture();
    $db->exec("CREATE TRIGGER fail_{$table} BEFORE INSERT ON {$table} BEGIN SELECT RAISE(ABORT, 'abort_test'); END;");
    try {
        narrrfs_owner_genetic_item_save($db, [
            'trait_type' => 'Outfit',
            'trait_value' => 'Rollback Suit',
            'display_title' => 'Rollback Suit',
            'rarity_tier' => 'common',
            'base_price_dspoinc' => 1000,
            'image_type' => 'png',
            'is_active' => 0,
            'is_visible' => 0,
            'idempotency_key' => 'gen_rollback_00007',
        ], $owner);
        throw new RuntimeException('rollback failure not raised');
    } catch (Throwable $e) {
        if ($e->getMessage() === 'rollback failure not raised') {
            throw $e;
        }
    }
    genetic_mgr_assert((int)$db->querySingle('SELECT COUNT(*) FROM tbl_genetic_trait_catalog') === 1, 'genetic write rolled back on ' . $table);
    $db->close();
}

// 4. GLB binary validation & upload + 2D preview upload
$tmpRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'narrrfs_genetic_upload_' . bin2hex(random_bytes(6));
$primaryGlb = $tmpRoot . DIRECTORY_SEPARATOR . 'primary_glb';
$mirrorGlb = $tmpRoot . DIRECTORY_SEPARATOR . 'mirror_glb';
$primaryPrev = $tmpRoot . DIRECTORY_SEPARATOR . 'primary_prev';
$mirrorPrev = $tmpRoot . DIRECTORY_SEPARATOR . 'mirror_prev';
mkdir($tmpRoot, 0775, true);
try {
    $validGlb = build_test_glb([
        'asset' => ['version' => '2.0', 'generator' => 'narrrfs-test'],
        'meshes' => [['name' => 'CrownMesh']],
        'nodes' => [['mesh' => 0]],
        'materials' => [['name' => 'Gold']],
    ], 'BIN!');
    $glbSrc = $tmpRoot . DIRECTORY_SEPARATOR . 'crown.glb';
    file_put_contents($glbSrc, $validGlb);
    $upGlb = narrrfs_owner_genetic_asset_upload(
        ['error' => UPLOAD_ERR_OK, 'tmp_name' => $glbSrc, 'size' => strlen($validGlb)],
        'Accessories',
        'glb',
        'Golden Crown',
        static fn(string $p): bool => is_file($p),
        static fn(string $s, string $d): bool => copy($s, $d),
        ['primary_dir' => $primaryGlb, 'mirror_dir' => $mirrorGlb]
    );
    genetic_mgr_assert(preg_match('#^/public/three\.js/public/genetic/accessories/golden-crown-[a-f0-9]{16}\.glb$#', $upGlb['public_path']) === 1, 'valid GLB stored cleanly');
    genetic_mgr_assert(($upGlb['glb_summary']['mesh_count'] ?? -1) === 1, 'GLB mesh count parsed');
    genetic_mgr_assert(count(glob($mirrorGlb . DIRECTORY_SEPARATOR . '*.glb') ?: []) === 1, 'GLB mirrored cleanly');

    // Reject external URI in GLB
    $evilGlb = build_test_glb([
        'asset' => ['version' => '2.0'],
        'buffers' => [['uri' => '../secret.bin', 'byteLength' => 4]],
    ]);
    $evilSrc = $tmpRoot . DIRECTORY_SEPARATOR . 'evil.glb';
    file_put_contents($evilSrc, $evilGlb);
    try {
        narrrfs_owner_genetic_asset_upload(
            ['error' => UPLOAD_ERR_OK, 'tmp_name' => $evilSrc, 'size' => strlen($evilGlb)],
            'Accessories',
            'glb',
            'Evil',
            static fn(string $p): bool => is_file($p),
            static fn(string $s, string $d): bool => copy($s, $d),
            ['primary_dir' => $primaryGlb, 'mirror_dir' => null]
        );
        throw new RuntimeException('external uri glb accepted');
    } catch (OwnerGeneticCatalogException $e) {
        genetic_mgr_assert($e->publicCode === 'invalid_glb_external_uri', 'external URI in GLB rejected');
    }

    // Reject bad magic header
    $badMagicSrc = $tmpRoot . DIRECTORY_SEPARATOR . 'badmagic.glb';
    file_put_contents($badMagicSrc, 'NOT_A_GLB_FILE_0123456789');
    try {
        narrrfs_owner_genetic_asset_upload(
            ['error' => UPLOAD_ERR_OK, 'tmp_name' => $badMagicSrc, 'size' => 25],
            'Outfit',
            'glb',
            'Bad',
            static fn(string $p): bool => is_file($p),
            static fn(string $s, string $d): bool => copy($s, $d),
            ['primary_dir' => $primaryGlb, 'mirror_dir' => null]
        );
        throw new RuntimeException('bad magic accepted');
    } catch (OwnerGeneticCatalogException $e) {
        genetic_mgr_assert($e->publicCode === 'invalid_glb_header', 'corrupt GLB magic rejected');
    }

    // Valid 2D preview upload
    $pngSrc = $tmpRoot . DIRECTORY_SEPARATOR . 'prev.png';
    $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true);
    file_put_contents($pngSrc, $pngBytes);
    $upPrev = narrrfs_owner_genetic_asset_upload(
        ['error' => UPLOAD_ERR_OK, 'tmp_name' => $pngSrc, 'size' => strlen((string)$pngBytes)],
        'Outfit',
        'preview',
        'Royal Coat',
        static fn(string $p): bool => is_file($p),
        static fn(string $s, string $d): bool => copy($s, $d),
        ['primary_dir' => $primaryPrev, 'mirror_dir' => $mirrorPrev]
    );
    genetic_mgr_assert(preg_match('#^/public/three\.js/public/genetic/previews/outfit/royal-coat-[a-f0-9]{16}\.png$#', $upPrev['public_path']) === 1, 'valid 2D preview stored cleanly');
    genetic_mgr_assert(count(glob($mirrorPrev . DIRECTORY_SEPARATOR . '*.png') ?: []) === 1, '2D preview mirrored cleanly');
} finally {
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($tmpRoot, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $entry) {
        $entry->isDir() ? @rmdir($entry->getPathname()) : @unlink($entry->getPathname());
    }
    @rmdir($tmpRoot);
}

echo "PASS: Owner Control Genetic Catalog Studio V1 (policies, CRUD, immutable identity, GLB validation, rollback)\n";
