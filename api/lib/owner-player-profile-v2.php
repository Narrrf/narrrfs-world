<?php
declare(strict_types=1);

/**
 * Owner Control Player Profile Center V2 read model.
 *
 * This is a SELECT-only projection for an already-authorized owner request.
 * It never treats the profile UI as authority to grant inventory, change
 * Genetic Items, or change Genesis ownership. Those operations remain in
 * their separate guarded endpoints and transactions.
 */

function narrrfs_owner_profile_v2_rows(SQLite3 $db, string $sql, string $userId, int $limit = 0): array
{
    $statement = $db->prepare($sql);
    if (!$statement instanceof SQLite3Stmt) {
        throw new RuntimeException('Profile query preparation failed.');
    }
    $statement->bindValue(':id', $userId, SQLITE3_TEXT);
    if ($limit > 0) {
        $statement->bindValue(':limit', $limit, SQLITE3_INTEGER);
    }
    $result = $statement->execute();
    if (!$result instanceof SQLite3Result) {
        throw new RuntimeException('Profile query execution failed.');
    }
    $rows = [];
    while (($row = $result->fetchArray(SQLITE3_ASSOC)) !== false) {
        $rows[] = $row;
    }
    $result->finalize();
    $statement->close();
    return $rows;
}

/**
 * Return the bounded, owner-only profile projection for one Discord user.
 *
 * The caller must open a read-only SQLite handle and authenticate before
 * calling this function. Missing slot entitlement remains compatible with the
 * established one-slot default; no row is created during a read.
 */
function narrrfs_owner_player_profile_v2(SQLite3 $db, string $userId): ?array
{
    $user = narrrfs_owner_profile_v2_rows(
        $db,
        'SELECT discord_id, username, avatar_url, created_at FROM tbl_users WHERE discord_id = :id LIMIT 1',
        $userId
    );
    if ($user === []) {
        return null;
    }

    $roles = narrrfs_owner_profile_v2_rows($db,
        'SELECT role_name, timestamp FROM tbl_user_roles WHERE user_id = :id ORDER BY role_name COLLATE NOCASE ASC LIMIT :limit', $userId, 25);
    $gameSummary = narrrfs_owner_profile_v2_rows($db,
        'SELECT COALESCE(game, \'Unknown\') AS game, COUNT(*) AS entry_count, MAX(timestamp) AS latest_record
         FROM tbl_user_scores WHERE user_id = :id GROUP BY COALESCE(game, \'Unknown\')
         ORDER BY entry_count DESC, game ASC LIMIT :limit', $userId, 25);
    $recentScores = narrrfs_owner_profile_v2_rows($db,
        'SELECT id, game, score, source, season, timestamp FROM tbl_user_scores
         WHERE user_id = :id ORDER BY timestamp DESC, id DESC LIMIT :limit', $userId, 25);
    $inventory = narrrfs_owner_profile_v2_rows($db,
        'SELECT ui.inventory_id, ui.item_id, ui.quantity, ui.acquired_at, si.item_name, si.description, si.image_url
         FROM tbl_user_inventory ui JOIN tbl_store_items si ON ui.item_id = si.item_id
         WHERE ui.user_id = :id ORDER BY ui.acquired_at DESC, ui.inventory_id DESC LIMIT :limit', $userId, 100);
    $achievements = narrrfs_owner_profile_v2_rows($db,
        'SELECT achievement_id, season_id, game, highest_score, dspoinc_earned, achieved_at
         FROM tbl_user_season_achievements WHERE user_id = :id
         ORDER BY achieved_at DESC, achievement_id DESC LIMIT :limit', $userId, 25);

    // Ownership is the authoritative Genesis identity layer. Only verified
    // Genesis records for this player are displayed; a custom mouse name never
    // changes the token or ownership record.
    $verifiedMice = narrrfs_owner_profile_v2_rows($db,
        "SELECT o.token_id, o.collection, o.nft_name, o.image_url, o.verified_at,
                COALESCE(NULLIF(TRIM(cn.custom_name), ''), NULLIF(TRIM(o.nft_name), ''), 'Unnamed Genesis') AS display_name
         FROM tbl_nft_ownership o
         LEFT JOIN tbl_nft_custom_names cn
           ON cn.user_id = o.user_id AND cn.token_id = o.token_id AND cn.collection = o.collection
         WHERE o.user_id = :id AND LOWER(COALESCE(o.collection, '')) = 'genesis' AND COALESCE(o.is_verified, 0) = 1
         ORDER BY COALESCE(o.verified_at, o.last_seen_at, o.acquired_at, '') DESC, o.token_id ASC LIMIT :limit",
        $userId,
        100
    );

    // Genetic Item rows remain permanent player state. The catalog join adds
    // a display label only and does not infer eligibility for use or upgrades.
    $geneticItems = narrrfs_owner_profile_v2_rows($db,
        "SELECT ugi.genetic_item_id, ugi.catalog_id, ugi.trait_type, ugi.trait_value, ugi.current_level,
                ugi.upgrade_status, ugi.upgrade_ends_at, ugi.acquired_method, ugi.is_listed_for_sale,
                COALESCE(NULLIF(TRIM(gtc.display_title), ''), ugi.trait_value) AS display_title
         FROM tbl_user_genetic_items ugi
         LEFT JOIN tbl_genetic_trait_catalog gtc ON gtc.catalog_id = ugi.catalog_id
         WHERE ugi.user_id = :id
         ORDER BY ugi.current_level DESC, LOWER(COALESCE(gtc.display_title, ugi.trait_value, '')) ASC, ugi.genetic_item_id ASC
         LIMIT :limit",
        $userId,
        100
    );

    $slotLimit = 1;
    $slotTable = $db->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'tbl_user_genetic_upgrade_slots'");
    if (!$slotTable instanceof SQLite3Result) {
        throw new RuntimeException('Entitlement table inspection failed.');
    }
    $slotTableExists = $slotTable->fetchArray(SQLITE3_ASSOC) !== false;
    $slotTable->finalize();
    if ($slotTableExists) {
        $limits = narrrfs_owner_profile_v2_rows($db,
            'SELECT upgrade_slots FROM tbl_user_genetic_upgrade_slots WHERE user_id = :id LIMIT 1', $userId);
        $value = trim((string)($limits[0]['upgrade_slots'] ?? ''));
        if (preg_match('/^[1-3]$/D', $value) === 1) {
            $slotLimit = (int)$value;
        }
    }
    $occupied = narrrfs_owner_profile_v2_rows($db,
        "SELECT COUNT(*) AS occupied FROM tbl_user_genetic_items WHERE user_id = :id
         AND upgrade_status IN ('upgrading', 'ready_to_claim')", $userId);
    $slotOccupied = (int)($occupied[0]['occupied'] ?? 0);

    // Catalog summaries are owner-only convenience data for the existing gift
    // endpoints. They are bounded, active-only, and do not enable a mutation.
    $storeGiftCatalog = narrrfs_owner_profile_v2_rows($db,
        'SELECT item_id, item_name FROM tbl_store_items
         WHERE COALESCE(is_active, active, 1) = 1 ORDER BY item_name COLLATE NOCASE ASC, item_id ASC LIMIT :limit', $userId, 200);
    $geneticGiftCatalog = narrrfs_owner_profile_v2_rows($db,
        'SELECT catalog_id, trait_type, trait_value, display_title FROM tbl_genetic_trait_catalog
         WHERE is_active = 1 ORDER BY display_title COLLATE NOCASE ASC, catalog_id ASC LIMIT :limit', $userId, 200);

    return [
        'player' => $user[0],
        'roles' => $roles,
        'game_summary' => $gameSummary,
        'recent_score_entries' => $recentScores,
        'regular_inventory' => $inventory,
        'season_achievements' => $achievements,
        'verified_genesis_mice' => $verifiedMice,
        'genetic_items' => $geneticItems,
        'genetic_upgrade_slots' => [
            'limit' => $slotLimit,
            'occupied' => $slotOccupied,
            'available' => max(0, $slotLimit - $slotOccupied),
        ],
        'gift_catalogs' => [
            'store_items' => $storeGiftCatalog,
            'genetic_items' => $geneticGiftCatalog,
        ],
        'limits' => [
            'roles' => 25,
            'game_summary' => 25,
            'recent_score_entries' => 25,
            'regular_inventory' => 100,
            'season_achievements' => 25,
            'verified_genesis_mice' => 100,
            'genetic_items' => 100,
            'gift_catalogs' => 200,
        ],
    ];
}
