<?php
declare(strict_types=1);

/**
 * Persisted disposable test fixture for Owner Control 3D World, Enemy AI & ABC Glyph Foundry V1.
 * Uses sys_get_temp_dir() exclusively — never touches live db/narrrf_world.sqlite.
 */
ini_set('session.save_path', sys_get_temp_dir());
require_once __DIR__ . '/api/config/admin-authorization.php';
require_once __DIR__ . '/api/lib/owner-world-blueprints-v1.php';

function world_bp_assert(bool $ok, string $label): void
{
    if (!$ok) {
        throw new RuntimeException('FAIL: ' . $label);
    }
}

function sample_valid_blueprint(string $id = 'LEVEL3_ABC_GLYPH_CRYPT_01', string $word = 'MICE'): array
{
    return [
        'schemaVersion' => 'blueprint_schema_v1',
        'id' => $id,
        'parentLevelId' => 'LEVEL3',
        'title' => 'Ancient ABC Glyph Crypt',
        'introToast' => 'Spell ' . $word . '!',
        'entryGate' => [
            'initiallyUnlocked' => false,
            'guardianName' => 'Cheese God Cake',
            'guardianDx' => 70,
            'guardianDz' => -70,
            'interactRadius' => 15.5,
            'requiredItemQuery' => 'any',
            'requiredItemLabel' => 'Any Genetic Relic',
            'allowExplorerFallback' => true,
            'hintText' => 'North Wall Crypt.',
            'confirmText' => 'Unseal the Crypt?',
        ],
        'entryPortal' => ['dx' => 0, 'dz' => -78.2, 'rotationY' => 0, 'triggerRadius' => 4.2],
        'outdoorReturnSpawn' => ['dx' => 0, 'dz' => -68.0],
        'room' => [
            'width' => 56,
            'depth' => 56,
            'height' => 16,
            'theme' => [
                'floorColor' => 0x15192b,
                'ceilingColor' => 0x0b0e1a,
                'wallColor' => 0x222842,
                'pillarColor' => 0x313a5e,
                'torchColor' => 0x38bdf8,
                'fogColor' => 0x070b19,
                'fogDensity' => 0.021,
            ],
        ],
        'playerSpawn' => ['x' => 0, 'z' => 16.5],
        'returnPortal' => ['x' => 0, 'z' => 24.8],
        'pillars' => [['x' => -8, 'z' => -8, 'radius' => 1.35, 'height' => 16]],
        'torches' => [['x' => -22, 'y' => 5.0, 'z' => -22, 'color' => 0x38bdf8, 'intensity' => 2.4, 'distance' => 36]],
        'hazards' => [['x' => -18, 'z' => 14, 'width' => 5.5, 'depth' => 5.5, 'damage' => 15, 'label' => 'Acid Pool']],
        'glyphRiddle' => [
            'mode' => 'word_spell',
            'targetWord' => $word,
            'clueText' => 'Spell ' . $word,
            'monumentHeight' => 3.5,
            'interactRadius' => 4.2,
            'placements' => [
                ['id' => 'g1', 'char' => 'M', 'x' => -13, 'z' => -15],
                ['id' => 'g2', 'char' => 'I', 'x' => 13, 'z' => -15],
                ['id' => 'g3', 'char' => 'C', 'x' => -13, 'z' => 2],
                ['id' => 'g4', 'char' => 'E', 'x' => 13, 'z' => 2],
            ],
        ],
        'enemies' => [
            [
                'id' => 'orc_1',
                'modelId' => 'l4_orc_skull',
                'name' => 'Skull Orc',
                'archetype' => 'wave_chaser',
                'x' => -4.5,
                'z' => -20,
                'hp' => 95,
                'waypoints' => [['x' => -4.5, 'z' => -20]],
            ],
        ],
        'requireAllEnemiesClearedForShrine' => false,
        'rewardShrine' => ['x' => 0, 'z' => -4, 'interactRadius' => 4.8, 'title' => 'Glyph Vault', 'rewardDspoinc' => 30000],
    ];
}

// 1. Default-off route policies & Apache containment checks
$flags = ['NARRRFS_OWNER_WORLD_FOUNDRY_READ_ENABLED', 'NARRRFS_OWNER_WORLD_FOUNDRY_WRITE_ENABLED'];
$prior = [];
foreach ($flags as $flag) {
    $prior[$flag] = getenv($flag);
    putenv($flag);
}
try {
    $policiesOff = require __DIR__ . '/api/config/admin-route-policies.php';
    foreach ([
        'owner_control.world_foundry.read.v1',
        'owner_control.world_foundry.csrf.v1',
        'owner_control.world_foundry.save.v1',
        'owner_control.world_foundry.toggle.v1',
    ] as $routeKey) {
        $pol = $policiesOff['routes'][$routeKey] ?? null;
        world_bp_assert(is_array($pol) && ($pol['enabled'] ?? null) === false, $routeKey . ' defaults disabled');
        world_bp_assert(($pol['ownerOnly'] ?? null) === true, $routeKey . ' is ownerOnly');
    }

    putenv('NARRRFS_OWNER_WORLD_FOUNDRY_READ_ENABLED=1');
    putenv('NARRRFS_OWNER_WORLD_FOUNDRY_WRITE_ENABLED=1');
    $policiesOn = require __DIR__ . '/api/config/admin-route-policies.php';
    world_bp_assert(($policiesOn['routes']['owner_control.world_foundry.read.v1']['enabled'] ?? false) === true, 'read policy enables');
    world_bp_assert(($policiesOn['routes']['owner_control.world_foundry.csrf.v1']['csrfIssuer'] ?? false) === true, 'csrf issuer marked');
    world_bp_assert(($policiesOn['routes']['owner_control.world_foundry.save.v1']['csrfScope'] ?? '') === 'owner_control.world_foundry.save.v1', 'save csrfScope exact');
    world_bp_assert(($policiesOn['routes']['owner_control.world_foundry.toggle.v1']['csrfScope'] ?? '') === 'owner_control.world_foundry.toggle.v1', 'toggle csrfScope exact');
} finally {
    foreach ($prior as $flag => $val) {
        $val === false ? putenv($flag) : putenv($flag . '=' . $val);
    }
}

$containment = (string)file_get_contents(__DIR__ . '/deploy/apache/narrrfs-emergency-containment.conf');
foreach (['items', 'csrf', 'save', 'toggle'] as $ep) {
    world_bp_assert(
        substr_count($containment, '/api/owner-control/v1/worlds/' . $ep . '\\.php') === 1,
        'exact Apache containment exception for worlds/' . $ep . '.php'
    );
    $epSrc = (string)file_get_contents(__DIR__ . '/api/owner-control/v1/worlds/' . $ep . '.php');
    world_bp_assert(str_contains($epSrc, 'narrrfs_require_admin_request'), 'worlds/' . $ep . '.php calls admin guard');
}
world_bp_assert(!str_contains($containment, '/api/owner-control/v1/worlds/(?:'), 'no wildcard worlds containment exception');

// 2. Migration manifest checksum verification
$sqlFile = __DIR__ . '/db/migrations/20261228_owner_control_world_blueprints_v1.sql';
$sqlLf = str_replace("\r\n", "\n", (string)file_get_contents($sqlFile));
$expectedSha = hash('sha256', $sqlLf);
$manifestText = (string)file_get_contents(__DIR__ . '/db/migrations/manifest-v1.txt');
world_bp_assert(
    str_contains($manifestText, 'owner-control-world-blueprints-v1-20261228|20261228_owner_control_world_blueprints_v1.sql|' . $expectedSha),
    'manifest-v1.txt contains exact canonical LF SHA-256 for world blueprints migration'
);

// 3. Disposable SQLite transaction, concurrency, idempotency, tier-cap, and read-only public feed checks
$tmpDbFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'narrrfs_world_bp_test_' . bin2hex(random_bytes(8)) . '.sqlite';
$db = null;
$roDb = null;
try {
    $db = new SQLite3($tmpDbFile, SQLITE3_OPEN_READWRITE | SQLITE3_OPEN_CREATE);
    $db->enableExceptions(true);
    $db->exec($sqlLf);

    $actor = '328601656659017732';

    // Create draft (is_published = 0)
    $created = narrrfs_owner_world_save($db, [
        'blueprint' => sample_valid_blueprint(),
        'is_published' => 0,
        'sort_order' => 10,
        'idempotency_key' => 'idem_create_world_bp_0001',
    ], $actor);
    world_bp_assert($created['replayed'] === false && $created['action'] === 'created', 'draft created cleanly');
    $rowId = $created['item']['row_id'];
    $fp1 = $created['item']['edit_fingerprint'];
    world_bp_assert($rowId === 1 && $created['item']['enemy_standard_count'] === 1 && $created['item']['glyph_count'] === 4, 'counts tracked accurately');

    // Exact idempotency replay
    $replayed = narrrfs_owner_world_save($db, [
        'blueprint' => sample_valid_blueprint(),
        'is_published' => 0,
        'sort_order' => 10,
        'idempotency_key' => 'idem_create_world_bp_0001',
    ], $actor);
    world_bp_assert($replayed['replayed'] === true && $replayed['item']['row_id'] === 1, 'idempotency replay returns original receipt without duplicate row');

    // Reused idempotency key with mutated payload must fail 409
    try {
        narrrfs_owner_world_save($db, [
            'blueprint' => sample_valid_blueprint('LEVEL3_ABC_GLYPH_CRYPT_01', 'CHEESE'),
            'is_published' => 0,
            'sort_order' => 10,
            'idempotency_key' => 'idem_create_world_bp_0001',
        ], $actor);
        throw new RuntimeException('reused idempotency key accepted');
    } catch (OwnerWorldBlueprintException $e) {
        world_bp_assert($e->status === 409 && $e->publicCode === 'idempotency_key_reused', 'idempotency key reuse rejected');
    }

    // Read-only public feed hides unpublished drafts
    $roDb = new SQLite3($tmpDbFile, SQLITE3_OPEN_READONLY);
    $roDb->exec('PRAGMA query_only = ON');
    $pubEmpty = narrrfs_public_world_published_list($roDb, 'LEVEL3');
    world_bp_assert($pubEmpty['blueprints'] === [], 'unpublished draft hidden from public 3D game feed');

    // Toggle publish LIVE -> visible in public feed
    $toggled = narrrfs_owner_world_toggle($db, [
        'row_id' => $rowId,
        'expected_fingerprint' => $fp1,
        'is_published' => 1,
        'idempotency_key' => 'idem_publish_world_bp_0002',
    ], $actor);
    world_bp_assert($toggled['action'] === 'published' && $toggled['item']['is_published'] === 1, 'blueprint published live');
    $fp2 = $toggled['item']['edit_fingerprint'];

    $pubLive = narrrfs_public_world_published_list($roDb, 'LEVEL3');
    world_bp_assert(count($pubLive['blueprints']) === 1 && $pubLive['blueprints'][0]['id'] === 'LEVEL3_ABC_GLYPH_CRYPT_01', 'published blueprint served by read-only feed');

    // Stale fingerprint race rejection
    try {
        narrrfs_owner_world_save($db, [
            'row_id' => $rowId,
            'expected_fingerprint' => $fp1,
            'blueprint' => sample_valid_blueprint('LEVEL3_ABC_GLYPH_CRYPT_01', 'CHEESE'),
            'is_published' => 1,
            'sort_order' => 10,
            'idempotency_key' => 'idem_stale_fp_world_bp_0003',
        ], $actor);
        throw new RuntimeException('stale fingerprint accepted');
    } catch (OwnerWorldBlueprintException $e) {
        world_bp_assert($e->status === 409 && $e->publicCode === 'version_conflict', 'stale expected_fingerprint rejected');
    }

    // Immutable blueprint_id on update
    try {
        narrrfs_owner_world_save($db, [
            'row_id' => $rowId,
            'expected_fingerprint' => $fp2,
            'blueprint' => sample_valid_blueprint('RENAMED_ID_FORBIDDEN', 'MICE'),
            'is_published' => 1,
            'sort_order' => 10,
            'idempotency_key' => 'idem_rename_id_world_bp_0004',
        ], $actor);
        throw new RuntimeException('renamed blueprint_id accepted');
    } catch (OwnerWorldBlueprintException $e) {
        world_bp_assert($e->status === 409 && $e->publicCode === 'blueprint_id_immutable', 'immutable blueprint_id enforced');
    }

    // Server-side Premium Boss Cap (Max 1 Phoenix / Alien Spider per room)
    $twoBossBp = sample_valid_blueprint('LEVEL6_DOUBLE_BOSS_ILLEGAL');
    $twoBossBp['enemies'] = [
        ['id' => 'b1', 'modelId' => 'phoenix', 'name' => 'Phoenix', 'archetype' => 'ranged_flyer', 'x' => -10, 'z' => -10, 'hp' => 450],
        ['id' => 'b2', 'modelId' => 'alien_spider', 'name' => 'Spider', 'archetype' => 'patrol_guard', 'x' => 10, 'z' => -10, 'hp' => 480],
    ];
    try {
        narrrfs_owner_world_save($db, [
            'blueprint' => $twoBossBp,
            'is_published' => 1,
            'idempotency_key' => 'idem_double_boss_world_bp_0005',
        ], $actor);
        throw new RuntimeException('2 premium bosses accepted');
    } catch (OwnerWorldBlueprintException $e) {
        world_bp_assert($e->status === 422 && $e->publicCode === 'premium_boss_cap_exceeded', 'premium_boss > 1 cap enforced server-side');
    }

    // Immutable audit trigger check
    $auditProtected = false;
    try {
        $db->exec("DELETE FROM tbl_owner_world_blueprints_audit WHERE audit_id = 1");
    } catch (Throwable) {
        $auditProtected = true;
    }
    world_bp_assert($auditProtected, 'immutable audit trigger blocks DELETE');
} finally {
    if ($roDb instanceof SQLite3) {
        $roDb->close();
    }
    if ($db instanceof SQLite3) {
        $db->close();
    }
    @unlink($tmpDbFile);
    @unlink($tmpDbFile . '-wal');
    @unlink($tmpDbFile . '-shm');
}

echo "PASS: Owner Control 3D World, Enemy AI & ABC Glyph Foundry V1 (policies, containment, migration SHA-256, BEGIN IMMEDIATE, tier caps, audit, read-only delivery)\n";
