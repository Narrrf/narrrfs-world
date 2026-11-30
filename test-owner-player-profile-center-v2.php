<?php
declare(strict_types=1);

require_once __DIR__ . '/api/lib/owner-player-profile-v2.php';

function profile_center_check(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $label);
    }
}

function profile_center_fixture(): SQLite3
{
    $db = new SQLite3(':memory:');
    $db->enableExceptions(true);
    $db->exec("CREATE TABLE tbl_users (discord_id TEXT PRIMARY KEY, username TEXT, avatar_url TEXT, created_at TEXT);
        CREATE TABLE tbl_user_roles (user_id TEXT, role_name TEXT, timestamp TEXT);
        CREATE TABLE tbl_user_scores (id INTEGER PRIMARY KEY, user_id TEXT, game TEXT, score INTEGER, source TEXT, season TEXT, timestamp TEXT);
        CREATE TABLE tbl_store_items (item_id INTEGER PRIMARY KEY, item_name TEXT, description TEXT, image_url TEXT, is_active INTEGER, active INTEGER);
        CREATE TABLE tbl_user_inventory (inventory_id INTEGER PRIMARY KEY, user_id TEXT, item_id INTEGER, quantity INTEGER, acquired_at TEXT);
        CREATE TABLE tbl_user_season_achievements (achievement_id INTEGER PRIMARY KEY, user_id TEXT, season_id TEXT, game TEXT, highest_score INTEGER, dspoinc_earned INTEGER, achieved_at TEXT);
        CREATE TABLE tbl_nft_ownership (ownership_id INTEGER PRIMARY KEY, user_id TEXT, token_id TEXT, collection TEXT, nft_name TEXT, image_url TEXT, is_verified INTEGER, verified_at TEXT, last_seen_at TEXT, acquired_at TEXT);
        CREATE TABLE tbl_nft_custom_names (custom_name_id INTEGER PRIMARY KEY, user_id TEXT, token_id TEXT, collection TEXT, custom_name TEXT);
        CREATE TABLE tbl_genetic_trait_catalog (catalog_id INTEGER PRIMARY KEY, trait_type TEXT, trait_value TEXT, display_title TEXT, is_active INTEGER);
        CREATE TABLE tbl_user_genetic_items (genetic_item_id INTEGER PRIMARY KEY, user_id TEXT, catalog_id INTEGER, trait_type TEXT, trait_value TEXT, current_level INTEGER, upgrade_status TEXT, upgrade_ends_at TEXT, acquired_method TEXT, is_listed_for_sale INTEGER);
        CREATE TABLE tbl_user_genetic_upgrade_slots (user_id TEXT PRIMARY KEY, upgrade_slots INTEGER);
        INSERT INTO tbl_users VALUES ('111111111111111111', 'Profile Mouse', '', '2026-01-01'), ('222222222222222222', 'Other Mouse', '', '2026-01-01');
        INSERT INTO tbl_user_roles VALUES ('111111111111111111', 'Holder', '2026-01-02');
        INSERT INTO tbl_user_scores VALUES (1, '111111111111111111', 'Cheese Runner', 99, 'game', '17', '2026-01-03');
        INSERT INTO tbl_store_items VALUES (10, 'Active Cheese', 'test', '', 1, 1), (11, 'Inactive Cheese', 'test', '', 0, 0);
        INSERT INTO tbl_user_inventory VALUES (1, '111111111111111111', 10, 3, '2026-01-04');
        INSERT INTO tbl_user_season_achievements VALUES (1, '111111111111111111', '17', 'Cheese Runner', 99, 10, '2026-01-05');
        INSERT INTO tbl_nft_ownership VALUES (1, '111111111111111111', 'token-verified', 'genesis', 'Genesis 1', '', 1, '2026-01-06', '2026-01-06', '2026-01-06'), (2, '111111111111111111', 'token-unverified', 'genesis', 'Genesis 2', '', 0, '', '', ''), (3, '111111111111111111', 'token-other', 'other', 'Other', '', 1, '2026-01-06', '', '');
        INSERT INTO tbl_nft_custom_names VALUES (1, '111111111111111111', 'token-verified', 'genesis', 'Captain Cheese');
        INSERT INTO tbl_genetic_trait_catalog VALUES (50, 'Accessories', 'Cape', 'Golden Cape', 1), (51, 'Accessories', 'Hidden', 'Hidden Item', 0);
        INSERT INTO tbl_user_genetic_items VALUES (1, '111111111111111111', 50, 'Accessories', 'Cape', 2, 'upgrading', '2026-01-07', 'owner_gift', 0), (2, '111111111111111111', 50, 'Accessories', 'Cape', 1, 'ready_to_claim', '2026-01-08', 'shop', 0);
        INSERT INTO tbl_user_genetic_upgrade_slots VALUES ('111111111111111111', 2);");
    return $db;
}

$db = profile_center_fixture();
$before = (int)$db->querySingle('SELECT total_changes()');
$profile = narrrfs_owner_player_profile_v2($db, '111111111111111111');
profile_center_check(is_array($profile), 'profile returned');
profile_center_check((int)$db->querySingle('SELECT total_changes()') === $before, 'read model has no SQLite writes');
profile_center_check(($profile['player']['username'] ?? '') === 'Profile Mouse', 'correct player returned');
profile_center_check(count($profile['verified_genesis_mice']) === 1, 'only verified Genesis ownership returned');
profile_center_check(($profile['verified_genesis_mice'][0]['display_name'] ?? '') === 'Captain Cheese', 'custom mouse name overrides display label only');
profile_center_check(count($profile['genetic_items']) === 2 && ($profile['genetic_items'][0]['display_title'] ?? '') === 'Golden Cape', 'Genetic Item catalog projection returned');
profile_center_check($profile['genetic_upgrade_slots'] === ['limit' => 2, 'occupied' => 2, 'available' => 0], 'slot capacity and occupied state returned');
profile_center_check(count($profile['gift_catalogs']['store_items']) === 1 && (int)$profile['gift_catalogs']['store_items'][0]['item_id'] === 10, 'only active Store catalog is offered');
profile_center_check(count($profile['gift_catalogs']['genetic_items']) === 1 && (int)$profile['gift_catalogs']['genetic_items'][0]['catalog_id'] === 50, 'only active Genetic catalog is offered');
profile_center_check(narrrfs_owner_player_profile_v2($db, '222222222222222222') !== null, 'empty valid profile is supported');
profile_center_check(narrrfs_owner_player_profile_v2($db, '333333333333333333') === null, 'missing player remains absent');
$db->close();

$endpoint = (string)file_get_contents(__DIR__ . '/api/owner-control/v1/player-profile.php');
$ui = (string)file_get_contents(__DIR__ . '/owner-control/v1/player-profiles.php');
$containment = (string)file_get_contents(__DIR__ . '/deploy/apache/narrrfs-emergency-containment.conf');
profile_center_check(str_contains($endpoint, 'SQLITE3_OPEN_READONLY') && str_contains($endpoint, 'PRAGMA query_only = ON'), 'profile endpoint remains read-only');
profile_center_check(str_contains($ui, '/api/owner-control/v1/player-store-gift.php') && str_contains($ui, '/api/owner-control/v1/player-genetic-gift.php'), 'UI delegates Store and Genetic grants to existing endpoints');
profile_center_check(str_contains($ui, '/api/owner-control/v1/genetic-slot-grant.php') && str_contains($ui, "reason:'1k_mint_contest'"), 'UI preserves restricted slot grant contract');
profile_center_check(!str_contains($ui, "action:'remove'") && !str_contains($ui, 'action:"remove"'), 'profile UI offers no remove action');
profile_center_check(str_contains($containment, '/api/owner-control/v1/genetic-slot-grant\\.php'), 'containment explicitly allows guarded slot endpoint');

echo "PASS: Owner Player Profile Center V2 read projection and guarded-action wiring\n";
