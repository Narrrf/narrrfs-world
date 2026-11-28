<?php
declare(strict_types=1);

/**
 * Owner Control Store Management V1 domain service.
 *
 * Manages catalog rows in tbl_store_items (create, update, soft active toggle)
 * and validated Store presentation uploads without ever hard-deleting rows or
 * altering player balances/inventory.
 */
final class OwnerStoreManagementException extends RuntimeException
{
    public function __construct(public readonly int $status, public readonly string $publicCode)
    {
        parent::__construct($publicCode);
    }
}

const NARRRFS_OWNER_STORE_MEDIA_MAX_BYTES = 2000000;
const NARRRFS_OWNER_STORE_MEDIA_MAX_DIMENSION = 4096;
const NARRRFS_OWNER_STORE_RECEIPT_TTL_SECONDS = 900;

/** @return array<string, bool> */
function narrrfs_owner_store_columns(SQLite3 $db): array
{
    $columns = [];
    $result = $db->query('PRAGMA table_info(tbl_store_items)');
    if (!$result instanceof SQLite3Result) {
        throw new RuntimeException('Store schema inspection failed.');
    }
    while (($row = $result->fetchArray(SQLITE3_ASSOC)) !== false) {
        $name = (string)($row['name'] ?? '');
        if ($name !== '') {
            $columns[$name] = true;
        }
    }
    $result->finalize();
    return $columns;
}

function narrrfs_owner_store_fetch_one(SQLite3Stmt $statement): ?array
{
    $result = $statement->execute();
    if (!$result instanceof SQLite3Result) {
        throw new RuntimeException('Store query failed.');
    }
    $row = $result->fetchArray(SQLITE3_ASSOC);
    $result->finalize();
    return is_array($row) ? $row : null;
}

function narrrfs_owner_store_actor(string $actor): string
{
    if (!preg_match('/^\d{17,20}$/D', $actor)) {
        throw new OwnerStoreManagementException(400, 'invalid_actor');
    }
    return $actor;
}

function narrrfs_owner_store_idempotency(array $input): string
{
    $key = $input['idempotency_key'] ?? null;
    if (!is_string($key) || !preg_match('/^[A-Za-z0-9_-]{16,128}$/D', $key)) {
        throw new OwnerStoreManagementException(400, 'invalid_idempotency_key');
    }
    return $key;
}

function narrrfs_owner_store_text(
    array $input,
    string $key,
    int $minLen,
    int $maxLen,
    bool $allowNewlines = false
): string {
    if (!array_key_exists($key, $input) || !is_string($input[$key])) {
        throw new OwnerStoreManagementException(400, 'invalid_' . $key);
    }
    $value = trim($input[$key]);
    $controlPattern = $allowNewlines
        ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u'
        : '/[\x00-\x1F\x7F]/u';
    if (preg_match($controlPattern, $value) === 1) {
        throw new OwnerStoreManagementException(400, 'invalid_' . $key);
    }
    $len = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    if ($len < $minLen || $len > $maxLen) {
        throw new OwnerStoreManagementException(400, 'invalid_' . $key);
    }
    return $value;
}

function narrrfs_owner_store_binary(mixed $value, string $field): int
{
    if ($value === true || $value === 1 || $value === '1') {
        return 1;
    }
    if ($value === false || $value === 0 || $value === '0') {
        return 0;
    }
    throw new OwnerStoreManagementException(400, 'invalid_' . $field);
}

function narrrfs_owner_store_validate_image_url(?string $raw, ?string $existingRaw = null): string
{
    if ($raw === null) {
        return '';
    }
    $value = trim($raw);
    if ($value === '') {
        return '';
    }
    if ($existingRaw !== null && $value === trim($existingRaw)) {
        return $value;
    }
    if (strlen($value) > 500 || preg_match('/[\x00-\x20\x7F]/', $value) === 1) {
        throw new OwnerStoreManagementException(400, 'invalid_image_url');
    }
    if (
        str_contains($value, '..')
        || str_contains($value, '\\')
        || str_contains($value, '%')
        || str_contains($value, '?')
        || str_contains($value, '#')
        || str_contains($value, '//')
        || str_contains($value, '://')
    ) {
        throw new OwnerStoreManagementException(400, 'invalid_image_url');
    }
    if (preg_match('#^(?:/public/(?:store-items|img)/|/?img/)[A-Za-z0-9][A-Za-z0-9._/-]*\.(?:png|jpe?g|webp|gif)$#i', $value) !== 1) {
        throw new OwnerStoreManagementException(400, 'invalid_image_url');
    }
    return $value;
}

function narrrfs_owner_store_public_item(array $row, bool $hasActiveCol, bool $hasQtyCol): array
{
    $activeVal = $hasActiveCol
        ? (int)($row['is_active'] ?? $row['active'] ?? 1)
        : (int)($row['is_active'] ?? 1);
    $item = [
        'item_id' => (int)$row['item_id'],
        'item_name' => (string)$row['item_name'],
        'description' => (string)($row['description'] ?? ''),
        'price' => (int)$row['price'],
        'quantity' => $hasQtyCol ? (int)($row['quantity'] ?? 0) : 0,
        'image_url' => (string)($row['image_url'] ?? ''),
        'is_active' => $activeVal === 1,
        'created_at' => (string)($row['created_at'] ?? ''),
        'updated_at' => (string)($row['updated_at'] ?? ''),
    ];
    // Bind edits to the catalog values the owner actually reviewed.
    $values = $item;
    unset($values['created_at'], $values['updated_at']);
    $item['edit_fingerprint'] = hash('sha256', json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    return $item;
}

function narrrfs_owner_store_fetch_item(SQLite3 $db, int $itemId, bool $hasActiveCol, bool $hasQtyCol): ?array
{
    $activeExpr = $hasActiveCol ? 'COALESCE(is_active, active, 1) AS is_active' : 'COALESCE(is_active, 1) AS is_active';
    $qtyExpr = $hasQtyCol ? 'COALESCE(quantity, 0) AS quantity' : '0 AS quantity';
    $stmt = $db->prepare(
        "SELECT item_id, item_name, COALESCE(description, '') AS description, price, COALESCE(image_url, '') AS image_url, {$activeExpr}, {$qtyExpr}, COALESCE(created_at, '') AS created_at, COALESCE(updated_at, '') AS updated_at FROM tbl_store_items WHERE item_id = :id LIMIT 1"
    );
    if (!$stmt instanceof SQLite3Stmt) {
        throw new RuntimeException('Store lookup prepare failed.');
    }
    $stmt->bindValue(':id', $itemId, SQLITE3_INTEGER);
    $row = narrrfs_owner_store_fetch_one($stmt);
    $stmt->close();
    return $row;
}

/**
 * List Store catalog rows with bounded pagination and filter summary.
 *
 * @return array{items:list<array<string,mixed>>,summary:array<string,int>,page:array<string,mixed>}
 */
function narrrfs_owner_store_list(SQLite3 $db, array $query): array
{
    $allowedKeys = ['status' => true, 'search' => true, 'limit' => true, 'offset' => true];
    foreach ($query as $key => $value) {
        if (!is_string($key) || !isset($allowedKeys[$key]) || is_array($value)) {
            throw new OwnerStoreManagementException(400, 'invalid_query');
        }
    }

    $status = trim((string)($query['status'] ?? 'all'));
    if (!in_array($status, ['all', 'active', 'inactive'], true)) {
        throw new OwnerStoreManagementException(400, 'invalid_status');
    }

    $search = trim((string)($query['search'] ?? ''));
    if (strlen($search) > 120 || preg_match('/[\x00-\x1F\x7F]/u', $search) === 1) {
        throw new OwnerStoreManagementException(400, 'invalid_search');
    }

    $limit = 100;
    if (array_key_exists('limit', $query)) {
        $rawLimit = (string)$query['limit'];
        if (!preg_match('/^[1-9][0-9]{0,2}$/', $rawLimit) || (int)$rawLimit < 1 || (int)$rawLimit > 200) {
            throw new OwnerStoreManagementException(400, 'invalid_limit');
        }
        $limit = (int)$rawLimit;
    }

    $offset = 0;
    if (array_key_exists('offset', $query)) {
        $rawOffset = (string)$query['offset'];
        if (!preg_match('/^(?:0|[1-9][0-9]{0,4})$/', $rawOffset) || (int)$rawOffset > 10000) {
            throw new OwnerStoreManagementException(400, 'invalid_offset');
        }
        $offset = (int)$rawOffset;
    }

    $cols = narrrfs_owner_store_columns($db);
    $hasActiveCol = isset($cols['active']);
    $hasQtyCol = isset($cols['quantity']);
    $activeSql = $hasActiveCol ? 'COALESCE(is_active, active, 1)' : 'COALESCE(is_active, 1)';
    $qtySql = $hasQtyCol ? 'COALESCE(quantity, 0)' : '0';

    $summaryRow = $db->querySingle(
        "SELECT COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN {$activeSql} = 1 THEN 1 ELSE 0 END), 0) AS active_count,
                COALESCE(SUM(CASE WHEN {$activeSql} != 1 THEN 1 ELSE 0 END), 0) AS inactive_count,
                COALESCE(SUM(CASE WHEN {$activeSql} = 1 AND {$qtySql} <= 5 THEN 1 ELSE 0 END), 0) AS low_stock_count
         FROM tbl_store_items",
        true
    );
    if (!is_array($summaryRow)) {
        throw new RuntimeException('Store summary unavailable.');
    }

    $likeParam = '';
    if ($search !== '') {
        $escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
        $likeParam = '%' . $escapedSearch . '%';
    }

    $sql = "SELECT item_id, item_name, COALESCE(description, '') AS description, price, COALESCE(image_url, '') AS image_url,
                   {$activeSql} AS is_active, {$qtySql} AS quantity,
                   COALESCE(created_at, '') AS created_at, COALESCE(updated_at, '') AS updated_at
            FROM tbl_store_items
            WHERE (:status = 'all' OR (:status = 'active' AND {$activeSql} = 1) OR (:status = 'inactive' AND {$activeSql} != 1))
              AND (:search = '' OR item_name LIKE :like ESCAPE '\\' OR COALESCE(description, '') LIKE :like ESCAPE '\\' OR CAST(item_id AS TEXT) = :search)
            ORDER BY {$activeSql} DESC, item_id DESC
            LIMIT :fetch_limit OFFSET :row_offset";

    $stmt = $db->prepare($sql);
    if (!$stmt instanceof SQLite3Stmt) {
        throw new RuntimeException('Store query unavailable.');
    }
    $stmt->bindValue(':status', $status, SQLITE3_TEXT);
    $stmt->bindValue(':search', $search, SQLITE3_TEXT);
    $stmt->bindValue(':like', $likeParam, SQLITE3_TEXT);
    $stmt->bindValue(':fetch_limit', $limit + 1, SQLITE3_INTEGER);
    $stmt->bindValue(':row_offset', $offset, SQLITE3_INTEGER);

    $result = $stmt->execute();
    if (!$result instanceof SQLite3Result) {
        throw new RuntimeException('Store list unavailable.');
    }
    $rows = [];
    while (($row = $result->fetchArray(SQLITE3_ASSOC)) !== false) {
        $rows[] = $row;
    }
    $result->finalize();
    $stmt->close();

    $hasMore = count($rows) > $limit;
    if ($hasMore) {
        array_pop($rows);
    }

    $items = [];
    foreach ($rows as $row) {
        $items[] = narrrfs_owner_store_public_item($row, $hasActiveCol, $hasQtyCol);
    }

    return [
        'items' => $items,
        'summary' => [
            'total' => (int)($summaryRow['total'] ?? 0),
            'active' => (int)($summaryRow['active_count'] ?? 0),
            'inactive' => (int)($summaryRow['inactive_count'] ?? 0),
            'low_stock' => (int)($summaryRow['low_stock_count'] ?? 0),
        ],
        'page' => [
            'limit' => $limit,
            'offset' => $offset,
            'has_more' => $hasMore,
        ],
    ];
}

function narrrfs_owner_store_media_directory(): string
{
    $local = PHP_OS_FAMILY === 'Windows' || str_contains((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), 'xampp');
    return $local
        ? dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'store-items'
        : '/data/public/store-items';
}

function narrrfs_owner_store_media_upload(
    array $file,
    ?callable $isUploaded = null,
    ?callable $move = null,
    ?string $dirOverride = null
): string {
    $isUploaded ??= 'is_uploaded_file';
    $move ??= 'move_uploaded_file';

    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    $tmp = $file['tmp_name'] ?? null;
    $size = $file['size'] ?? null;
    if (
        !is_int($error)
        || $error !== UPLOAD_ERR_OK
        || !is_string($tmp)
        || $tmp === ''
        || !is_int($size)
        || $size < 1
        || $size > NARRRFS_OWNER_STORE_MEDIA_MAX_BYTES
        || !$isUploaded($tmp)
    ) {
        throw new OwnerStoreManagementException(422, 'invalid_upload');
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo === false ? false : finfo_file($finfo, $tmp);
    if ($finfo !== false) {
        finfo_close($finfo);
    }

    $extensions = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];
    $dimensions = @getimagesize($tmp);
    if (
        !is_string($mime)
        || !isset($extensions[$mime])
        || !is_array($dimensions)
        || !isset($dimensions[0], $dimensions[1], $dimensions['mime'])
        || $dimensions['mime'] !== $mime
        || (int)$dimensions[0] < 1
        || (int)$dimensions[1] < 1
        || (int)$dimensions[0] > NARRRFS_OWNER_STORE_MEDIA_MAX_DIMENSION
        || (int)$dimensions[1] > NARRRFS_OWNER_STORE_MEDIA_MAX_DIMENSION
    ) {
        throw new OwnerStoreManagementException(422, 'invalid_image');
    }

    $directory = $dirOverride ?? narrrfs_owner_store_media_directory();
    if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
        throw new RuntimeException('media_storage_unavailable');
    }
    if (!is_writable($directory)) {
        throw new RuntimeException('media_storage_unavailable');
    }

    $filename = 'store-item-' . bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    $target = $directory . DIRECTORY_SEPARATOR . $filename;
    if (file_exists($target) || !$move($tmp, $target) || !is_file($target) || (int)filesize($target) < 1) {
        throw new RuntimeException('media_write_failed');
    }

    return '/public/store-items/' . $filename;
}

/** Create or update one Store catalog item atomically with immutable audit + receipt. */
function narrrfs_owner_store_item_save(SQLite3 $db, array $input, string $actor): array
{
    $actor = narrrfs_owner_store_actor($actor);
    $allowedKeys = [
        'description' => true,
        'expected_fingerprint' => true,
        'idempotency_key' => true,
        'image_url' => true,
        'is_active' => true,
        'item_id' => true,
        'item_name' => true,
        'price' => true,
        'quantity' => true,
    ];
    foreach ($input as $key => $_) {
        if (!is_string($key) || !isset($allowedKeys[$key])) {
            throw new OwnerStoreManagementException(400, 'invalid_request');
        }
    }

    $idempotencyKey = narrrfs_owner_store_idempotency($input);
    $itemId = $input['item_id'] ?? null;
    if ($itemId !== null && (!is_int($itemId) || $itemId < 1)) {
        throw new OwnerStoreManagementException(400, 'invalid_item_id');
    }
    $isUpdate = $itemId !== null;
    $expectedFingerprint = $input['expected_fingerprint'] ?? null;
    if ($isUpdate && (!is_string($expectedFingerprint) || !preg_match('/\A[a-f0-9]{64}\z/', $expectedFingerprint))) {
        throw new OwnerStoreManagementException(400, 'invalid_expected_fingerprint');
    }
    if (!$isUpdate && $expectedFingerprint !== null) {
        throw new OwnerStoreManagementException(400, 'invalid_expected_fingerprint');
    }

    $itemName = narrrfs_owner_store_text($input, 'item_name', 1, 160, false);
    $description = narrrfs_owner_store_text($input, 'description', 1, 2000, true);

    $price = $input['price'] ?? null;
    if (!is_int($price) || $price < 1 || $price > 1000000000) {
        throw new OwnerStoreManagementException(400, 'invalid_price');
    }

    $quantity = $input['quantity'] ?? 0;
    if (!is_int($quantity) || $quantity < 0 || $quantity > 1000000000) {
        throw new OwnerStoreManagementException(400, 'invalid_quantity');
    }

    $rawImageUrl = $input['image_url'] ?? '';
    if ($rawImageUrl !== null && !is_string($rawImageUrl)) {
        throw new OwnerStoreManagementException(400, 'invalid_image_url');
    }

    $isActive = array_key_exists('is_active', $input)
        ? narrrfs_owner_store_binary($input['is_active'], 'is_active')
        : 0;

    $semantic = [
        'action' => $isUpdate ? 'update' : 'create',
        'expected_fingerprint' => $expectedFingerprint,
        'item_id' => $itemId,
        'item_name' => $itemName,
        'description' => $description,
        'price' => $price,
        'quantity' => $quantity,
        'image_url' => trim((string)$rawImageUrl),
        'is_active' => $isActive,
    ];
    ksort($semantic);
    $requestHash = hash('sha256', json_encode($semantic, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    $keyHash = hash('sha256', $actor . "\n" . $idempotencyKey);

    $db->enableExceptions(true);
    $db->busyTimeout(5000);
    $cols = narrrfs_owner_store_columns($db);
    $hasActiveCol = isset($cols['active']);
    $hasQtyCol = isset($cols['quantity']);

    $open = false;
    try {
        try {
            $db->exec('BEGIN IMMEDIATE');
            $open = true;
        } catch (Throwable $e) {
            if (in_array($db->lastErrorCode() & 255, [5, 6], true)) {
                throw new OwnerStoreManagementException(503, 'database_busy');
            }
            throw $e;
        }

        $rStmt = $db->prepare(
            'SELECT r.request_hash, r.audit_id, r.item_id, r.expires_at, a.action
             FROM tbl_owner_store_catalog_receipts r
             JOIN tbl_owner_store_catalog_audit a ON a.audit_id = r.audit_id
             WHERE r.actor_subject = :actor AND r.idempotency_key_hash = :key LIMIT 1'
        );
        $rStmt->bindValue(':actor', $actor, SQLITE3_TEXT);
        $rStmt->bindValue(':key', $keyHash, SQLITE3_TEXT);
        $receipt = narrrfs_owner_store_fetch_one($rStmt);
        $rStmt->close();

        if ($receipt !== null) {
            $expiry = strtotime((string)$receipt['expires_at'] . ' UTC');
            if ($expiry === false || $expiry <= time()) {
                throw new OwnerStoreManagementException(409, 'idempotency_key_expired');
            }
            if (!hash_equals((string)$receipt['request_hash'], $requestHash)) {
                throw new OwnerStoreManagementException(409, 'idempotency_key_reused');
            }
            $existingItem = narrrfs_owner_store_fetch_item($db, (int)$receipt['item_id'], $hasActiveCol, $hasQtyCol);
            if ($existingItem === null) {
                throw new RuntimeException('Receipt target missing.');
            }
            $db->exec('COMMIT');
            $open = false;
            return [
                'replayed' => true,
                'action' => (string)$receipt['action'],
                'audit_id' => (int)$receipt['audit_id'],
                'item' => narrrfs_owner_store_public_item($existingItem, $hasActiveCol, $hasQtyCol),
            ];
        }

        $before = null;
        if ($isUpdate) {
            $before = narrrfs_owner_store_fetch_item($db, $itemId, $hasActiveCol, $hasQtyCol);
            if ($before === null) {
                throw new OwnerStoreManagementException(404, 'item_not_found');
            }
            $current = narrrfs_owner_store_public_item($before, $hasActiveCol, $hasQtyCol);
            if (!hash_equals($current['edit_fingerprint'], $expectedFingerprint)) {
                throw new OwnerStoreManagementException(409, 'version_conflict');
            }
        }

        $imageUrl = narrrfs_owner_store_validate_image_url(
            $rawImageUrl,
            $before !== null ? (string)$before['image_url'] : null
        );

        if ($isUpdate) {
            $setParts = [
                'item_name = :item_name',
                'description = :description',
                'price = :price',
                'image_url = :image_url',
                'is_active = :is_active',
                'updated_at = CURRENT_TIMESTAMP',
            ];
            if ($hasActiveCol) {
                $setParts[] = 'active = :is_active';
            }
            if ($hasQtyCol) {
                $setParts[] = 'quantity = :quantity';
            }
            $stmt = $db->prepare('UPDATE tbl_store_items SET ' . implode(', ', $setParts) . ' WHERE item_id = :item_id');
            $stmt->bindValue(':item_id', $itemId, SQLITE3_INTEGER);
        } else {
            $insertCols = ['item_name', 'description', 'price', 'image_url', 'is_active'];
            $insertVals = [':item_name', ':description', ':price', ':image_url', ':is_active'];
            if ($hasActiveCol) {
                $insertCols[] = 'active';
                $insertVals[] = ':is_active';
            }
            if ($hasQtyCol) {
                $insertCols[] = 'quantity';
                $insertVals[] = ':quantity';
            }
            $insertCols[] = 'created_at';
            $insertCols[] = 'updated_at';
            $insertVals[] = 'CURRENT_TIMESTAMP';
            $insertVals[] = 'CURRENT_TIMESTAMP';
            $stmt = $db->prepare(
                'INSERT INTO tbl_store_items (' . implode(', ', $insertCols) . ') VALUES (' . implode(', ', $insertVals) . ')'
            );
        }

        $stmt->bindValue(':item_name', $itemName, SQLITE3_TEXT);
        $stmt->bindValue(':description', $description, SQLITE3_TEXT);
        $stmt->bindValue(':price', $price, SQLITE3_INTEGER);
        $stmt->bindValue(':image_url', $imageUrl, SQLITE3_TEXT);
        $stmt->bindValue(':is_active', $isActive, SQLITE3_INTEGER);
        if ($hasQtyCol) {
            $stmt->bindValue(':quantity', $quantity, SQLITE3_INTEGER);
        }
        $res = $stmt->execute();
        if (!$res instanceof SQLite3Result) {
            throw new RuntimeException('Store write failed.');
        }
        $res->finalize();
        $stmt->close();

        if ($isUpdate && $db->changes() !== 1) {
            throw new RuntimeException('Store update changed unexpected row count.');
        }
        $targetId = $isUpdate ? $itemId : (int)$db->lastInsertRowID();
        if ($targetId < 1) {
            throw new RuntimeException('Store item ID unavailable.');
        }

        $after = narrrfs_owner_store_fetch_item($db, $targetId, $hasActiveCol, $hasQtyCol);
        if ($after === null) {
            throw new RuntimeException('Updated Store item unavailable.');
        }
        $publicAfter = narrrfs_owner_store_public_item($after, $hasActiveCol, $hasQtyCol);
        $publicBefore = $before !== null ? narrrfs_owner_store_public_item($before, $hasActiveCol, $hasQtyCol) : null;
        $action = $isUpdate ? 'updated' : 'created';

        $auditStmt = $db->prepare(
            'INSERT INTO tbl_owner_store_catalog_audit (actor_subject, item_id, action, before_json, after_json, request_hash)
             VALUES (:actor, :item_id, :action, :before_json, :after_json, :hash)'
        );
        $auditStmt->bindValue(':actor', $actor, SQLITE3_TEXT);
        $auditStmt->bindValue(':item_id', $targetId, SQLITE3_INTEGER);
        $auditStmt->bindValue(':action', $action, SQLITE3_TEXT);
        $auditStmt->bindValue(
            ':before_json',
            $publicBefore === null ? '{}' : json_encode($publicBefore, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            SQLITE3_TEXT
        );
        $auditStmt->bindValue(
            ':after_json',
            json_encode($publicAfter, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            SQLITE3_TEXT
        );
        $auditStmt->bindValue(':hash', $requestHash, SQLITE3_TEXT);
        $auditRes = $auditStmt->execute();
        if (!$auditRes instanceof SQLite3Result) {
            throw new RuntimeException('Store audit failed.');
        }
        $auditRes->finalize();
        $auditStmt->close();
        $auditId = (int)$db->lastInsertRowID();

        $expires = gmdate('Y-m-d H:i:s', time() + NARRRFS_OWNER_STORE_RECEIPT_TTL_SECONDS);
        $saveReceipt = $db->prepare(
            'INSERT INTO tbl_owner_store_catalog_receipts (actor_subject, idempotency_key_hash, request_hash, audit_id, item_id, expires_at)
             VALUES (:actor, :key, :hash, :audit_id, :item_id, :expires)'
        );
        $saveReceipt->bindValue(':actor', $actor, SQLITE3_TEXT);
        $saveReceipt->bindValue(':key', $keyHash, SQLITE3_TEXT);
        $saveReceipt->bindValue(':hash', $requestHash, SQLITE3_TEXT);
        $saveReceipt->bindValue(':audit_id', $auditId, SQLITE3_INTEGER);
        $saveReceipt->bindValue(':item_id', $targetId, SQLITE3_INTEGER);
        $saveReceipt->bindValue(':expires', $expires, SQLITE3_TEXT);
        $saveRes = $saveReceipt->execute();
        if (!$saveRes instanceof SQLite3Result) {
            throw new RuntimeException('Store receipt failed.');
        }
        $saveRes->finalize();
        $saveReceipt->close();

        if (!$db->exec('COMMIT')) {
            throw new RuntimeException('Store commit failed.');
        }
        $open = false;

        return [
            'replayed' => false,
            'action' => $action,
            'audit_id' => $auditId,
            'item' => $publicAfter,
        ];
    } catch (Throwable $e) {
        if ($open) {
            try {
                $db->exec('ROLLBACK');
            } catch (Throwable) {
                error_log('[OWNER STORE MANAGEMENT] rollback failed');
            }
        }
        throw $e;
    }
}

/** Soft-toggle is_active (and active) on an existing Store item atomically. */
function narrrfs_owner_store_item_toggle(SQLite3 $db, array $input, string $actor): array
{
    $actor = narrrfs_owner_store_actor($actor);
    $keys = array_keys($input);
    sort($keys);
    $expected = ['idempotency_key', 'is_active', 'item_id'];
    if ($keys !== $expected) {
        throw new OwnerStoreManagementException(400, 'invalid_request');
    }

    $idempotencyKey = narrrfs_owner_store_idempotency($input);
    $itemId = $input['item_id'];
    if (!is_int($itemId) || $itemId < 1) {
        throw new OwnerStoreManagementException(400, 'invalid_item_id');
    }
    $isActive = narrrfs_owner_store_binary($input['is_active'], 'is_active');

    $semantic = ['action' => 'toggle', 'item_id' => $itemId, 'is_active' => $isActive];
    $requestHash = hash('sha256', json_encode($semantic, JSON_THROW_ON_ERROR));
    $keyHash = hash('sha256', $actor . "\n" . $idempotencyKey);

    $db->enableExceptions(true);
    $db->busyTimeout(5000);
    $cols = narrrfs_owner_store_columns($db);
    $hasActiveCol = isset($cols['active']);
    $hasQtyCol = isset($cols['quantity']);

    $open = false;
    try {
        try {
            $db->exec('BEGIN IMMEDIATE');
            $open = true;
        } catch (Throwable $e) {
            if (in_array($db->lastErrorCode() & 255, [5, 6], true)) {
                throw new OwnerStoreManagementException(503, 'database_busy');
            }
            throw $e;
        }

        $rStmt = $db->prepare(
            'SELECT request_hash, audit_id, item_id, expires_at
             FROM tbl_owner_store_catalog_receipts
             WHERE actor_subject = :actor AND idempotency_key_hash = :key LIMIT 1'
        );
        $rStmt->bindValue(':actor', $actor, SQLITE3_TEXT);
        $rStmt->bindValue(':key', $keyHash, SQLITE3_TEXT);
        $receipt = narrrfs_owner_store_fetch_one($rStmt);
        $rStmt->close();

        if ($receipt !== null) {
            $expiry = strtotime((string)$receipt['expires_at'] . ' UTC');
            if ($expiry === false || $expiry <= time()) {
                throw new OwnerStoreManagementException(409, 'idempotency_key_expired');
            }
            if (!hash_equals((string)$receipt['request_hash'], $requestHash)) {
                throw new OwnerStoreManagementException(409, 'idempotency_key_reused');
            }
            $existingItem = narrrfs_owner_store_fetch_item($db, (int)$receipt['item_id'], $hasActiveCol, $hasQtyCol);
            if ($existingItem === null) {
                throw new RuntimeException('Toggle receipt item missing.');
            }
            $db->exec('COMMIT');
            $open = false;
            return [
                'replayed' => true,
                'action' => 'toggled',
                'audit_id' => (int)$receipt['audit_id'],
                'item' => narrrfs_owner_store_public_item($existingItem, $hasActiveCol, $hasQtyCol),
            ];
        }

        $before = narrrfs_owner_store_fetch_item($db, $itemId, $hasActiveCol, $hasQtyCol);
        if ($before === null) {
            throw new OwnerStoreManagementException(404, 'item_not_found');
        }
        $publicBefore = narrrfs_owner_store_public_item($before, $hasActiveCol, $hasQtyCol);

        $activeSet = $hasActiveCol
            ? 'is_active = :is_active, active = :is_active, updated_at = CURRENT_TIMESTAMP'
            : 'is_active = :is_active, updated_at = CURRENT_TIMESTAMP';
        $stmt = $db->prepare("UPDATE tbl_store_items SET {$activeSet} WHERE item_id = :item_id");
        $stmt->bindValue(':is_active', $isActive, SQLITE3_INTEGER);
        $stmt->bindValue(':item_id', $itemId, SQLITE3_INTEGER);
        $res = $stmt->execute();
        if (!$res instanceof SQLite3Result) {
            throw new RuntimeException('Store toggle failed.');
        }
        $res->finalize();
        $stmt->close();

        $after = narrrfs_owner_store_fetch_item($db, $itemId, $hasActiveCol, $hasQtyCol);
        if ($after === null) {
            throw new RuntimeException('Toggled Store item missing.');
        }
        $publicAfter = narrrfs_owner_store_public_item($after, $hasActiveCol, $hasQtyCol);

        $auditStmt = $db->prepare(
            'INSERT INTO tbl_owner_store_catalog_audit (actor_subject, item_id, action, before_json, after_json, request_hash)
             VALUES (:actor, :item_id, \'toggled\', :before_json, :after_json, :hash)'
        );
        $auditStmt->bindValue(':actor', $actor, SQLITE3_TEXT);
        $auditStmt->bindValue(':item_id', $itemId, SQLITE3_INTEGER);
        $auditStmt->bindValue(':before_json', json_encode($publicBefore, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), SQLITE3_TEXT);
        $auditStmt->bindValue(':after_json', json_encode($publicAfter, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), SQLITE3_TEXT);
        $auditStmt->bindValue(':hash', $requestHash, SQLITE3_TEXT);
        $auditRes = $auditStmt->execute();
        if (!$auditRes instanceof SQLite3Result) {
            throw new RuntimeException('Store toggle audit failed.');
        }
        $auditRes->finalize();
        $auditStmt->close();
        $auditId = (int)$db->lastInsertRowID();

        $expires = gmdate('Y-m-d H:i:s', time() + NARRRFS_OWNER_STORE_RECEIPT_TTL_SECONDS);
        $saveReceipt = $db->prepare(
            'INSERT INTO tbl_owner_store_catalog_receipts (actor_subject, idempotency_key_hash, request_hash, audit_id, item_id, expires_at)
             VALUES (:actor, :key, :hash, :audit_id, :item_id, :expires)'
        );
        $saveReceipt->bindValue(':actor', $actor, SQLITE3_TEXT);
        $saveReceipt->bindValue(':key', $keyHash, SQLITE3_TEXT);
        $saveReceipt->bindValue(':hash', $requestHash, SQLITE3_TEXT);
        $saveReceipt->bindValue(':audit_id', $auditId, SQLITE3_INTEGER);
        $saveReceipt->bindValue(':item_id', $itemId, SQLITE3_INTEGER);
        $saveReceipt->bindValue(':expires', $expires, SQLITE3_TEXT);
        $saveRes = $saveReceipt->execute();
        if (!$saveRes instanceof SQLite3Result) {
            throw new RuntimeException('Store toggle receipt failed.');
        }
        $saveRes->finalize();
        $saveReceipt->close();

        if (!$db->exec('COMMIT')) {
            throw new RuntimeException('Store toggle commit failed.');
        }
        $open = false;

        return [
            'replayed' => false,
            'action' => 'toggled',
            'audit_id' => $auditId,
            'item' => $publicAfter,
        ];
    } catch (Throwable $e) {
        if ($open) {
            try {
                $db->exec('ROLLBACK');
            } catch (Throwable) {
                error_log('[OWNER STORE MANAGEMENT] toggle rollback failed');
            }
        }
        throw $e;
    }
}
