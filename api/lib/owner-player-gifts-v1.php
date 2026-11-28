<?php
declare(strict_types=1);

/**
 * Owner Control Player Gifts V1 domain service.
 *
 * Extends Player Adjustments beyond the 3 Lab Elixirs by supporting:
 * 1) Store item gift/remove across tbl_store_items (enforcing active check on add
 *    and 1-per-user cap on lifetime Arcade unlocks 21..26), and
 * 2) Genetic item gift across tbl_genetic_trait_catalog (creating 1 level-1 idle
 *    row in tbl_user_genetic_items, enforcing the 2-copy cap per trait_type+trait_value,
 *    and pairing every grant with tbl_genetic_item_history + immutable owner audit/receipts).
 *
 * IMPORTANT: Never enable PRAGMA foreign_keys = ON on this handle because legacy
 * production tbl_genetic_item_history references dropped "tbl_user_genetic_items_old".
 */
final class OwnerPlayerGiftException extends RuntimeException
{
    public function __construct(public readonly int $status, public readonly string $publicCode)
    {
        parent::__construct($publicCode);
    }
}

const OWNER_GIFT_ONE_PER_USER_ARCADE_ITEM_IDS = [21, 22, 23, 24, 25, 26];
const OWNER_GIFT_GENETIC_MAX_COPIES = 2;

function narrrfs_owner_gift_fetch_one(SQLite3Stmt $statement): ?array
{
    $result = $statement->execute();
    if (!$result instanceof SQLite3Result) {
        throw new RuntimeException('Player gift query failed.');
    }
    $row = $result->fetchArray(SQLITE3_ASSOC);
    $result->finalize();
    return is_array($row) ? $row : null;
}

function narrrfs_owner_gift_validate_common(array $input, string $actor): array
{
    if (!preg_match('/^\d{17,20}$/D', $actor)) {
        throw new OwnerPlayerGiftException(400, 'invalid_request');
    }
    $user = $input['user_id'] ?? null;
    $reason = $input['reason'] ?? null;
    $key = $input['idempotency_key'] ?? null;
    if (
        !is_string($user)
        || preg_match('/^\d{17,20}$/D', $user) !== 1
        || !is_string($reason)
        || strlen(trim($reason)) < 4
        || strlen(trim($reason)) > 256
        || preg_match('/[\x00-\x1F\x7F]/', $reason) === 1
        || !is_string($key)
        || preg_match('/^[A-Za-z0-9_-]{16,128}$/D', $key) !== 1
    ) {
        throw new OwnerPlayerGiftException(400, 'invalid_request');
    }
    return [$user, trim($reason), $key];
}

/** Gift or remove any Store catalog item on one Discord user's tbl_user_inventory. */
function narrrfs_owner_player_store_gift(SQLite3 $db, array $input, string $actor): array
{
    $expected = ['action', 'amount', 'idempotency_key', 'item_id', 'reason', 'user_id'];
    $keys = array_keys($input);
    sort($keys);
    if ($keys !== $expected) {
        throw new OwnerPlayerGiftException(400, 'invalid_request');
    }

    [$user, $reason, $idempotencyKey] = narrrfs_owner_gift_validate_common($input, $actor);
    $action = $input['action'] ?? null;
    $amount = $input['amount'] ?? null;
    $itemId = $input['item_id'] ?? null;
    if (
        !in_array($action, ['add', 'remove'], true)
        || !is_int($amount)
        || $amount < 1
        || $amount > 1000000
        || !is_int($itemId)
        || $itemId < 1
    ) {
        throw new OwnerPlayerGiftException(400, 'invalid_request');
    }

    $signedAmount = $action === 'add' ? $amount : -$amount;
    $requestHash = hash('sha256', json_encode(['store_item', $action, $user, $itemId, $amount, $reason], JSON_THROW_ON_ERROR));
    $keyHash = hash('sha256', $actor . "\n" . $idempotencyKey);

    $db->enableExceptions(true);
    $db->busyTimeout(5000);
    $open = false;
    try {
        try {
            $db->exec('BEGIN IMMEDIATE');
            $open = true;
        } catch (Throwable $e) {
            if (in_array($db->lastErrorCode() & 255, [5, 6], true)) {
                throw new OwnerPlayerGiftException(503, 'database_busy');
            }
            throw $e;
        }

        $rStmt = $db->prepare(
            'SELECT r.request_hash, a.audit_id, a.before_value, a.after_value, a.reference_id, a.gift_kind
             FROM tbl_owner_player_gift_receipts r
             JOIN tbl_owner_player_gift_audit a ON a.audit_id = r.audit_id
             WHERE r.actor_subject = :actor AND r.idempotency_key_hash = :key LIMIT 1'
        );
        $rStmt->bindValue(':actor', $actor, SQLITE3_TEXT);
        $rStmt->bindValue(':key', $keyHash, SQLITE3_TEXT);
        $existingReceipt = narrrfs_owner_gift_fetch_one($rStmt);
        $rStmt->close();

        if ($existingReceipt !== null) {
            if (!hash_equals((string)$existingReceipt['request_hash'], $requestHash)) {
                throw new OwnerPlayerGiftException(409, 'idempotency_key_reused');
            }
            $db->exec('COMMIT');
            $open = false;
            return [
                'replayed' => true,
                'audit_id' => (int)$existingReceipt['audit_id'],
                'before' => (int)$existingReceipt['before_value'],
                'after' => (int)$existingReceipt['after_value'],
                'item_id' => (int)$existingReceipt['reference_id'],
            ];
        }

        $uStmt = $db->prepare('SELECT 1 FROM tbl_users WHERE discord_id = :id LIMIT 1');
        $uStmt->bindValue(':id', $user, SQLITE3_TEXT);
        $userExists = narrrfs_owner_gift_fetch_one($uStmt);
        $uStmt->close();
        if ($userExists === null) {
            throw new OwnerPlayerGiftException(404, 'user_not_found');
        }

        $storeCols = [];
        $colRes = $db->query('PRAGMA table_info(tbl_store_items)');
        if ($colRes instanceof SQLite3Result) {
            while (($colRow = $colRes->fetchArray(SQLITE3_ASSOC)) !== false) {
                $storeCols[(string)$colRow['name']] = true;
            }
            $colRes->finalize();
        }
        $activeSql = isset($storeCols['active']) ? 'COALESCE(is_active, active, 1)' : 'COALESCE(is_active, 1)';
        $cStmt = $db->prepare(
            "SELECT item_id, item_name, price, {$activeSql} AS effective_active FROM tbl_store_items WHERE item_id = :item LIMIT 1"
        );
        $cStmt->bindValue(':item', $itemId, SQLITE3_INTEGER);
        $catalog = narrrfs_owner_gift_fetch_one($cStmt);
        $cStmt->close();
        if ($catalog === null) {
            throw new OwnerPlayerGiftException(404, 'item_not_found');
        }
        if ($action === 'add' && (int)($catalog['effective_active'] ?? 0) !== 1) {
            throw new OwnerPlayerGiftException(409, 'item_inactive');
        }

        $invStmt = $db->prepare('SELECT quantity FROM tbl_user_inventory WHERE user_id = :user AND item_id = :item LIMIT 1');
        $invStmt->bindValue(':user', $user, SQLITE3_TEXT);
        $invStmt->bindValue(':item', $itemId, SQLITE3_INTEGER);
        $invRow = narrrfs_owner_gift_fetch_one($invStmt);
        $invStmt->close();

        if ($invRow !== null && !is_int($invRow['quantity'])) {
            throw new OwnerPlayerGiftException(409, 'invalid_inventory_quantity');
        }
        $before = $invRow !== null ? (int)$invRow['quantity'] : 0;
        if ($before < 0 || ($signedAmount < 0 && $amount > $before) || ($signedAmount > 0 && $before > PHP_INT_MAX - $amount)) {
            throw new OwnerPlayerGiftException(409, 'invalid_inventory_quantity');
        }
        if ($action === 'add' && in_array($itemId, OWNER_GIFT_ONE_PER_USER_ARCADE_ITEM_IDS, true) && ($before + $amount) > 1) {
            throw new OwnerPlayerGiftException(409, 'arcade_unlock_already_owned');
        }

        $after = $before + $signedAmount;
        if ($invRow !== null) {
            $writeStmt = $db->prepare('UPDATE tbl_user_inventory SET quantity = :quantity WHERE user_id = :user AND item_id = :item');
        } else {
            $writeStmt = $db->prepare('INSERT INTO tbl_user_inventory (user_id, item_id, quantity, acquired_at) VALUES (:user, :item, :quantity, CURRENT_TIMESTAMP)');
        }
        $writeStmt->bindValue(':quantity', $after, SQLITE3_INTEGER);
        $writeStmt->bindValue(':user', $user, SQLITE3_TEXT);
        $writeStmt->bindValue(':item', $itemId, SQLITE3_INTEGER);
        $writeRes = $writeStmt->execute();
        if (!$writeRes instanceof SQLite3Result) {
            throw new RuntimeException('Store inventory update failed.');
        }
        $writeRes->finalize();
        $writeStmt->close();

        $auditStmt = $db->prepare(
            "INSERT INTO tbl_owner_player_gift_audit
                (actor_subject, target_user_id, gift_kind, action, reference_id, genetic_item_id, signed_amount, before_value, after_value, reason)
             VALUES (:actor, :user, 'store_item', :action, :ref_id, NULL, :signed_amount, :before, :after, :reason)"
        );
        $auditStmt->bindValue(':actor', $actor, SQLITE3_TEXT);
        $auditStmt->bindValue(':user', $user, SQLITE3_TEXT);
        $auditStmt->bindValue(':action', $action, SQLITE3_TEXT);
        $auditStmt->bindValue(':ref_id', $itemId, SQLITE3_INTEGER);
        $auditStmt->bindValue(':signed_amount', $signedAmount, SQLITE3_INTEGER);
        $auditStmt->bindValue(':before', $before, SQLITE3_INTEGER);
        $auditStmt->bindValue(':after', $after, SQLITE3_INTEGER);
        $auditStmt->bindValue(':reason', $reason, SQLITE3_TEXT);
        $auditRes = $auditStmt->execute();
        if (!$auditRes instanceof SQLite3Result) {
            throw new RuntimeException('Player gift audit failed.');
        }
        $auditRes->finalize();
        $auditStmt->close();
        $auditId = (int)$db->lastInsertRowID();

        $legacyExists = (int)$db->querySingle("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'tbl_admin_inventory_actions'") === 1;
        if ($legacyExists) {
            $mirrorStmt = $db->prepare(
                'INSERT INTO tbl_admin_inventory_actions (admin_username, action_type, user_id, item_id, item_name, quantity, item_value, action_timestamp)
                 VALUES (:actor, :action_type, :user, :item_id, :item_name, :qty, :val, CURRENT_TIMESTAMP)'
            );
            $mirrorStmt->bindValue(':actor', $actor, SQLITE3_TEXT);
            $mirrorStmt->bindValue(':action_type', $action === 'add' ? 'owner_gift_add' : 'owner_gift_remove', SQLITE3_TEXT);
            $mirrorStmt->bindValue(':user', $user, SQLITE3_TEXT);
            $mirrorStmt->bindValue(':item_id', $itemId, SQLITE3_INTEGER);
            $mirrorStmt->bindValue(':item_name', (string)$catalog['item_name'], SQLITE3_TEXT);
            $mirrorStmt->bindValue(':qty', $amount, SQLITE3_INTEGER);
            $mirrorStmt->bindValue(':val', (int)($catalog['price'] ?? 0) * $amount, SQLITE3_INTEGER);
            $mirrorRes = $mirrorStmt->execute();
            if ($mirrorRes instanceof SQLite3Result) {
                $mirrorRes->finalize();
            }
            $mirrorStmt->close();
        }

        $recStmt = $db->prepare(
            'INSERT INTO tbl_owner_player_gift_receipts (actor_subject, idempotency_key_hash, request_hash, audit_id)
             VALUES (:actor, :key, :hash, :audit)'
        );
        $recStmt->bindValue(':actor', $actor, SQLITE3_TEXT);
        $recStmt->bindValue(':key', $keyHash, SQLITE3_TEXT);
        $recStmt->bindValue(':hash', $requestHash, SQLITE3_TEXT);
        $recStmt->bindValue(':audit', $auditId, SQLITE3_INTEGER);
        $recRes = $recStmt->execute();
        if (!$recRes instanceof SQLite3Result) {
            throw new RuntimeException('Player gift receipt failed.');
        }
        $recRes->finalize();
        $recStmt->close();

        if (!$db->exec('COMMIT')) {
            throw new RuntimeException('Player gift commit failed.');
        }
        $open = false;

        return [
            'replayed' => false,
            'audit_id' => $auditId,
            'before' => $before,
            'after' => $after,
            'item_id' => $itemId,
            'item_name' => (string)$catalog['item_name'],
        ];
    } catch (Throwable $e) {
        if ($open) {
            try {
                $db->exec('ROLLBACK');
            } catch (Throwable) {
                error_log('[OWNER PLAYER GIFT] store rollback failed');
            }
        }
        throw $e;
    }
}

/** Gift one copy of a Genetic Item (up to max 2 copies per exact trait) with full history pairing. */
function narrrfs_owner_player_genetic_gift(SQLite3 $db, array $input, string $actor): array
{
    $expected = ['catalog_id', 'idempotency_key', 'reason', 'user_id'];
    $keys = array_keys($input);
    sort($keys);
    if ($keys !== $expected) {
        throw new OwnerPlayerGiftException(400, 'invalid_request');
    }

    [$user, $reason, $idempotencyKey] = narrrfs_owner_gift_validate_common($input, $actor);
    $catalogId = $input['catalog_id'] ?? null;
    if (!is_int($catalogId) || $catalogId < 1) {
        throw new OwnerPlayerGiftException(400, 'invalid_request');
    }

    $requestHash = hash('sha256', json_encode(['genetic_item', 'add', $user, $catalogId, 1, $reason], JSON_THROW_ON_ERROR));
    $keyHash = hash('sha256', $actor . "\n" . $idempotencyKey);

    $db->enableExceptions(true);
    $db->busyTimeout(5000);
    $open = false;
    try {
        try {
            $db->exec('BEGIN IMMEDIATE');
            $open = true;
        } catch (Throwable $e) {
            if (in_array($db->lastErrorCode() & 255, [5, 6], true)) {
                throw new OwnerPlayerGiftException(503, 'database_busy');
            }
            throw $e;
        }

        $rStmt = $db->prepare(
            'SELECT r.request_hash, a.audit_id, a.before_value, a.after_value, a.reference_id, a.genetic_item_id
             FROM tbl_owner_player_gift_receipts r
             JOIN tbl_owner_player_gift_audit a ON a.audit_id = r.audit_id
             WHERE r.actor_subject = :actor AND r.idempotency_key_hash = :key LIMIT 1'
        );
        $rStmt->bindValue(':actor', $actor, SQLITE3_TEXT);
        $rStmt->bindValue(':key', $keyHash, SQLITE3_TEXT);
        $existingReceipt = narrrfs_owner_gift_fetch_one($rStmt);
        $rStmt->close();

        if ($existingReceipt !== null) {
            if (!hash_equals((string)$existingReceipt['request_hash'], $requestHash)) {
                throw new OwnerPlayerGiftException(409, 'idempotency_key_reused');
            }
            $db->exec('COMMIT');
            $open = false;
            return [
                'replayed' => true,
                'audit_id' => (int)$existingReceipt['audit_id'],
                'before' => (int)$existingReceipt['before_value'],
                'after' => (int)$existingReceipt['after_value'],
                'catalog_id' => (int)$existingReceipt['reference_id'],
                'genetic_item_id' => $existingReceipt['genetic_item_id'] === null ? null : (int)$existingReceipt['genetic_item_id'],
            ];
        }

        $uStmt = $db->prepare('SELECT 1 FROM tbl_users WHERE discord_id = :id LIMIT 1');
        $uStmt->bindValue(':id', $user, SQLITE3_TEXT);
        $userExists = narrrfs_owner_gift_fetch_one($uStmt);
        $uStmt->close();
        if ($userExists === null) {
            throw new OwnerPlayerGiftException(404, 'user_not_found');
        }

        $cStmt = $db->prepare(
            'SELECT catalog_id, trait_type, trait_value, display_title, is_active FROM tbl_genetic_trait_catalog WHERE catalog_id = :id LIMIT 1'
        );
        $cStmt->bindValue(':id', $catalogId, SQLITE3_INTEGER);
        $catalog = narrrfs_owner_gift_fetch_one($cStmt);
        $cStmt->close();
        if ($catalog === null) {
            throw new OwnerPlayerGiftException(404, 'catalog_item_not_found');
        }
        $traitType = trim((string)($catalog['trait_type'] ?? ''));
        $traitValue = trim((string)($catalog['trait_value'] ?? ''));
        if ((int)($catalog['is_active'] ?? 0) !== 1 || $traitType === '' || $traitValue === '') {
            throw new OwnerPlayerGiftException(409, 'catalog_item_inactive');
        }
        $displayTitle = trim((string)($catalog['display_title'] ?? $traitValue));

        $cntStmt = $db->prepare(
            'SELECT COUNT(*) AS cnt FROM tbl_user_genetic_items WHERE user_id = :user AND trait_type = :t AND trait_value = :v'
        );
        $cntStmt->bindValue(':user', $user, SQLITE3_TEXT);
        $cntStmt->bindValue(':t', $traitType, SQLITE3_TEXT);
        $cntStmt->bindValue(':v', $traitValue, SQLITE3_TEXT);
        $cntRow = narrrfs_owner_gift_fetch_one($cntStmt);
        $cntStmt->close();
        $ownedBefore = (int)($cntRow['cnt'] ?? 0);
        if ($ownedBefore >= OWNER_GIFT_GENETIC_MAX_COPIES) {
            throw new OwnerPlayerGiftException(409, 'max_genetic_copies_reached');
        }

        $insertItem = $db->prepare(
            "INSERT INTO tbl_user_genetic_items
                (user_id, catalog_id, trait_type, trait_value, current_level, upgrade_status, acquired_method, is_listed_for_sale, created_at, updated_at)
             VALUES (:user, :catalog_id, :trait_type, :trait_value, 1, 'idle', 'owner_gift', 0, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)"
        );
        $insertItem->bindValue(':user', $user, SQLITE3_TEXT);
        $insertItem->bindValue(':catalog_id', $catalogId, SQLITE3_INTEGER);
        $insertItem->bindValue(':trait_type', $traitType, SQLITE3_TEXT);
        $insertItem->bindValue(':trait_value', $traitValue, SQLITE3_TEXT);
        $insertRes = $insertItem->execute();
        if (!$insertRes instanceof SQLite3Result) {
            throw new RuntimeException('Genetic item insert failed.');
        }
        $insertRes->finalize();
        $insertItem->close();
        $geneticItemId = (int)$db->lastInsertRowID();
        if ($geneticItemId < 1) {
            throw new RuntimeException('Genetic item ID unavailable.');
        }

        $historyNewJson = json_encode([
            'catalog_id' => $catalogId,
            'trait_type' => $traitType,
            'trait_value' => $traitValue,
            'display_title' => $displayTitle,
            'acquired_method' => 'owner_gift',
            'reason' => $reason,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $histStmt = $db->prepare(
            "INSERT INTO tbl_genetic_item_history
                (genetic_item_id, listing_id, user_id, action_type, old_value_json, new_value_json, admin_user_id, created_at)
             VALUES (:gid, NULL, :user, 'owner_gift', '{}', :new_json, :actor, CURRENT_TIMESTAMP)"
        );
        $histStmt->bindValue(':gid', $geneticItemId, SQLITE3_INTEGER);
        $histStmt->bindValue(':user', $user, SQLITE3_TEXT);
        $histStmt->bindValue(':new_json', $historyNewJson, SQLITE3_TEXT);
        $histStmt->bindValue(':actor', $actor, SQLITE3_TEXT);
        $histRes = $histStmt->execute();
        if (!$histRes instanceof SQLite3Result) {
            throw new RuntimeException('Genetic item history insert failed.');
        }
        $histRes->finalize();
        $histStmt->close();

        $ownedAfter = $ownedBefore + 1;
        $auditStmt = $db->prepare(
            "INSERT INTO tbl_owner_player_gift_audit
                (actor_subject, target_user_id, gift_kind, action, reference_id, genetic_item_id, signed_amount, before_value, after_value, reason)
             VALUES (:actor, :user, 'genetic_item', 'add', :ref_id, :gid, 1, :before, :after, :reason)"
        );
        $auditStmt->bindValue(':actor', $actor, SQLITE3_TEXT);
        $auditStmt->bindValue(':user', $user, SQLITE3_TEXT);
        $auditStmt->bindValue(':ref_id', $catalogId, SQLITE3_INTEGER);
        $auditStmt->bindValue(':gid', $geneticItemId, SQLITE3_INTEGER);
        $auditStmt->bindValue(':before', $ownedBefore, SQLITE3_INTEGER);
        $auditStmt->bindValue(':after', $ownedAfter, SQLITE3_INTEGER);
        $auditStmt->bindValue(':reason', $reason, SQLITE3_TEXT);
        $auditRes = $auditStmt->execute();
        if (!$auditRes instanceof SQLite3Result) {
            throw new RuntimeException('Genetic gift audit failed.');
        }
        $auditRes->finalize();
        $auditStmt->close();
        $auditId = (int)$db->lastInsertRowID();

        $recStmt = $db->prepare(
            'INSERT INTO tbl_owner_player_gift_receipts (actor_subject, idempotency_key_hash, request_hash, audit_id)
             VALUES (:actor, :key, :hash, :audit)'
        );
        $recStmt->bindValue(':actor', $actor, SQLITE3_TEXT);
        $recStmt->bindValue(':key', $keyHash, SQLITE3_TEXT);
        $recStmt->bindValue(':hash', $requestHash, SQLITE3_TEXT);
        $recStmt->bindValue(':audit', $auditId, SQLITE3_INTEGER);
        $recRes = $recStmt->execute();
        if (!$recRes instanceof SQLite3Result) {
            throw new RuntimeException('Genetic gift receipt failed.');
        }
        $recRes->finalize();
        $recStmt->close();

        if (!$db->exec('COMMIT')) {
            throw new RuntimeException('Genetic gift commit failed.');
        }
        $open = false;

        return [
            'replayed' => false,
            'audit_id' => $auditId,
            'before' => $ownedBefore,
            'after' => $ownedAfter,
            'catalog_id' => $catalogId,
            'genetic_item_id' => $geneticItemId,
            'display_title' => $displayTitle,
        ];
    } catch (Throwable $e) {
        if ($open) {
            try {
                $db->exec('ROLLBACK');
            } catch (Throwable) {
                error_log('[OWNER PLAYER GIFT] genetic rollback failed');
            }
        }
        throw $e;
    }
}
