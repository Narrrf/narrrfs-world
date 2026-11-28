<?php
declare(strict_types=1);

ini_set('session.save_path', sys_get_temp_dir());
require_once __DIR__ . '/api/config/admin-authorization.php';
require_once __DIR__ . '/api/lib/owner-player-gifts-v1.php';

function gift_test_assert(bool $ok, string $label): void
{
    if (!$ok) {
        throw new RuntimeException('FAIL: ' . $label);
    }
}

function gift_test_fixture(): SQLite3
{
    $db = new SQLite3(':memory:');
    $db->enableExceptions(true);
    // Include the exact legacy FK on tbl_genetic_item_history referencing dropped "tbl_user_genetic_items_old"
    // to verify transactions keep PRAGMA foreign_keys = OFF just like production SQLite.
    $db->exec(
        "CREATE TABLE tbl_users (discord_id TEXT PRIMARY KEY);
        CREATE TABLE tbl_store_items (item_id INTEGER PRIMARY KEY, item_name TEXT NOT NULL, price INTEGER NOT NULL, is_active INTEGER DEFAULT 1, active INTEGER DEFAULT 1);
        CREATE TABLE tbl_user_inventory (inventory_id INTEGER PRIMARY KEY AUTOINCREMENT, user_id TEXT NOT NULL, item_id INTEGER NOT NULL, quantity INTEGER DEFAULT 1, acquired_at DATETIME DEFAULT CURRENT_TIMESTAMP, UNIQUE(user_id, item_id));
        CREATE TABLE tbl_admin_inventory_actions (action_id INTEGER PRIMARY KEY AUTOINCREMENT, admin_username TEXT NOT NULL, action_type TEXT NOT NULL, user_id TEXT NOT NULL, item_id INTEGER, item_name TEXT, quantity INTEGER, item_value INTEGER, action_timestamp DATETIME DEFAULT CURRENT_TIMESTAMP);
        CREATE TABLE tbl_genetic_trait_catalog (catalog_id INTEGER PRIMARY KEY AUTOINCREMENT, trait_type TEXT NOT NULL, trait_value TEXT NOT NULL, display_title TEXT NOT NULL, is_active INTEGER NOT NULL DEFAULT 1, is_visible INTEGER NOT NULL DEFAULT 1);
        CREATE TABLE tbl_user_genetic_items (genetic_item_id INTEGER PRIMARY KEY AUTOINCREMENT, user_id TEXT NOT NULL, catalog_id INTEGER NOT NULL, trait_type TEXT NOT NULL, trait_value TEXT NOT NULL, current_level INTEGER NOT NULL DEFAULT 1, upgrade_status TEXT NOT NULL DEFAULT 'idle', acquired_method TEXT NOT NULL DEFAULT 'shop', is_listed_for_sale INTEGER NOT NULL DEFAULT 0, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME DEFAULT CURRENT_TIMESTAMP);
        CREATE TABLE tbl_genetic_item_history (history_id INTEGER PRIMARY KEY AUTOINCREMENT, genetic_item_id INTEGER NULL, listing_id INTEGER NULL, user_id TEXT NOT NULL, action_type TEXT NOT NULL, old_value_json TEXT NOT NULL DEFAULT '{}', new_value_json TEXT NOT NULL DEFAULT '{}', admin_user_id TEXT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (genetic_item_id) REFERENCES \"tbl_user_genetic_items_old\"(genetic_item_id));
        INSERT INTO tbl_users VALUES ('111111111111111111'), ('222222222222222222');
        INSERT INTO tbl_store_items VALUES (21, 'Space Triple Shot Core', 500000, 1, 1), (59, 'Empire NFT', 5000000, 1, 1), (60, 'Inactive Crate', 1000, 0, 0);
        INSERT INTO tbl_genetic_trait_catalog VALUES (49, 'Accessories', 'Angel Wings', 'Angel Wings', 1, 1), (50, 'Outfit', 'Retired Suit', 'Retired Suit', 0, 0);"
    );
    $db->exec((string)file_get_contents(__DIR__ . '/db/migrations/20261128_owner_control_store_genetic_v1.sql'));
    return $db;
}

// 1. Default-off policies & authorization gates
$flags = ['NARRRFS_OWNER_PLAYER_STORE_GIFT_ENABLED', 'NARRRFS_OWNER_PLAYER_GENETIC_GIFT_ENABLED'];
$prior = [];
foreach ($flags as $flag) {
    $prior[$flag] = getenv($flag);
    putenv($flag);
}
$policiesOff = (require __DIR__ . '/api/config/admin-route-policies.php')['routes'];
gift_test_assert(($policiesOff['owner_control.player_adjustment.store_gift.v1']['enabled'] ?? null) === false, 'store_gift default off');
gift_test_assert(($policiesOff['owner_control.player_adjustment.genetic_gift.v1']['enabled'] ?? null) === false, 'genetic_gift default off');

foreach ($flags as $flag) {
    putenv($flag . '=1');
}
$policiesOn = (require __DIR__ . '/api/config/admin-route-policies.php')['routes'];
$owner = '222222222222222222';
$user = '111111111111111111';
$now = 2000000000;
$token = str_repeat('c', 64);
foreach (['store_gift', 'genetic_gift'] as $kind) {
    $scope = 'owner_control.player_adjustment.' . $kind . '.v1';
    $session = [
        'discord_id' => $owner,
        NARRRFS_ADMIN_PROVENANCE_SESSION_KEY => NARRRFS_ADMIN_AUTH_PROVENANCE,
        NARRRFS_ADMIN_AUTH_ISSUED_AT_SESSION_KEY => $now,
        NARRRFS_ADMIN_AUTH_LAST_SEEN_AT_SESSION_KEY => $now,
        NARRRFS_ADMIN_AUTH_EXPIRES_AT_SESSION_KEY => $now + 43200,
        NARRRFS_ADMIN_CSRF_SESSION_KEY => $token,
        NARRRFS_ADMIN_CSRF_ISSUED_AT_SESSION_KEY => $now,
        NARRRFS_ADMIN_CSRF_SCOPE_SESSION_KEY => $scope,
    ];
    $req = ['method' => 'POST', 'contentType' => 'application/json', 'origin' => 'https://narrrfs.world', 'csrfToken' => $token];
    gift_test_assert(narrrfs_admin_authorization_decision($policiesOn[$scope], $session, $req, [$owner], $now)['allowed'] === true, 'owner allowed ' . $kind);
    gift_test_assert(narrrfs_admin_authorization_decision($policiesOn[$scope], [], $req, [$owner], $now)['status'] === 401, 'anon denied ' . $kind);
}
foreach ($flags as $flag) {
    $prior[$flag] === false ? putenv($flag) : putenv($flag . '=' . $prior[$flag]);
}

// Check CSRF issuer accepts new actions cleanly
$csrfSource = (string)file_get_contents(__DIR__ . '/api/owner-control/v1/player-adjustment-csrf.php');
gift_test_assert(str_contains($csrfSource, "'store_gift'") && str_contains($csrfSource, "'genetic_gift'"), 'player-adjustment-csrf supports store_gift & genetic_gift');

// 2. Store Gift domain rules
$db = gift_test_fixture();
$g1 = narrrfs_owner_player_store_gift($db, [
    'user_id' => $user,
    'action' => 'add',
    'item_id' => 59,
    'amount' => 2,
    'reason' => 'Giveaway prize payout',
    'idempotency_key' => 'gift_store_key_0001',
], $owner);
gift_test_assert(!$g1['replayed'] && $g1['before'] === 0 && $g1['after'] === 2, 'store gift add');
gift_test_assert(narrrfs_owner_player_store_gift($db, [
    'user_id' => $user,
    'action' => 'add',
    'item_id' => 59,
    'amount' => 2,
    'reason' => 'Giveaway prize payout',
    'idempotency_key' => 'gift_store_key_0001',
], $owner)['replayed'] === true, 'store gift replay');
gift_test_assert((int)$db->querySingle("SELECT quantity FROM tbl_user_inventory WHERE user_id = '{$user}' AND item_id = 59") === 2, 'inventory qty stays 2 after replay');
gift_test_assert((int)$db->querySingle('SELECT COUNT(*) FROM tbl_admin_inventory_actions') === 1, 'admin inventory action mirrored');

$gRem = narrrfs_owner_player_store_gift($db, [
    'user_id' => $user,
    'action' => 'remove',
    'item_id' => 59,
    'amount' => 1,
    'reason' => 'Correction adjustment',
    'idempotency_key' => 'gift_store_key_0002',
], $owner);
gift_test_assert($gRem['after'] === 1, 'store gift remove');

// Inactive store item blocked on add
try {
    narrrfs_owner_player_store_gift($db, [
        'user_id' => $user,
        'action' => 'add',
        'item_id' => 60,
        'amount' => 1,
        'reason' => 'Should fail inactive',
        'idempotency_key' => 'gift_store_key_0003',
    ], $owner);
    throw new RuntimeException('inactive store item gifted');
} catch (OwnerPlayerGiftException $e) {
    gift_test_assert($e->publicCode === 'item_inactive', 'inactive store item rejected');
}

// Arcade unlock item #21 allows 1, rejects 2nd copy
narrrfs_owner_player_store_gift($db, [
    'user_id' => $user,
    'action' => 'add',
    'item_id' => 21,
    'amount' => 1,
    'reason' => 'Arcade perk grant',
    'idempotency_key' => 'gift_store_arcade_0001',
], $owner);
try {
    narrrfs_owner_player_store_gift($db, [
        'user_id' => $user,
        'action' => 'add',
        'item_id' => 21,
        'amount' => 1,
        'reason' => 'Duplicate arcade perk',
        'idempotency_key' => 'gift_store_arcade_0002',
    ], $owner);
    throw new RuntimeException('duplicate arcade unlock gifted');
} catch (OwnerPlayerGiftException $e) {
    gift_test_assert($e->publicCode === 'arcade_unlock_already_owned', 'arcade 1-per-user unlock cap enforced');
}

// 3. Genetic Gift domain rules (max 2 copies + tbl_genetic_item_history pairing)
$gen1 = narrrfs_owner_player_genetic_gift($db, [
    'user_id' => $user,
    'catalog_id' => 49,
    'reason' => 'Manual Angel Wings giveaway delivery',
    'idempotency_key' => 'gift_gen_key_0001',
], $owner);
gift_test_assert(!$gen1['replayed'] && $gen1['before'] === 0 && $gen1['after'] === 1 && $gen1['genetic_item_id'] >= 1, 'genetic gift copy 1');
gift_test_assert(narrrfs_owner_player_genetic_gift($db, [
    'user_id' => $user,
    'catalog_id' => 49,
    'reason' => 'Manual Angel Wings giveaway delivery',
    'idempotency_key' => 'gift_gen_key_0001',
], $owner)['replayed'] === true, 'genetic gift replay');

$gen2 = narrrfs_owner_player_genetic_gift($db, [
    'user_id' => $user,
    'catalog_id' => 49,
    'reason' => 'Second copy grant',
    'idempotency_key' => 'gift_gen_key_0002',
], $owner);
gift_test_assert($gen2['before'] === 1 && $gen2['after'] === 2, 'genetic gift copy 2');
gift_test_assert((int)$db->querySingle("SELECT COUNT(*) FROM tbl_genetic_item_history WHERE action_type = 'owner_gift' AND user_id = '{$user}'") === 2, 'genetic item history paired');

try {
    narrrfs_owner_player_genetic_gift($db, [
        'user_id' => $user,
        'catalog_id' => 49,
        'reason' => 'Over cap grant',
        'idempotency_key' => 'gift_gen_key_0003',
    ], $owner);
    throw new RuntimeException('3rd genetic copy granted');
} catch (OwnerPlayerGiftException $e) {
    gift_test_assert($e->publicCode === 'max_genetic_copies_reached', '2-copy genetic cap enforced');
}

try {
    narrrfs_owner_player_genetic_gift($db, [
        'user_id' => $user,
        'catalog_id' => 50,
        'reason' => 'Inactive genetic grant',
        'idempotency_key' => 'gift_gen_key_0004',
    ], $owner);
    throw new RuntimeException('inactive genetic item granted');
} catch (OwnerPlayerGiftException $e) {
    gift_test_assert($e->publicCode === 'catalog_item_inactive', 'inactive genetic catalog item rejected');
}
$db->close();

// 4. Rollback on history / audit / receipt abort
foreach (['tbl_genetic_item_history', 'tbl_owner_player_gift_audit', 'tbl_owner_player_gift_receipts'] as $table) {
    $db = gift_test_fixture();
    $db->exec("CREATE TRIGGER fail_{$table} BEFORE INSERT ON {$table} BEGIN SELECT RAISE(ABORT, 'abort_test'); END;");
    try {
        narrrfs_owner_player_genetic_gift($db, [
            'user_id' => $user,
            'catalog_id' => 49,
            'reason' => 'Rollback genetic gift',
            'idempotency_key' => 'gift_gen_rb_0001',
        ], $owner);
        throw new RuntimeException('rollback failure not raised');
    } catch (Throwable $e) {
        if ($e->getMessage() === 'rollback failure not raised') {
            throw $e;
        }
    }
    gift_test_assert((int)$db->querySingle('SELECT COUNT(*) FROM tbl_user_genetic_items') === 0, 'genetic gift rolled back on ' . $table);
    $db->close();
}

echo "PASS: Owner Control Player Store & Genetic Gifts V1 (policies, caps, history, replay, rollback)\n";
