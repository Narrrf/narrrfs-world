<?php
declare(strict_types=1);

require_once __DIR__ . '/christmas-advent-2026.php';

/**
 * Check every Advent day against its validated marker, ledger and receipt.
 * This is read-only: it does not grant inventory, create receipts or authorize
 * a payout. The caller must invoke it inside its existing write transaction.
 */
function christmas26_completion_has_all_days(SQLite3 $db, string $userId): bool
{
    $claims = christmas26_verified_claims($db, $userId);
    if (count($claims) !== 24) return false;
    $stmt = $db->prepare(
        'SELECT r.claim_id, r.user_id, r.day_number, r.calendar_date,
                r.awarded_dspoinc, c.reward_dspoinc AS claim_reward
         FROM tbl_christmas_advent_2026_claim_receipts r
         LEFT JOIN tbl_christmas_advent_2026_claims c ON c.claim_id = r.claim_id
         WHERE r.user_id = :user'
    );
    if (!$stmt instanceof SQLite3Stmt) throw new RuntimeException('completion_receipts_unavailable');
    $stmt->bindValue(':user', $userId, SQLITE3_TEXT);
    $result = $stmt->execute();
    if (!$result instanceof SQLite3Result) throw new RuntimeException('completion_receipts_unavailable');
    $receipts = [];
    while (($row = $result->fetchArray(SQLITE3_ASSOC)) !== false) {
        $day = (int)$row['day_number'];
        if ($day < 1 || $day > 24 || isset($receipts[$day])
            || (string)$row['user_id'] !== $userId
            || (string)$row['calendar_date'] !== sprintf('2026-12-%02d', $day)
            || (int)$row['claim_id'] !== (int)($claims[$day]['claim_id'] ?? 0)
            || (int)$row['awarded_dspoinc'] <= 0
            || (int)$row['awarded_dspoinc'] !== (int)$row['claim_reward']) {
            throw new RuntimeException('completion_receipt_integrity_failed');
        }
        $receipts[$day] = true;
    }
    for ($day = 1; $day <= 24; $day++) {
        if (!isset($claims[$day], $receipts[$day])) return false;
    }
    return true;
}

/** Read the immutable extra reward receipt; this does not assert current NFT ownership. */
function christmas26_completion_receipt(SQLite3 $db, string $userId): ?array
{
    $stmt = $db->prepare('SELECT item_id, awarded_at FROM tbl_christmas_advent_2026_completion_receipts WHERE user_id = :u');
    $stmt->bindValue(':u', $userId, SQLITE3_TEXT);
    $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    if (!is_array($row)) return null;
    if ((int)$row['item_id'] !== 62) throw new RuntimeException('completion_receipt_integrity_failed');
    return ['item_id' => 62, 'item_name' => 'Narrrf Genesis NFT Road to 2k', 'quantity' => 1, 'awarded_at' => (string)$row['awarded_at']];
}

/** Grant one voucher only within the caller's BEGIN IMMEDIATE transaction. */
function christmas26_completion_grant_locked(SQLite3 $db, string $userId): ?array
{
    if (!christmas26_completion_has_all_days($db, $userId)) return null;
    $existing = christmas26_completion_receipt($db, $userId);
    if ($existing !== null) return $existing;
    $item = christmas26_classify_store_item($db, 62);
    if (empty($item['active']) || empty($item['auto_grantable'])
        || $item['delivery_mode'] !== 'inventory_voucher'
        || $item['item_name'] !== 'Narrrf Genesis NFT Road to 2k') {
        throw new RuntimeException('completion_item_unavailable');
    }
    $claims = christmas26_verified_claims($db, $userId);
    $select = $db->prepare('SELECT inventory_id, quantity FROM tbl_user_inventory WHERE user_id = :u AND item_id = 62');
    $select->bindValue(':u', $userId, SQLITE3_TEXT);
    $row = $select->execute()->fetchArray(SQLITE3_ASSOC);
    if (is_array($row)) {
        $id = (int)$row['inventory_id'];
        $quantity = $row['quantity'];
        if ($id < 1 || !is_int($quantity) || $quantity < 0 || $quantity >= PHP_INT_MAX) throw new RuntimeException('completion_inventory_invalid');
        $next = $quantity + 1;
        $update = $db->prepare('UPDATE tbl_user_inventory SET quantity = :n WHERE inventory_id = :id AND user_id = :u AND item_id = 62 AND quantity = :old');
        $update->bindValue(':n', $next, SQLITE3_INTEGER);
        $update->bindValue(':id', $id, SQLITE3_INTEGER);
        $update->bindValue(':u', $userId, SQLITE3_TEXT);
        $update->bindValue(':old', $quantity, SQLITE3_INTEGER);
        $update->execute();
    } else {
        $insert = $db->prepare('INSERT INTO tbl_user_inventory (user_id,item_id,quantity,acquired_at) VALUES (:u,62,1,CURRENT_TIMESTAMP)');
        $insert->bindValue(':u', $userId, SQLITE3_TEXT);
        $insert->execute();
        $id = (int)$db->lastInsertRowID();
        $next = 1;
    }
    if ($db->changes() !== 1 || $id < 1) throw new RuntimeException('completion_inventory_write_failed');
    $receipt = $db->prepare('INSERT INTO tbl_christmas_advent_2026_completion_receipts(user_id,claim_id,item_id,inventory_id,inventory_quantity_after) VALUES (:u,:claim,62,:inventory,:quantity)');
    $receipt->bindValue(':u', $userId, SQLITE3_TEXT);
    $receipt->bindValue(':claim', (int)$claims[24]['claim_id'], SQLITE3_INTEGER);
    $receipt->bindValue(':inventory', $id, SQLITE3_INTEGER);
    $receipt->bindValue(':quantity', $next, SQLITE3_INTEGER);
    $receipt->execute();
    if ($db->changes() !== 1) throw new RuntimeException('completion_receipt_write_failed');
    return christmas26_completion_receipt($db, $userId);
}

/** Isolate extra reward errors so they cannot cancel a valid daily claim. */
function christmas26_completion_try_locked(SQLite3 $db, string $userId): ?array
{
    $db->exec('SAVEPOINT christmas26_completion');
    try {
        $result = christmas26_completion_grant_locked($db, $userId);
        $db->exec('RELEASE christmas26_completion');
        return $result;
    } catch (Throwable $e) {
        $db->exec('ROLLBACK TO christmas26_completion');
        $db->exec('RELEASE christmas26_completion');
        error_log('christmas26 completion reward pending: ' . $e->getMessage());
        return null;
    }
}
