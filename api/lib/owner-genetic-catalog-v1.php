<?php
declare(strict_types=1);

/**
 * Owner Control Genetic Catalog Studio V1 domain service.
 *
 * Manages catalog rows in tbl_genetic_trait_catalog (create, update, visibility
 * toggle, 3D attachment metadata in effect_metadata_json) and persistent
 * 2D preview + binary glTF 2.0 (.glb) asset uploads.
 * Never mutates owned player rows in tbl_user_genetic_items.
 */
final class OwnerGeneticCatalogException extends RuntimeException
{
    public function __construct(public readonly int $status, public readonly string $publicCode)
    {
        parent::__construct($publicCode);
    }
}

const NARRRFS_OWNER_GENETIC_GLB_MAX_BYTES = 15728640; // 15 MB
const NARRRFS_OWNER_GENETIC_PREVIEW_MAX_BYTES = 2000000; // 2 MB
const NARRRFS_OWNER_GENETIC_PREVIEW_MAX_DIMENSION = 4096;
const NARRRFS_OWNER_GENETIC_RECEIPT_TTL_SECONDS = 900;
const NARRRFS_OWNER_GENETIC_SOCKETS = ['auto', 'head', 'face', 'neck', 'back', 'body', 'hand_l', 'hand_r', 'waist', 'aura'];
const NARRRFS_OWNER_GENETIC_RARITIES = ['common', 'uncommon', 'rare', 'legendary'];

function narrrfs_owner_genetic_fetch_one(SQLite3Stmt $statement): ?array
{
    $result = $statement->execute();
    if (!$result instanceof SQLite3Result) {
        throw new RuntimeException('Genetic catalog query failed.');
    }
    $row = $result->fetchArray(SQLITE3_ASSOC);
    $result->finalize();
    return is_array($row) ? $row : null;
}

function narrrfs_owner_genetic_actor(string $actor): string
{
    if (!preg_match('/^\d{17,20}$/D', $actor)) {
        throw new OwnerGeneticCatalogException(400, 'invalid_actor');
    }
    return $actor;
}

function narrrfs_owner_genetic_idempotency(array $input): string
{
    $key = $input['idempotency_key'] ?? null;
    if (!is_string($key) || !preg_match('/^[A-Za-z0-9_-]{16,128}$/D', $key)) {
        throw new OwnerGeneticCatalogException(400, 'invalid_idempotency_key');
    }
    return $key;
}

function narrrfs_owner_genetic_binary(mixed $value, string $field): int
{
    if ($value === true || $value === 1 || $value === '1') {
        return 1;
    }
    if ($value === false || $value === 0 || $value === '0') {
        return 0;
    }
    throw new OwnerGeneticCatalogException(400, 'invalid_' . $field);
}

function narrrfs_owner_genetic_normalize_trait_type(mixed $raw): string
{
    if (!is_string($raw)) {
        throw new OwnerGeneticCatalogException(400, 'invalid_trait_type');
    }
    $lower = strtolower(trim($raw));
    if ($lower === 'outfit') {
        return 'Outfit';
    }
    if ($lower === 'accessories' || $lower === 'accessory') {
        return 'Accessories';
    }
    throw new OwnerGeneticCatalogException(400, 'invalid_trait_type');
}

function narrrfs_owner_genetic_text(
    array $input,
    string $key,
    int $minLen,
    int $maxLen,
    bool $allowNewlines = false
): string {
    if (!array_key_exists($key, $input) || !is_string($input[$key])) {
        throw new OwnerGeneticCatalogException(400, 'invalid_' . $key);
    }
    $value = trim($input[$key]);
    $controlPattern = $allowNewlines
        ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u'
        : '/[\x00-\x1F\x7F]/u';
    if (preg_match($controlPattern, $value) === 1) {
        throw new OwnerGeneticCatalogException(400, 'invalid_' . $key);
    }
    $len = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    if ($len < $minLen || $len > $maxLen) {
        throw new OwnerGeneticCatalogException(400, 'invalid_' . $key);
    }
    return $value;
}

function narrrfs_owner_genetic_validate_media_path(?string $raw, string $kind, ?string $imageType = null): string
{
    if ($raw === null) {
        return '';
    }
    $value = trim($raw);
    if ($value === '') {
        return '';
    }
    if (strlen($value) > 500 || preg_match('/[\x00-\x20\x7F]/', $value) === 1) {
        throw new OwnerGeneticCatalogException(400, 'invalid_media_path');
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
        throw new OwnerGeneticCatalogException(400, 'invalid_media_path');
    }
    if (preg_match('#^img/genetic/#i', $value) === 1) {
        $value = '/public/' . $value;
    }

    $part = '[A-Za-z0-9][A-Za-z0-9._-]*(?:/[A-Za-z0-9][A-Za-z0-9._-]*)*';
    if ($kind === 'preview') {
        $patterns = [
            '#^/public/three\.js/public/genetic/previews/' . $part . '\.(?:png|jpe?g|webp|gif)$#i',
            '#^/public/img/genetic/previews/' . $part . '\.(?:png|jpe?g|webp|gif)$#i',
        ];
    } else {
        $patterns = [
            '#^/public/three\.js/public/genetic/(?!previews/)' . $part . '\.glb$#i',
            '#^/public/img/genetic/glb/' . $part . '\.glb$#i',
        ];
        if ($imageType === 'png') {
            $patterns[] = '#^/public/three\.js/public/genetic/previews/' . $part . '\.(?:png|jpe?g|webp|gif)$#i';
            $patterns[] = '#^/public/img/genetic/previews/' . $part . '\.(?:png|jpe?g|webp|gif)$#i';
        }
    }

    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $value) === 1) {
            return $value;
        }
    }
    throw new OwnerGeneticCatalogException(400, 'invalid_media_path');
}

/** @return array{socket:string,scale:float,offset:list<float>,rotation:list<float>}|null */
function narrrfs_owner_genetic_normalize_threejs_meta(mixed $input): ?array
{
    if ($input === null) {
        return null;
    }
    if (!is_array($input)) {
        throw new OwnerGeneticCatalogException(400, 'invalid_threejs_metadata');
    }
    $allowedKeys = ['socket' => true, 'scale' => true, 'offset' => true, 'rotation' => true];
    foreach ($input as $key => $_) {
        if (!is_string($key) || !isset($allowedKeys[$key])) {
            throw new OwnerGeneticCatalogException(400, 'invalid_threejs_metadata');
        }
    }

    $socket = trim((string)($input['socket'] ?? 'auto'));
    if (!in_array($socket, NARRRFS_OWNER_GENETIC_SOCKETS, true)) {
        throw new OwnerGeneticCatalogException(400, 'invalid_threejs_metadata');
    }

    $scaleRaw = $input['scale'] ?? 1.0;
    if ((!is_int($scaleRaw) && !is_float($scaleRaw)) || !is_finite((float)$scaleRaw)) {
        throw new OwnerGeneticCatalogException(400, 'invalid_threejs_metadata');
    }
    $scale = (float)$scaleRaw;
    if ($scale < 0.05 || $scale > 20.0) {
        throw new OwnerGeneticCatalogException(400, 'invalid_threejs_metadata');
    }

    $normalizeVec3 = static function (mixed $vec, float $min, float $max): array {
        if (!is_array($vec) || count($vec) !== 3 || !array_is_list($vec)) {
            throw new OwnerGeneticCatalogException(400, 'invalid_threejs_metadata');
        }
        $out = [];
        foreach ($vec as $axis) {
            if ((!is_int($axis) && !is_float($axis)) || !is_finite((float)$axis)) {
                throw new OwnerGeneticCatalogException(400, 'invalid_threejs_metadata');
            }
            $val = round((float)$axis, 4);
            if ($val < $min || $val > $max) {
                throw new OwnerGeneticCatalogException(400, 'invalid_threejs_metadata');
            }
            $out[] = $val;
        }
        return $out;
    };

    $offset = $normalizeVec3($input['offset'] ?? [0.0, 0.0, 0.0], -10.0, 10.0);
    $rotation = $normalizeVec3($input['rotation'] ?? [0.0, 0.0, 0.0], -360.0, 360.0);

    return [
        'socket' => $socket,
        'scale' => round($scale, 4),
        'offset' => $offset,
        'rotation' => $rotation,
    ];
}

function narrrfs_owner_genetic_extract_threejs(?string $rawJson): ?array
{
    if ($rawJson === null || trim($rawJson) === '') {
        return null;
    }
    $decoded = json_decode($rawJson, true);
    if (!is_array($decoded) || !isset($decoded['threejs']) || !is_array($decoded['threejs'])) {
        return null;
    }
    try {
        return narrrfs_owner_genetic_normalize_threejs_meta($decoded['threejs']);
    } catch (OwnerGeneticCatalogException) {
        return null;
    }
}

function narrrfs_owner_genetic_public_item(array $row): array
{
    $item = [
        'catalog_id' => (int)$row['catalog_id'],
        'trait_type' => (string)$row['trait_type'],
        'trait_value' => (string)$row['trait_value'],
        'display_title' => (string)$row['display_title'],
        'description' => (string)($row['description'] ?? ''),
        'rarity_tier' => (string)($row['rarity_tier'] ?? 'common'),
        'rarity_count' => (int)($row['rarity_count'] ?? 0),
        'base_price_dspoinc' => (int)($row['base_price_dspoinc'] ?? 0),
        'image_type' => (string)($row['image_type'] ?? 'png'),
        'image_path' => (string)($row['image_path'] ?? ''),
        'preview_path' => (string)($row['preview_path'] ?? ''),
        'source_origin' => (string)($row['source_origin'] ?? 'mint_seed'),
        'sort_order' => (int)($row['sort_order'] ?? 0),
        'is_active' => (int)($row['is_active'] ?? 0) === 1,
        'is_visible' => (int)($row['is_visible'] ?? 0) === 1,
        'threejs' => narrrfs_owner_genetic_extract_threejs((string)($row['effect_metadata_json'] ?? '{}')),
        'created_at' => (string)($row['created_at'] ?? ''),
        'updated_at' => (string)($row['updated_at'] ?? ''),
    ];
    // Include the complete stored metadata so a stale editor cannot overwrite it.
    $values = $item;
    unset($values['created_at'], $values['updated_at']);
    $values['stored_metadata'] = (string)($row['effect_metadata_json'] ?? '{}');
    $item['edit_fingerprint'] = hash('sha256', json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    return $item;
}

function narrrfs_owner_genetic_fetch_item(SQLite3 $db, int $catalogId): ?array
{
    $stmt = $db->prepare(
        'SELECT catalog_id, trait_type, trait_value, display_title, description, rarity_tier, rarity_count,
                base_price_dspoinc, image_type, image_path, preview_path, source_origin,
                effect_metadata_json, is_active, is_visible, sort_order,
                COALESCE(created_at, \'\') AS created_at, COALESCE(updated_at, \'\') AS updated_at
         FROM tbl_genetic_trait_catalog WHERE catalog_id = :id LIMIT 1'
    );
    if (!$stmt instanceof SQLite3Stmt) {
        throw new RuntimeException('Genetic catalog lookup failed.');
    }
    $stmt->bindValue(':id', $catalogId, SQLITE3_INTEGER);
    $row = narrrfs_owner_genetic_fetch_one($stmt);
    $stmt->close();
    return $row;
}

/** List Genetic Catalog rows for the Owner Control Studio with full metadata. */
function narrrfs_owner_genetic_list(SQLite3 $db, array $query): array
{
    $allowedKeys = [
        'trait_type' => true,
        'rarity_tier' => true,
        'image_type' => true,
        'visibility' => true,
        'search' => true,
        'limit' => true,
        'offset' => true,
    ];
    foreach ($query as $key => $value) {
        if (!is_string($key) || !isset($allowedKeys[$key]) || is_array($value)) {
            throw new OwnerGeneticCatalogException(400, 'invalid_query');
        }
    }

    $rawTrait = strtolower(trim((string)($query['trait_type'] ?? 'all')));
    $traitExact = match ($rawTrait) {
        'all' => '',
        'outfit' => 'Outfit',
        'accessories', 'accessory' => 'Accessories',
        default => throw new OwnerGeneticCatalogException(400, 'invalid_trait_type'),
    };

    $rarity = strtolower(trim((string)($query['rarity_tier'] ?? 'all')));
    if ($rarity !== 'all' && !in_array($rarity, NARRRFS_OWNER_GENETIC_RARITIES, true)) {
        throw new OwnerGeneticCatalogException(400, 'invalid_rarity_tier');
    }

    $imageType = strtolower(trim((string)($query['image_type'] ?? 'all')));
    if (!in_array($imageType, ['all', 'png', 'glb'], true)) {
        throw new OwnerGeneticCatalogException(400, 'invalid_image_type');
    }

    $visibility = strtolower(trim((string)($query['visibility'] ?? 'all')));
    if (!in_array($visibility, ['all', 'live', 'hidden'], true)) {
        throw new OwnerGeneticCatalogException(400, 'invalid_visibility');
    }

    $search = trim((string)($query['search'] ?? ''));
    if (strlen($search) > 120 || preg_match('/[\x00-\x1F\x7F]/u', $search) === 1) {
        throw new OwnerGeneticCatalogException(400, 'invalid_search');
    }

    $limit = 120;
    if (array_key_exists('limit', $query)) {
        $rawLimit = (string)$query['limit'];
        if (!preg_match('/^[1-9][0-9]{0,2}$/', $rawLimit) || (int)$rawLimit < 1 || (int)$rawLimit > 200) {
            throw new OwnerGeneticCatalogException(400, 'invalid_limit');
        }
        $limit = (int)$rawLimit;
    }

    $offset = 0;
    if (array_key_exists('offset', $query)) {
        $rawOffset = (string)$query['offset'];
        if (!preg_match('/^(?:0|[1-9][0-9]{0,4})$/', $rawOffset) || (int)$rawOffset > 10000) {
            throw new OwnerGeneticCatalogException(400, 'invalid_offset');
        }
        $offset = (int)$rawOffset;
    }

    $summaryRow = $db->querySingle(
        "SELECT COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN is_active = 1 AND is_visible = 1 THEN 1 ELSE 0 END), 0) AS live_count,
                COALESCE(SUM(CASE WHEN image_type = 'glb' THEN 1 ELSE 0 END), 0) AS glb_count,
                COALESCE(SUM(CASE WHEN source_origin = 'owner_catalog' THEN 1 ELSE 0 END), 0) AS custom_count
         FROM tbl_genetic_trait_catalog",
        true
    );
    if (!is_array($summaryRow)) {
        throw new RuntimeException('Genetic summary unavailable.');
    }

    $likeParam = '';
    if ($search !== '') {
        $escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
        $likeParam = '%' . $escapedSearch . '%';
    }

    $stmt = $db->prepare(
        "SELECT catalog_id, trait_type, trait_value, display_title, description, rarity_tier, rarity_count,
                base_price_dspoinc, image_type, image_path, preview_path, source_origin,
                effect_metadata_json, is_active, is_visible, sort_order,
                COALESCE(created_at, '') AS created_at, COALESCE(updated_at, '') AS updated_at
         FROM tbl_genetic_trait_catalog
         WHERE (:trait_exact = '' OR LOWER(trait_type) = LOWER(:trait_exact))
           AND (:rarity = 'all' OR LOWER(rarity_tier) = :rarity)
           AND (:image_type = 'all' OR LOWER(image_type) = :image_type)
           AND (:visibility = 'all'
                OR (:visibility = 'live' AND is_active = 1 AND is_visible = 1)
                OR (:visibility = 'hidden' AND (is_active != 1 OR is_visible != 1)))
           AND (:search = '' OR display_title LIKE :like ESCAPE '\\' OR trait_value LIKE :like ESCAPE '\\' OR description LIKE :like ESCAPE '\\' OR CAST(catalog_id AS TEXT) = :search)
         ORDER BY catalog_id DESC
         LIMIT :fetch_limit OFFSET :row_offset"
    );
    if (!$stmt instanceof SQLite3Stmt) {
        throw new RuntimeException('Genetic list prepare failed.');
    }
    $stmt->bindValue(':trait_exact', $traitExact, SQLITE3_TEXT);
    $stmt->bindValue(':rarity', $rarity, SQLITE3_TEXT);
    $stmt->bindValue(':image_type', $imageType, SQLITE3_TEXT);
    $stmt->bindValue(':visibility', $visibility, SQLITE3_TEXT);
    $stmt->bindValue(':search', $search, SQLITE3_TEXT);
    $stmt->bindValue(':like', $likeParam, SQLITE3_TEXT);
    $stmt->bindValue(':fetch_limit', $limit + 1, SQLITE3_INTEGER);
    $stmt->bindValue(':row_offset', $offset, SQLITE3_INTEGER);

    $res = $stmt->execute();
    if (!$res instanceof SQLite3Result) {
        throw new RuntimeException('Genetic list failed.');
    }
    $rows = [];
    while (($row = $res->fetchArray(SQLITE3_ASSOC)) !== false) {
        $rows[] = $row;
    }
    $res->finalize();
    $stmt->close();

    $hasMore = count($rows) > $limit;
    if ($hasMore) {
        array_pop($rows);
    }

    $items = [];
    foreach ($rows as $row) {
        $items[] = narrrfs_owner_genetic_public_item($row);
    }

    return [
        'items' => $items,
        'summary' => [
            'total' => (int)($summaryRow['total'] ?? 0),
            'live' => (int)($summaryRow['live_count'] ?? 0),
            'glb' => (int)($summaryRow['glb_count'] ?? 0),
            'owner_created' => (int)($summaryRow['custom_count'] ?? 0),
        ],
        'page' => [
            'limit' => $limit,
            'offset' => $offset,
            'has_more' => $hasMore,
        ],
    ];
}

/**
 * Validate binary glTF 2.0 (.glb) structure strictly and reject external URIs.
 *
 * @return array{mesh_count:int,node_count:int,material_count:int,byte_length:int}
 */
function narrrfs_owner_genetic_validate_glb_bytes(string $bytes): array
{
    $totalLen = strlen($bytes);
    if ($totalLen < 20 || $totalLen > NARRRFS_OWNER_GENETIC_GLB_MAX_BYTES) {
        throw new OwnerGeneticCatalogException(422, 'invalid_glb_file');
    }

    $header = unpack('Vmagic/Vversion/Vlength', substr($bytes, 0, 12));
    if (
        !is_array($header)
        || (int)($header['magic'] ?? 0) !== 0x46546C67
        || (int)($header['version'] ?? 0) !== 2
        || (int)($header['length'] ?? 0) !== $totalLen
    ) {
        throw new OwnerGeneticCatalogException(422, 'invalid_glb_header');
    }

    $offset = 12;
    $chunkIndex = 0;
    $jsonPayload = null;
    while ($offset < $totalLen) {
        if ($offset + 8 > $totalLen) {
            throw new OwnerGeneticCatalogException(422, 'invalid_glb_chunk');
        }
        $chunkHdr = unpack('VchunkLen/VchunkType', substr($bytes, $offset, 8));
        if (!is_array($chunkHdr)) {
            throw new OwnerGeneticCatalogException(422, 'invalid_glb_chunk');
        }
        $chunkLen = (int)$chunkHdr['chunkLen'];
        $chunkType = (int)$chunkHdr['chunkType'];
        $offset += 8;

        if ($chunkLen < 0 || ($chunkLen % 4) !== 0 || $chunkLen > ($totalLen - $offset)) {
            throw new OwnerGeneticCatalogException(422, 'invalid_glb_chunk');
        }

        $chunkData = substr($bytes, $offset, $chunkLen);
        $offset += $chunkLen;

        if ($chunkIndex === 0) {
            if ($chunkType !== 0x4E4F534A || $chunkLen < 2) {
                throw new OwnerGeneticCatalogException(422, 'invalid_glb_json_chunk');
            }
            $jsonPayload = $chunkData;
        } elseif ($chunkType !== 0x004E4942) {
            throw new OwnerGeneticCatalogException(422, 'invalid_glb_chunk_type');
        }
        $chunkIndex++;
    }

    if ($offset !== $totalLen || !is_string($jsonPayload)) {
        throw new OwnerGeneticCatalogException(422, 'invalid_glb_chunk');
    }

    try {
        $gltf = json_decode(rtrim($jsonPayload, " \0"), true, 512, JSON_THROW_ON_ERROR);
    } catch (Throwable) {
        throw new OwnerGeneticCatalogException(422, 'invalid_glb_json');
    }

    if (
        !is_array($gltf)
        || !is_array($gltf['asset'] ?? null)
        || !is_string($gltf['asset']['version'] ?? null)
        || !str_starts_with($gltf['asset']['version'], '2.')
    ) {
        throw new OwnerGeneticCatalogException(422, 'invalid_glb_version');
    }

    foreach (['buffers', 'images'] as $resourceKey) {
        $entries = $gltf[$resourceKey] ?? null;
        if ($entries === null) {
            continue;
        }
        if (!is_array($entries)) {
            throw new OwnerGeneticCatalogException(422, 'invalid_glb_json');
        }
        foreach ($entries as $entry) {
            if (is_array($entry) && array_key_exists('uri', $entry)) {
                $uri = $entry['uri'];
                if (!is_string($uri) || !str_starts_with(strtolower($uri), 'data:')) {
                    throw new OwnerGeneticCatalogException(422, 'invalid_glb_external_uri');
                }
            }
        }
    }

    return [
        'mesh_count' => is_array($gltf['meshes'] ?? null) ? count($gltf['meshes']) : 0,
        'node_count' => is_array($gltf['nodes'] ?? null) ? count($gltf['nodes']) : 0,
        'material_count' => is_array($gltf['materials'] ?? null) ? count($gltf['materials']) : 0,
        'byte_length' => $totalLen,
    ];
}

function narrrfs_owner_genetic_slug(?string $hint): string
{
    $raw = strtolower(trim((string)$hint));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $raw);
    $slug = trim((string)$slug, '-');
    if (strlen($slug) > 48) {
        $slug = rtrim(substr($slug, 0, 48), '-');
    }
    return strlen($slug) >= 2 ? $slug : 'genetic-asset';
}

/**
 * Upload one validated Genetic asset (.glb 3D model or 2D preview image).
 *
 * @return array{asset_kind:string,public_path:string,glb_summary?:array<string,int>}
 */
function narrrfs_owner_genetic_asset_upload(
    array $file,
    string $traitType,
    string $assetKind,
    ?string $slugHint = null,
    ?callable $isUploaded = null,
    ?callable $move = null,
    ?array $dirsOverride = null
): array {
    $isUploaded ??= 'is_uploaded_file';
    $move ??= 'move_uploaded_file';

    $normalizedType = narrrfs_owner_genetic_normalize_trait_type($traitType);
    $folder = $normalizedType === 'Outfit' ? 'outfit' : 'accessories';
    $assetKind = strtolower(trim($assetKind));
    if (!in_array($assetKind, ['glb', 'preview'], true)) {
        throw new OwnerGeneticCatalogException(400, 'invalid_asset_kind');
    }

    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    $tmp = $file['tmp_name'] ?? null;
    $size = $file['size'] ?? null;
    $maxBytes = $assetKind === 'glb' ? NARRRFS_OWNER_GENETIC_GLB_MAX_BYTES : NARRRFS_OWNER_GENETIC_PREVIEW_MAX_BYTES;
    if (
        !is_int($error)
        || $error !== UPLOAD_ERR_OK
        || !is_string($tmp)
        || $tmp === ''
        || !is_int($size)
        || $size < 1
        || $size > $maxBytes
        || !$isUploaded($tmp)
    ) {
        throw new OwnerGeneticCatalogException(422, 'invalid_upload');
    }

    $slug = narrrfs_owner_genetic_slug($slugHint);
    $suffix = bin2hex(random_bytes(8));
    $local = PHP_OS_FAMILY === 'Windows' || str_contains((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), 'xampp');
    $repoRoot = dirname(__DIR__, 2);

    $glbSummary = null;
    if ($assetKind === 'glb') {
        $bytes = file_get_contents($tmp);
        if (!is_string($bytes)) {
            throw new OwnerGeneticCatalogException(422, 'invalid_glb_file');
        }
        $glbSummary = narrrfs_owner_genetic_validate_glb_bytes($bytes);
        $filename = $slug . '-' . $suffix . '.glb';
        $publicPath = '/public/three.js/public/genetic/' . $folder . '/' . $filename;
        $primaryDir = $dirsOverride['primary_dir'] ?? ($local
            ? $repoRoot . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'three.js' . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'genetic' . DIRECTORY_SEPARATOR . $folder
            : '/data/public/three.js/public/genetic/' . $folder);
        $mirrorDir = array_key_exists('mirror_dir', $dirsOverride ?? [])
            ? $dirsOverride['mirror_dir']
            : ($local
                ? $repoRoot . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'genetic' . DIRECTORY_SEPARATOR . 'glb' . DIRECTORY_SEPARATOR . $folder
                : null);
    } else {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo === false ? false : finfo_file($finfo, $tmp);
        if ($finfo !== false) {
            finfo_close($finfo);
        }
        $extensions = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
        $dimensions = @getimagesize($tmp);
        if (
            !is_string($mime)
            || !isset($extensions[$mime])
            || !is_array($dimensions)
            || !isset($dimensions[0], $dimensions[1], $dimensions['mime'])
            || $dimensions['mime'] !== $mime
            || (int)$dimensions[0] < 1
            || (int)$dimensions[1] < 1
            || (int)$dimensions[0] > NARRRFS_OWNER_GENETIC_PREVIEW_MAX_DIMENSION
            || (int)$dimensions[1] > NARRRFS_OWNER_GENETIC_PREVIEW_MAX_DIMENSION
        ) {
            throw new OwnerGeneticCatalogException(422, 'invalid_image');
        }
        $filename = $slug . '-' . $suffix . '.' . $extensions[$mime];
        $publicPath = '/public/three.js/public/genetic/previews/' . $folder . '/' . $filename;
        $primaryDir = $dirsOverride['primary_dir'] ?? ($local
            ? $repoRoot . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'three.js' . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'genetic' . DIRECTORY_SEPARATOR . 'previews' . DIRECTORY_SEPARATOR . $folder
            : '/data/public/three.js/public/genetic/previews/' . $folder);
        $mirrorDir = array_key_exists('mirror_dir', $dirsOverride ?? [])
            ? $dirsOverride['mirror_dir']
            : ($local
                ? $repoRoot . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'genetic' . DIRECTORY_SEPARATOR . 'previews' . DIRECTORY_SEPARATOR . $folder
                : null);
    }

    if (!is_dir($primaryDir) && !mkdir($primaryDir, 0775, true) && !is_dir($primaryDir)) {
        throw new RuntimeException('asset_storage_unavailable');
    }
    if (!is_writable($primaryDir)) {
        throw new RuntimeException('asset_storage_unavailable');
    }

    $target = $primaryDir . DIRECTORY_SEPARATOR . $filename;
    if (file_exists($target) || !$move($tmp, $target) || !is_file($target) || (int)filesize($target) < 1) {
        throw new RuntimeException('asset_write_failed');
    }

    if (is_string($mirrorDir) && $mirrorDir !== '') {
        if (!is_dir($mirrorDir) && !mkdir($mirrorDir, 0775, true) && !is_dir($mirrorDir)) {
            throw new RuntimeException('asset_mirror_unavailable');
        }
        $mirrorTarget = $mirrorDir . DIRECTORY_SEPARATOR . $filename;
        if (!@copy($target, $mirrorTarget)) {
            throw new RuntimeException('asset_mirror_failed');
        }
    }

    $response = [
        'asset_kind' => $assetKind,
        'public_path' => $publicPath,
    ];
    if ($glbSummary !== null) {
        $response['glb_summary'] = $glbSummary;
    }
    return $response;
}

/** Create or update one Genetic catalog item atomically without touching player items. */
function narrrfs_owner_genetic_item_save(SQLite3 $db, array $input, string $actor): array
{
    $actor = narrrfs_owner_genetic_actor($actor);
    $allowedKeys = [
        'base_price_dspoinc' => true,
        'catalog_id' => true,
        'description' => true,
        'display_title' => true,
        'expected_fingerprint' => true,
        'idempotency_key' => true,
        'image_path' => true,
        'image_type' => true,
        'is_active' => true,
        'is_visible' => true,
        'preview_path' => true,
        'rarity_count' => true,
        'rarity_tier' => true,
        'sort_order' => true,
        'threejs' => true,
        'trait_type' => true,
        'trait_value' => true,
    ];
    foreach ($input as $key => $_) {
        if (!is_string($key) || !isset($allowedKeys[$key])) {
            throw new OwnerGeneticCatalogException(400, 'invalid_request');
        }
    }

    $idempotencyKey = narrrfs_owner_genetic_idempotency($input);
    $catalogId = $input['catalog_id'] ?? null;
    if ($catalogId !== null && (!is_int($catalogId) || $catalogId < 1)) {
        throw new OwnerGeneticCatalogException(400, 'invalid_catalog_id');
    }
    $isUpdate = $catalogId !== null;
    $expectedFingerprint = $input['expected_fingerprint'] ?? null;
    if ($isUpdate && (!is_string($expectedFingerprint) || !preg_match('/\A[a-f0-9]{64}\z/', $expectedFingerprint))) {
        throw new OwnerGeneticCatalogException(400, 'invalid_expected_fingerprint');
    }
    if (!$isUpdate && $expectedFingerprint !== null) {
        throw new OwnerGeneticCatalogException(400, 'invalid_expected_fingerprint');
    }

    $traitTypeInput = array_key_exists('trait_type', $input) && $input['trait_type'] !== null
        ? narrrfs_owner_genetic_normalize_trait_type($input['trait_type'])
        : null;
    $traitValueInput = array_key_exists('trait_value', $input) && $input['trait_value'] !== null
        ? narrrfs_owner_genetic_text($input, 'trait_value', 1, 120, false)
        : null;

    if (!$isUpdate && ($traitTypeInput === null || $traitValueInput === null)) {
        throw new OwnerGeneticCatalogException(400, 'invalid_trait_identity');
    }

    $displayTitle = narrrfs_owner_genetic_text($input, 'display_title', 1, 160, false);
    $description = array_key_exists('description', $input) && $input['description'] !== null
        ? narrrfs_owner_genetic_text($input, 'description', 0, 2000, true)
        : '';

    $rarityTier = strtolower(trim((string)($input['rarity_tier'] ?? 'common')));
    if (!in_array($rarityTier, NARRRFS_OWNER_GENETIC_RARITIES, true)) {
        throw new OwnerGeneticCatalogException(400, 'invalid_rarity_tier');
    }

    $rarityCount = $input['rarity_count'] ?? 0;
    if (!is_int($rarityCount) || $rarityCount < 0 || $rarityCount > 100000) {
        throw new OwnerGeneticCatalogException(400, 'invalid_rarity_count');
    }

    $basePrice = $input['base_price_dspoinc'] ?? 0;
    if (!is_int($basePrice) || $basePrice < 0 || $basePrice > 1000000000) {
        throw new OwnerGeneticCatalogException(400, 'invalid_base_price_dspoinc');
    }

    $sortOrder = $input['sort_order'] ?? 0;
    if (!is_int($sortOrder) || $sortOrder < -10000 || $sortOrder > 100000) {
        throw new OwnerGeneticCatalogException(400, 'invalid_sort_order');
    }

    $imageType = strtolower(trim((string)($input['image_type'] ?? 'glb')));
    if (!in_array($imageType, ['png', 'glb'], true)) {
        throw new OwnerGeneticCatalogException(400, 'invalid_image_type');
    }

    $rawImagePath = $input['image_path'] ?? '';
    $rawPreviewPath = $input['preview_path'] ?? '';
    if (($rawImagePath !== null && !is_string($rawImagePath)) || ($rawPreviewPath !== null && !is_string($rawPreviewPath))) {
        throw new OwnerGeneticCatalogException(400, 'invalid_media_path');
    }
    $imagePath = narrrfs_owner_genetic_validate_media_path($rawImagePath, 'image', $imageType);
    $previewPath = narrrfs_owner_genetic_validate_media_path($rawPreviewPath, 'preview', $imageType);

    $isActive = array_key_exists('is_active', $input) ? narrrfs_owner_genetic_binary($input['is_active'], 'is_active') : 0;
    $isVisible = array_key_exists('is_visible', $input) ? narrrfs_owner_genetic_binary($input['is_visible'], 'is_visible') : 0;

    if ($isActive === 1 && $isVisible === 1) {
        if ($previewPath === '' || ($imageType === 'glb' && !str_ends_with(strtolower($imagePath), '.glb'))) {
            throw new OwnerGeneticCatalogException(422, 'missing_required_live_media');
        }
    }

    $hasThreejsInput = array_key_exists('threejs', $input);
    $threejsMeta = $hasThreejsInput ? narrrfs_owner_genetic_normalize_threejs_meta($input['threejs']) : null;

    $semantic = [
        'action' => $isUpdate ? 'update' : 'create',
        'expected_fingerprint' => $expectedFingerprint,
        'catalog_id' => $catalogId,
        'trait_type' => $traitTypeInput,
        'trait_value' => $traitValueInput,
        'display_title' => $displayTitle,
        'description' => $description,
        'rarity_tier' => $rarityTier,
        'rarity_count' => $rarityCount,
        'base_price_dspoinc' => $basePrice,
        'sort_order' => $sortOrder,
        'image_type' => $imageType,
        'image_path' => $imagePath,
        'preview_path' => $previewPath,
        'is_active' => $isActive,
        'is_visible' => $isVisible,
        'has_threejs' => $hasThreejsInput,
        'threejs' => $threejsMeta,
    ];
    ksort($semantic);
    $requestHash = hash('sha256', json_encode($semantic, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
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
                throw new OwnerGeneticCatalogException(503, 'database_busy');
            }
            throw $e;
        }

        $rStmt = $db->prepare(
            'SELECT r.request_hash, r.audit_id, r.catalog_id, r.expires_at, a.action
             FROM tbl_owner_genetic_catalog_receipts r
             JOIN tbl_owner_genetic_catalog_audit a ON a.audit_id = r.audit_id
             WHERE r.actor_subject = :actor AND r.idempotency_key_hash = :key LIMIT 1'
        );
        $rStmt->bindValue(':actor', $actor, SQLITE3_TEXT);
        $rStmt->bindValue(':key', $keyHash, SQLITE3_TEXT);
        $receipt = narrrfs_owner_genetic_fetch_one($rStmt);
        $rStmt->close();

        if ($receipt !== null) {
            $expiry = strtotime((string)$receipt['expires_at'] . ' UTC');
            if ($expiry === false || $expiry <= time()) {
                throw new OwnerGeneticCatalogException(409, 'idempotency_key_expired');
            }
            if (!hash_equals((string)$receipt['request_hash'], $requestHash)) {
                throw new OwnerGeneticCatalogException(409, 'idempotency_key_reused');
            }
            $existingItem = narrrfs_owner_genetic_fetch_item($db, (int)$receipt['catalog_id']);
            if ($existingItem === null) {
                throw new RuntimeException('Genetic receipt target missing.');
            }
            $db->exec('COMMIT');
            $open = false;
            return [
                'replayed' => true,
                'action' => (string)$receipt['action'],
                'audit_id' => (int)$receipt['audit_id'],
                'item' => narrrfs_owner_genetic_public_item($existingItem),
            ];
        }

        $before = null;
        if ($isUpdate) {
            $before = narrrfs_owner_genetic_fetch_item($db, $catalogId);
            if ($before === null) {
                throw new OwnerGeneticCatalogException(404, 'catalog_item_not_found');
            }
            $current = narrrfs_owner_genetic_public_item($before);
            if (!hash_equals($current['edit_fingerprint'], $expectedFingerprint)) {
                throw new OwnerGeneticCatalogException(409, 'version_conflict');
            }
            if ($traitTypeInput !== null && strcasecmp($traitTypeInput, (string)$before['trait_type']) !== 0) {
                throw new OwnerGeneticCatalogException(409, 'trait_identity_immutable');
            }
            if ($traitValueInput !== null && $traitValueInput !== (string)$before['trait_value']) {
                throw new OwnerGeneticCatalogException(409, 'trait_identity_immutable');
            }

            $metaDecoded = json_decode((string)($before['effect_metadata_json'] ?? '{}'), true);
            $metaObj = is_array($metaDecoded) ? $metaDecoded : [];
            if ($hasThreejsInput) {
                if ($threejsMeta === null) {
                    unset($metaObj['threejs']);
                } else {
                    $metaObj['threejs'] = $threejsMeta;
                }
            }
            $effectJson = $metaObj === []
                ? '{}'
                : json_encode($metaObj, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            $stmt = $db->prepare(
                'UPDATE tbl_genetic_trait_catalog
                 SET display_title = :title,
                     description = :description,
                     rarity_tier = :rarity_tier,
                     rarity_count = :rarity_count,
                     base_price_dspoinc = :base_price,
                     image_type = :image_type,
                     image_path = :image_path,
                     preview_path = :preview_path,
                     effect_metadata_json = :effect_json,
                     is_active = :is_active,
                     is_visible = :is_visible,
                     sort_order = :sort_order,
                     updated_at = CURRENT_TIMESTAMP
                 WHERE catalog_id = :catalog_id'
            );
            $stmt->bindValue(':catalog_id', $catalogId, SQLITE3_INTEGER);
        } else {
            $dupStmt = $db->prepare(
                'SELECT catalog_id FROM tbl_genetic_trait_catalog WHERE LOWER(trait_type) = LOWER(:t) AND LOWER(trait_value) = LOWER(:v) LIMIT 1'
            );
            $dupStmt->bindValue(':t', $traitTypeInput, SQLITE3_TEXT);
            $dupStmt->bindValue(':v', $traitValueInput, SQLITE3_TEXT);
            $dupRow = narrrfs_owner_genetic_fetch_one($dupStmt);
            $dupStmt->close();
            if ($dupRow !== null) {
                throw new OwnerGeneticCatalogException(409, 'duplicate_genetic_trait');
            }

            $metaObj = $threejsMeta === null ? [] : ['threejs' => $threejsMeta];
            $effectJson = $metaObj === []
                ? '{}'
                : json_encode($metaObj, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            $stmt = $db->prepare(
                "INSERT INTO tbl_genetic_trait_catalog
                    (trait_type, trait_value, display_title, description, rarity_tier, rarity_count,
                     base_price_dspoinc, image_type, image_path, preview_path, source_origin,
                     effect_metadata_json, is_active, is_visible, sort_order, created_at, updated_at)
                 VALUES
                    (:trait_type, :trait_value, :title, :description, :rarity_tier, :rarity_count,
                     :base_price, :image_type, :image_path, :preview_path, 'owner_catalog',
                     :effect_json, :is_active, :is_visible, :sort_order, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)"
            );
            $stmt->bindValue(':trait_type', $traitTypeInput, SQLITE3_TEXT);
            $stmt->bindValue(':trait_value', $traitValueInput, SQLITE3_TEXT);
        }

        $stmt->bindValue(':title', $displayTitle, SQLITE3_TEXT);
        $stmt->bindValue(':description', $description, SQLITE3_TEXT);
        $stmt->bindValue(':rarity_tier', $rarityTier, SQLITE3_TEXT);
        $stmt->bindValue(':rarity_count', $rarityCount, SQLITE3_INTEGER);
        $stmt->bindValue(':base_price', $basePrice, SQLITE3_INTEGER);
        $stmt->bindValue(':image_type', $imageType, SQLITE3_TEXT);
        $stmt->bindValue(':image_path', $imagePath, SQLITE3_TEXT);
        $stmt->bindValue(':preview_path', $previewPath, SQLITE3_TEXT);
        $stmt->bindValue(':effect_json', $effectJson, SQLITE3_TEXT);
        $stmt->bindValue(':is_active', $isActive, SQLITE3_INTEGER);
        $stmt->bindValue(':is_visible', $isVisible, SQLITE3_INTEGER);
        $stmt->bindValue(':sort_order', $sortOrder, SQLITE3_INTEGER);
        $res = $stmt->execute();
        if (!$res instanceof SQLite3Result) {
            throw new RuntimeException('Genetic catalog write failed.');
        }
        $res->finalize();
        $stmt->close();

        if ($isUpdate && $db->changes() !== 1) {
            throw new RuntimeException('Genetic update modified unexpected row count.');
        }
        $targetId = $isUpdate ? $catalogId : (int)$db->lastInsertRowID();
        if ($targetId < 1) {
            throw new RuntimeException('Genetic catalog ID unavailable.');
        }

        $after = narrrfs_owner_genetic_fetch_item($db, $targetId);
        if ($after === null) {
            throw new RuntimeException('Saved Genetic item unavailable.');
        }
        $publicAfter = narrrfs_owner_genetic_public_item($after);
        $publicBefore = $before !== null ? narrrfs_owner_genetic_public_item($before) : null;
        $action = $isUpdate ? 'updated' : 'created';

        $auditStmt = $db->prepare(
            'INSERT INTO tbl_owner_genetic_catalog_audit (actor_subject, catalog_id, action, before_json, after_json, request_hash)
             VALUES (:actor, :catalog_id, :action, :before_json, :after_json, :hash)'
        );
        $auditStmt->bindValue(':actor', $actor, SQLITE3_TEXT);
        $auditStmt->bindValue(':catalog_id', $targetId, SQLITE3_INTEGER);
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
            throw new RuntimeException('Genetic audit failed.');
        }
        $auditRes->finalize();
        $auditStmt->close();
        $auditId = (int)$db->lastInsertRowID();

        $expires = gmdate('Y-m-d H:i:s', time() + NARRRFS_OWNER_GENETIC_RECEIPT_TTL_SECONDS);
        $saveReceipt = $db->prepare(
            'INSERT INTO tbl_owner_genetic_catalog_receipts (actor_subject, idempotency_key_hash, request_hash, audit_id, catalog_id, expires_at)
             VALUES (:actor, :key, :hash, :audit_id, :catalog_id, :expires)'
        );
        $saveReceipt->bindValue(':actor', $actor, SQLITE3_TEXT);
        $saveReceipt->bindValue(':key', $keyHash, SQLITE3_TEXT);
        $saveReceipt->bindValue(':hash', $requestHash, SQLITE3_TEXT);
        $saveReceipt->bindValue(':audit_id', $auditId, SQLITE3_INTEGER);
        $saveReceipt->bindValue(':catalog_id', $targetId, SQLITE3_INTEGER);
        $saveReceipt->bindValue(':expires', $expires, SQLITE3_TEXT);
        $saveRes = $saveReceipt->execute();
        if (!$saveRes instanceof SQLite3Result) {
            throw new RuntimeException('Genetic receipt failed.');
        }
        $saveRes->finalize();
        $saveReceipt->close();

        if (!$db->exec('COMMIT')) {
            throw new RuntimeException('Genetic commit failed.');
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
                error_log('[OWNER GENETIC CATALOG] rollback failed');
            }
        }
        throw $e;
    }
}

/** Toggle is_active / is_visible on an existing Genetic catalog row atomically. */
function narrrfs_owner_genetic_item_toggle(SQLite3 $db, array $input, string $actor): array
{
    $actor = narrrfs_owner_genetic_actor($actor);
    $keys = array_keys($input);
    sort($keys);
    $expected = ['catalog_id', 'idempotency_key', 'is_active', 'is_visible'];
    if ($keys !== $expected) {
        throw new OwnerGeneticCatalogException(400, 'invalid_request');
    }

    $idempotencyKey = narrrfs_owner_genetic_idempotency($input);
    $catalogId = $input['catalog_id'];
    if (!is_int($catalogId) || $catalogId < 1) {
        throw new OwnerGeneticCatalogException(400, 'invalid_catalog_id');
    }
    $isActive = narrrfs_owner_genetic_binary($input['is_active'], 'is_active');
    $isVisible = narrrfs_owner_genetic_binary($input['is_visible'], 'is_visible');

    $semantic = [
        'action' => 'toggle',
        'catalog_id' => $catalogId,
        'is_active' => $isActive,
        'is_visible' => $isVisible,
    ];
    $requestHash = hash('sha256', json_encode($semantic, JSON_THROW_ON_ERROR));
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
                throw new OwnerGeneticCatalogException(503, 'database_busy');
            }
            throw $e;
        }

        $rStmt = $db->prepare(
            'SELECT request_hash, audit_id, catalog_id, expires_at
             FROM tbl_owner_genetic_catalog_receipts
             WHERE actor_subject = :actor AND idempotency_key_hash = :key LIMIT 1'
        );
        $rStmt->bindValue(':actor', $actor, SQLITE3_TEXT);
        $rStmt->bindValue(':key', $keyHash, SQLITE3_TEXT);
        $receipt = narrrfs_owner_genetic_fetch_one($rStmt);
        $rStmt->close();

        if ($receipt !== null) {
            $expiry = strtotime((string)$receipt['expires_at'] . ' UTC');
            if ($expiry === false || $expiry <= time()) {
                throw new OwnerGeneticCatalogException(409, 'idempotency_key_expired');
            }
            if (!hash_equals((string)$receipt['request_hash'], $requestHash)) {
                throw new OwnerGeneticCatalogException(409, 'idempotency_key_reused');
            }
            $existingItem = narrrfs_owner_genetic_fetch_item($db, (int)$receipt['catalog_id']);
            if ($existingItem === null) {
                throw new RuntimeException('Genetic toggle receipt target missing.');
            }
            $db->exec('COMMIT');
            $open = false;
            return [
                'replayed' => true,
                'action' => 'toggled',
                'audit_id' => (int)$receipt['audit_id'],
                'item' => narrrfs_owner_genetic_public_item($existingItem),
            ];
        }

        $before = narrrfs_owner_genetic_fetch_item($db, $catalogId);
        if ($before === null) {
            throw new OwnerGeneticCatalogException(404, 'catalog_item_not_found');
        }
        $publicBefore = narrrfs_owner_genetic_public_item($before);

        if ($isActive === 1 && $isVisible === 1) {
            $previewPath = trim((string)($before['preview_path'] ?? ''));
            $imagePath = trim((string)($before['image_path'] ?? ''));
            $imageType = strtolower(trim((string)($before['image_type'] ?? 'png')));
            if ($previewPath === '' || ($imageType === 'glb' && !str_ends_with(strtolower($imagePath), '.glb'))) {
                throw new OwnerGeneticCatalogException(422, 'missing_required_live_media');
            }
        }

        $stmt = $db->prepare(
            'UPDATE tbl_genetic_trait_catalog
             SET is_active = :is_active, is_visible = :is_visible, updated_at = CURRENT_TIMESTAMP
             WHERE catalog_id = :catalog_id'
        );
        $stmt->bindValue(':is_active', $isActive, SQLITE3_INTEGER);
        $stmt->bindValue(':is_visible', $isVisible, SQLITE3_INTEGER);
        $stmt->bindValue(':catalog_id', $catalogId, SQLITE3_INTEGER);
        $res = $stmt->execute();
        if (!$res instanceof SQLite3Result) {
            throw new RuntimeException('Genetic toggle failed.');
        }
        $res->finalize();
        $stmt->close();

        $after = narrrfs_owner_genetic_fetch_item($db, $catalogId);
        if ($after === null) {
            throw new RuntimeException('Toggled Genetic item unavailable.');
        }
        $publicAfter = narrrfs_owner_genetic_public_item($after);

        $auditStmt = $db->prepare(
            'INSERT INTO tbl_owner_genetic_catalog_audit (actor_subject, catalog_id, action, before_json, after_json, request_hash)
             VALUES (:actor, :catalog_id, \'toggled\', :before_json, :after_json, :hash)'
        );
        $auditStmt->bindValue(':actor', $actor, SQLITE3_TEXT);
        $auditStmt->bindValue(':catalog_id', $catalogId, SQLITE3_INTEGER);
        $auditStmt->bindValue(':before_json', json_encode($publicBefore, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), SQLITE3_TEXT);
        $auditStmt->bindValue(':after_json', json_encode($publicAfter, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), SQLITE3_TEXT);
        $auditStmt->bindValue(':hash', $requestHash, SQLITE3_TEXT);
        $auditRes = $auditStmt->execute();
        if (!$auditRes instanceof SQLite3Result) {
            throw new RuntimeException('Genetic toggle audit failed.');
        }
        $auditRes->finalize();
        $auditStmt->close();
        $auditId = (int)$db->lastInsertRowID();

        $expires = gmdate('Y-m-d H:i:s', time() + NARRRFS_OWNER_GENETIC_RECEIPT_TTL_SECONDS);
        $saveReceipt = $db->prepare(
            'INSERT INTO tbl_owner_genetic_catalog_receipts (actor_subject, idempotency_key_hash, request_hash, audit_id, catalog_id, expires_at)
             VALUES (:actor, :key, :hash, :audit_id, :catalog_id, :expires)'
        );
        $saveReceipt->bindValue(':actor', $actor, SQLITE3_TEXT);
        $saveReceipt->bindValue(':key', $keyHash, SQLITE3_TEXT);
        $saveReceipt->bindValue(':hash', $requestHash, SQLITE3_TEXT);
        $saveReceipt->bindValue(':audit_id', $auditId, SQLITE3_INTEGER);
        $saveReceipt->bindValue(':catalog_id', $catalogId, SQLITE3_INTEGER);
        $saveReceipt->bindValue(':expires', $expires, SQLITE3_TEXT);
        $saveRes = $saveReceipt->execute();
        if (!$saveRes instanceof SQLite3Result) {
            throw new RuntimeException('Genetic toggle receipt failed.');
        }
        $saveRes->finalize();
        $saveReceipt->close();

        if (!$db->exec('COMMIT')) {
            throw new RuntimeException('Genetic toggle commit failed.');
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
                error_log('[OWNER GENETIC CATALOG] toggle rollback failed');
            }
        }
        throw $e;
    }
}
