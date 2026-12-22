<?php
declare(strict_types=1);

/**
 * Owner Control Partner Management V1.
 *
 * This service owns metadata and presentation-media administration only. It
 * never changes player economy, rewards, inventory, or partner credentials.
 */
final class OwnerPartnerManagementException extends RuntimeException
{
    public function __construct(public readonly int $status, public readonly string $publicCode)
    {
        parent::__construct($publicCode);
    }
}

const NARRRFS_OWNER_PARTNER_RECEIPT_TTL_SECONDS = 900;
const NARRRFS_OWNER_PARTNER_IMAGE_MAX_BYTES = 5_000_000;
const NARRRFS_OWNER_PARTNER_VIDEO_MAX_BYTES = 25_000_000;
const NARRRFS_OWNER_PARTNER_MAX_GALLERY_ITEMS = 7;

function narrrfs_owner_partner_one(SQLite3Stmt $statement): ?array
{
    $result = $statement->execute();
    if (!$result instanceof SQLite3Result) {
        throw new RuntimeException('Partner query failed.');
    }
    $row = $result->fetchArray(SQLITE3_ASSOC);
    $result->finalize();
    return is_array($row) ? $row : null;
}

function narrrfs_owner_partner_actor(string $actor): string
{
    if (preg_match('/^\d{17,20}$/D', $actor) !== 1) {
        throw new OwnerPartnerManagementException(400, 'invalid_actor');
    }
    return $actor;
}

function narrrfs_owner_partner_text(array $input, string $key, int $min, int $max, bool $multiline = false): string
{
    if (!array_key_exists($key, $input) || !is_string($input[$key])) {
        throw new OwnerPartnerManagementException(400, 'invalid_' . $key);
    }
    $value = trim($input[$key]);
    $pattern = $multiline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u' : '/[\x00-\x1F\x7F]/u';
    $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    if (preg_match($pattern, $value) === 1 || $length < $min || $length > $max) {
        throw new OwnerPartnerManagementException(400, 'invalid_' . $key);
    }
    return $value;
}

function narrrfs_owner_partner_optional_text(array $input, string $key, int $max, bool $multiline = false): string
{
    if (!array_key_exists($key, $input)) {
        return '';
    }
    if (!is_string($input[$key])) {
        throw new OwnerPartnerManagementException(400, 'invalid_' . $key);
    }
    return narrrfs_owner_partner_text($input + [$key => ''], $key, 0, $max, $multiline);
}

/**
 * Existing partner records predate this owner surface and can contain legacy
 * metadata which does not meet a new-field validator. A visibility-only edit
 * must preserve an unchanged stored value; any changed value is validated.
 */
function narrrfs_owner_partner_unchanged_legacy_value(array $input, ?array $existing, string $key): ?string
{
    if ($existing === null || !array_key_exists($key, $input) || !is_string($input[$key])) {
        return null;
    }
    $stored = (string)($existing[$key] ?? '');
    return trim($input[$key]) === trim($stored) ? $stored : null;
}

function narrrfs_owner_partner_bool(mixed $value, string $name): int
{
    if ($value === true || $value === 1 || $value === '1') return 1;
    if ($value === false || $value === 0 || $value === '0') return 0;
    throw new OwnerPartnerManagementException(400, 'invalid_' . $name);
}

function narrrfs_owner_partner_slug(string $slug): string
{
    if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+){0,79}$/D', $slug) !== 1) {
        throw new OwnerPartnerManagementException(400, 'invalid_partner_slug');
    }
    return $slug;
}

function narrrfs_owner_partner_url(string $value, string $field): string
{
    if ($value === '') return '';
    if (strlen($value) > 500 || filter_var($value, FILTER_VALIDATE_URL) === false || !str_starts_with(strtolower($value), 'https://')) {
        throw new OwnerPartnerManagementException(400, 'invalid_' . $field);
    }
    return $value;
}

function narrrfs_owner_partner_media_filename(mixed $value): string
{
    if (!is_string($value) || preg_match('/^[a-z0-9][a-z0-9._-]{0,180}\.(?:png|jpe?g|gif|webp|mp4|webm)$/iD', $value) !== 1) {
        throw new OwnerPartnerManagementException(400, 'invalid_media_filename');
    }
    return $value;
}

/** Logo and banner slots are image-only because the public card renders them as images. */
function narrrfs_owner_partner_image_filename(mixed $value): string
{
    if (!is_string($value) || preg_match('/^[a-z0-9][a-z0-9._-]{0,180}\.(?:png|jpe?g|gif|webp)$/iD', $value) !== 1) {
        throw new OwnerPartnerManagementException(400, 'invalid_image_filename');
    }
    return $value;
}

/** @return list<array{type:string,filename?:string,video_id?:string}> */
function narrrfs_owner_partner_gallery(mixed $value): array
{
    if ($value === null) return [];
    if (!is_array($value) || count($value) > NARRRFS_OWNER_PARTNER_MAX_GALLERY_ITEMS) {
        throw new OwnerPartnerManagementException(400, 'invalid_gallery_items');
    }
    $items = [];
    foreach ($value as $item) {
        if (!is_array($item) || !is_string($item['type'] ?? null)) {
            throw new OwnerPartnerManagementException(400, 'invalid_gallery_items');
        }
        if ($item['type'] === 'file') {
            $items[] = ['type' => 'file', 'filename' => narrrfs_owner_partner_media_filename($item['filename'] ?? null)];
        } elseif ($item['type'] === 'youtube' && is_string($item['video_id'] ?? null) && preg_match('/^[A-Za-z0-9_-]{6,20}$/D', $item['video_id']) === 1) {
            $items[] = ['type' => 'youtube', 'video_id' => $item['video_id']];
        } else {
            throw new OwnerPartnerManagementException(400, 'invalid_gallery_items');
        }
    }
    return $items;
}

/** @return array<string,mixed> */
function narrrfs_owner_partner_public(array $row): array
{
    $partner = [
        'id' => (int)$row['id'], 'partner_name' => (string)$row['partner_name'],
        'partner_slug' => (string)$row['partner_slug'], 'short_description' => (string)($row['short_description'] ?? ''),
        'long_description' => (string)($row['long_description'] ?? ''), 'partner_type' => (string)($row['partner_type'] ?? ''),
        'discord_url' => (string)($row['discord_url'] ?? ''), 'twitter_url' => (string)($row['twitter_url'] ?? ''),
        'website_url' => (string)($row['website_url'] ?? ''), 'youtube_url' => (string)($row['youtube_url'] ?? ''),
        'additional_info' => (string)($row['additional_info'] ?? ''), 'logo_filename' => (string)($row['logo_filename'] ?? ''),
        'banner_filename' => (string)($row['banner_filename'] ?? ''), 'gallery_images' => json_decode((string)($row['gallery_images'] ?? '[]'), true) ?: [],
        'is_featured' => (int)($row['is_featured'] ?? 0) === 1, 'is_active' => (int)($row['is_active'] ?? 0) === 1,
        'display_order' => (int)($row['display_order'] ?? 0), 'owner_revision' => (int)($row['owner_revision'] ?? 1),
    ];
    $fingerprint = $partner;
    unset($fingerprint['id']);
    $partner['edit_fingerprint'] = hash('sha256', json_encode($fingerprint, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    return $partner;
}

function narrrfs_owner_partner_fetch(SQLite3 $db, int $id): ?array
{
    $stmt = $db->prepare('SELECT id, partner_name, partner_slug, logo_filename, banner_filename, short_description, long_description, partner_type, discord_url, twitter_url, website_url, youtube_url, additional_info, gallery_images, is_featured, is_active, display_order, owner_revision FROM tbl_partners WHERE id = :id LIMIT 1');
    $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
    $row = narrrfs_owner_partner_one($stmt);
    $stmt->close();
    return $row;
}

/** @return array{partners:list<array<string,mixed>>,summary:array<string,int>} */
function narrrfs_owner_partner_list(SQLite3 $db, array $query): array
{
    $status = (string)($query['status'] ?? 'all');
    $search = trim((string)($query['search'] ?? ''));
    if (!in_array($status, ['all', 'active', 'inactive'], true) || strlen($search) > 120 || preg_match('/[\x00-\x1F\x7F]/u', $search) === 1) {
        throw new OwnerPartnerManagementException(400, 'invalid_query');
    }
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
    $summary = $db->querySingle('SELECT COUNT(*) AS total, SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active, SUM(CASE WHEN is_active != 1 THEN 1 ELSE 0 END) AS inactive, SUM(CASE WHEN is_featured = 1 THEN 1 ELSE 0 END) AS featured FROM tbl_partners', true);
    $stmt = $db->prepare("SELECT id, partner_name, partner_slug, logo_filename, banner_filename, short_description, long_description, partner_type, discord_url, twitter_url, website_url, youtube_url, additional_info, gallery_images, is_featured, is_active, display_order, owner_revision FROM tbl_partners WHERE (:status = 'all' OR (:status = 'active' AND is_active = 1) OR (:status = 'inactive' AND is_active != 1)) AND (:search = '' OR partner_name LIKE :like ESCAPE '\\' OR partner_slug LIKE :like ESCAPE '\\' OR COALESCE(partner_type, '') LIKE :like ESCAPE '\\') ORDER BY is_featured DESC, display_order ASC, id DESC LIMIT 200");
    $stmt->bindValue(':status', $status, SQLITE3_TEXT); $stmt->bindValue(':search', $search, SQLITE3_TEXT); $stmt->bindValue(':like', $like, SQLITE3_TEXT);
    $result = $stmt->execute(); if (!$result instanceof SQLite3Result) throw new RuntimeException('Partner list unavailable.');
    $partners=[]; while (($row=$result->fetchArray(SQLITE3_ASSOC)) !== false) $partners[]=narrrfs_owner_partner_public($row);
    $result->finalize(); $stmt->close();
    return ['partners'=>$partners,'summary'=>['total'=>(int)($summary['total']??0),'active'=>(int)($summary['active']??0),'inactive'=>(int)($summary['inactive']??0),'featured'=>(int)($summary['featured']??0)]];
}

/** Create or update one partner with a durable receipt and immutable audit. */
function narrrfs_owner_partner_save(
    SQLite3 $db,
    array $input,
    string $actor,
    string $auditOperation = 'update'
): array
{
    $actor = narrrfs_owner_partner_actor($actor);
    if (!in_array($auditOperation, ['update', 'toggle', 'media_upload'], true)) {
        throw new LogicException('Invalid internal Partner audit operation.');
    }
    $allowedKeys = [
        'id', 'expected_fingerprint', 'idempotency_key', 'partner_name',
        'partner_slug', 'short_description', 'long_description', 'partner_type',
        'discord_url', 'twitter_url', 'website_url', 'youtube_url',
        'additional_info', 'logo_filename', 'banner_filename', 'gallery_items',
        'is_featured', 'is_active', 'display_order',
    ];
    foreach (array_keys($input) as $key) {
        if (!is_string($key) || !in_array($key, $allowedKeys, true)) {
            throw new OwnerPartnerManagementException(400, 'invalid_request_field');
        }
    }
    $key = narrrfs_owner_partner_text($input, 'idempotency_key', 16, 128, false);
    if (preg_match('/^[A-Za-z0-9_-]+$/D', $key) !== 1) {
        throw new OwnerPartnerManagementException(400, 'invalid_idempotency_key');
    }
    $id = $input['id'] ?? null;
    if ($id !== null && (!is_int($id) || $id < 1)) {
        throw new OwnerPartnerManagementException(400, 'invalid_id');
    }
    $isUpdate = $id !== null;
    $expected = $input['expected_fingerprint'] ?? null;
    if ($isUpdate && (!is_string($expected) || preg_match('/^[a-f0-9]{64}$/D', $expected) !== 1)) {
        throw new OwnerPartnerManagementException(400, 'invalid_expected_fingerprint');
    }
    $validationBefore = $isUpdate ? narrrfs_owner_partner_fetch($db, $id) : null;
    if ($isUpdate && !$validationBefore) {
        throw new OwnerPartnerManagementException(404, 'partner_not_found');
    }
    $preserved = static fn (string $field): ?string => narrrfs_owner_partner_unchanged_legacy_value($input, $validationBefore, $field);
    $storedGallery = $validationBefore ? (json_decode((string)($validationBefore['gallery_images'] ?? '[]'), true) ?: []) : [];
    $preserveGallery = $validationBefore !== null
        && array_key_exists('gallery_items', $input)
        && is_array($input['gallery_items'])
        && $input['gallery_items'] === $storedGallery;
    $data = [
        'partner_name' => $preserved('partner_name') ?? narrrfs_owner_partner_text($input, 'partner_name', 1, 160),
        'partner_slug' => $preserved('partner_slug') ?? narrrfs_owner_partner_slug(narrrfs_owner_partner_text($input, 'partner_slug', 1, 160)),
        'short_description' => $preserved('short_description') ?? narrrfs_owner_partner_text($input, 'short_description', 1, 600, true),
        'long_description' => $preserved('long_description') ?? narrrfs_owner_partner_optional_text($input, 'long_description', 5000, true),
        'partner_type' => $preserved('partner_type') ?? narrrfs_owner_partner_text($input, 'partner_type', 1, 80),
        'discord_url' => $preserved('discord_url') ?? narrrfs_owner_partner_url(narrrfs_owner_partner_optional_text($input, 'discord_url', 500), 'discord_url'),
        'twitter_url' => $preserved('twitter_url') ?? narrrfs_owner_partner_url(narrrfs_owner_partner_optional_text($input, 'twitter_url', 500), 'twitter_url'),
        'website_url' => $preserved('website_url') ?? narrrfs_owner_partner_url(narrrfs_owner_partner_optional_text($input, 'website_url', 500), 'website_url'),
        'youtube_url' => $preserved('youtube_url') ?? narrrfs_owner_partner_url(narrrfs_owner_partner_optional_text($input, 'youtube_url', 500), 'youtube_url'),
        'additional_info' => $preserved('additional_info') ?? narrrfs_owner_partner_optional_text($input, 'additional_info', 2000, true),
        'logo_filename' => $preserved('logo_filename') ?? (($input['logo_filename'] ?? '') === '' ? '' : narrrfs_owner_partner_image_filename($input['logo_filename'])),
        'banner_filename' => $preserved('banner_filename') ?? (($input['banner_filename'] ?? '') === '' ? '' : narrrfs_owner_partner_image_filename($input['banner_filename'])),
        'gallery_images' => $preserveGallery ? $storedGallery : narrrfs_owner_partner_gallery($input['gallery_items'] ?? []),
        'is_featured' => narrrfs_owner_partner_bool($input['is_featured'] ?? false, 'is_featured'),
        'is_active' => narrrfs_owner_partner_bool($input['is_active'] ?? false, 'is_active'),
        'display_order' => $input['display_order'] ?? 0,
    ];
    if (!is_int($data['display_order']) || $data['display_order'] < 0 || $data['display_order'] > 100000) {
        throw new OwnerPartnerManagementException(400, 'invalid_display_order');
    }
    $semantic = ['id' => $id, 'expected_fingerprint' => $expected] + $data;
    ksort($semantic);
    $requestHash = hash('sha256', json_encode($semantic, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    $keyHash = hash('sha256', $actor . "\n" . $key);
    $db->enableExceptions(true);
    $db->busyTimeout(5000);
    $open = false;
    try {
        $db->exec('BEGIN IMMEDIATE');
        $open = true;
        $receiptStmt = $db->prepare('SELECT request_hash, partner_id, audit_id FROM tbl_owner_partner_receipts WHERE actor_subject = :actor AND idempotency_key_hash = :key LIMIT 1');
        $receiptStmt->bindValue(':actor', $actor);
        $receiptStmt->bindValue(':key', $keyHash);
        $receipt = narrrfs_owner_partner_one($receiptStmt);
        $receiptStmt->close();
        if ($receipt) {
            if (!hash_equals((string)$receipt['request_hash'], $requestHash)) {
                throw new OwnerPartnerManagementException(409, 'idempotency_key_reused');
            }
            $row = narrrfs_owner_partner_fetch($db, (int)$receipt['partner_id']);
            if (!$row) throw new RuntimeException('Receipt target unavailable.');
            $db->exec('COMMIT');
            $open = false;
            return ['replayed' => true, 'audit_id' => (int)$receipt['audit_id'], 'partner' => narrrfs_owner_partner_public($row)];
        }
        $before = null;
        if ($isUpdate) {
            $before = narrrfs_owner_partner_fetch($db, $id);
            if (!$before) throw new OwnerPartnerManagementException(404, 'partner_not_found');
            if (!hash_equals(narrrfs_owner_partner_public($before)['edit_fingerprint'], $expected)) {
                throw new OwnerPartnerManagementException(409, 'version_conflict');
            }
        }
        $sql = $isUpdate
            ? 'UPDATE tbl_partners SET partner_name=:partner_name,partner_slug=:partner_slug,short_description=:short_description,long_description=:long_description,partner_type=:partner_type,discord_url=:discord_url,twitter_url=:twitter_url,website_url=:website_url,youtube_url=:youtube_url,additional_info=:additional_info,logo_filename=:logo_filename,banner_filename=:banner_filename,gallery_images=:gallery_images,is_featured=:is_featured,is_active=:is_active,display_order=:display_order,owner_revision=owner_revision+1,updated_at=CURRENT_TIMESTAMP WHERE id=:id'
            : 'INSERT INTO tbl_partners (partner_name,partner_slug,short_description,long_description,partner_type,discord_url,twitter_url,website_url,youtube_url,additional_info,logo_filename,banner_filename,gallery_images,is_featured,is_active,display_order) VALUES (:partner_name,:partner_slug,:short_description,:long_description,:partner_type,:discord_url,:twitter_url,:website_url,:youtube_url,:additional_info,:logo_filename,:banner_filename,:gallery_images,:is_featured,:is_active,:display_order)';
        $stmt = $db->prepare($sql);
        foreach ($data as $field => $value) {
            $serialized = $field === 'gallery_images' ? json_encode($value, JSON_THROW_ON_ERROR) : $value;
            $stmt->bindValue(':' . $field, $serialized, is_int($value) ? SQLITE3_INTEGER : SQLITE3_TEXT);
        }
        if ($isUpdate) $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
        $stmt->execute();
        $stmt->close();
        $partnerId = $isUpdate ? $id : (int)$db->lastInsertRowID();
        $after = narrrfs_owner_partner_fetch($db, $partnerId);
        if (!$after) throw new RuntimeException('Partner save verification failed.');
        $audit = $db->prepare('INSERT INTO tbl_owner_partner_audit (partner_id,actor_subject,operation,before_json,after_json) VALUES (:partner_id,:actor,:operation,:before,:after)');
        $audit->bindValue(':partner_id', $partnerId, SQLITE3_INTEGER);
        $audit->bindValue(':actor', $actor);
        $audit->bindValue(':operation', $isUpdate ? $auditOperation : 'create');
        $audit->bindValue(':before', $before ? json_encode(narrrfs_owner_partner_public($before), JSON_THROW_ON_ERROR) : null, SQLITE3_TEXT);
        $audit->bindValue(':after', json_encode(narrrfs_owner_partner_public($after), JSON_THROW_ON_ERROR));
        $audit->execute();
        $audit->close();
        $auditId = (int)$db->lastInsertRowID();
        $receiptStmt = $db->prepare('INSERT INTO tbl_owner_partner_receipts (actor_subject,idempotency_key_hash,request_hash,audit_id,partner_id) VALUES (:actor,:key,:hash,:audit,:partner)');
        $receiptStmt->bindValue(':actor', $actor);
        $receiptStmt->bindValue(':key', $keyHash);
        $receiptStmt->bindValue(':hash', $requestHash);
        $receiptStmt->bindValue(':audit', $auditId, SQLITE3_INTEGER);
        $receiptStmt->bindValue(':partner', $partnerId, SQLITE3_INTEGER);
        $receiptStmt->execute();
        $receiptStmt->close();
        $db->exec('COMMIT');
        $open = false;
        return ['replayed' => false, 'audit_id' => $auditId, 'partner' => narrrfs_owner_partner_public($after)];
    } catch (Throwable $e) {
        // SQLite's last error can be cleared by ROLLBACK, so capture it before
        // unwinding the transaction and mapping the safe public response.
        $sqliteCode = $db->lastErrorCode() & 255;
        if ($open) { try { $db->exec('ROLLBACK'); } catch (Throwable) {} }
        if (in_array($sqliteCode, [5, 6], true)) {
            throw new OwnerPartnerManagementException(503, 'database_busy');
        }
        if ($sqliteCode === 19) {
            throw new OwnerPartnerManagementException(409, 'partner_conflict');
        }
        throw $e;
    }
}

function narrrfs_owner_partner_media_directory(): string
{
    $local = PHP_OS_FAMILY === 'Windows' || str_contains((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), 'xampp');
    return $local ? dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'partners' : '/data/img/partners';
}

/**
 * Validate and persist one new partner asset. The caller owns attaching the
 * returned filename to a reviewed partner revision, so arbitrary browser paths
 * can never enter the public partner document.
 */
function narrrfs_owner_partner_store_media(array $file, string $slot, ?callable $isUploaded = null, ?callable $move = null, ?string $directoryOverride = null): string
{
    if (!in_array($slot, ['logo', 'banner', 'gallery'], true)) throw new OwnerPartnerManagementException(400, 'invalid_media_slot');
    $isUploaded ??= 'is_uploaded_file'; $move ??= 'move_uploaded_file';
    $error=$file['error']??UPLOAD_ERR_NO_FILE; $tmp=$file['tmp_name']??null; $size=$file['size']??null;
    if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) throw new OwnerPartnerManagementException(422,'media_too_large');
    if (!is_int($error)||$error!==UPLOAD_ERR_OK||!is_string($tmp)||$tmp===''||!is_int($size)||$size<1||!$isUploaded($tmp)) throw new OwnerPartnerManagementException(422,'invalid_upload');
    $finfo=finfo_open(FILEINFO_MIME_TYPE); $mime=$finfo===false?false:finfo_file($finfo,$tmp); if($finfo!==false)finfo_close($finfo);
    $extensions=['image/png'=>'png','image/jpeg'=>'jpg','image/gif'=>'gif','image/webp'=>'webp','video/mp4'=>'mp4','video/webm'=>'webm'];
    if (!is_string($mime)||!isset($extensions[$mime])) throw new OwnerPartnerManagementException(422,'invalid_media');
    $isVideo=str_starts_with($mime,'video/');
    if ($slot !== 'gallery' && $isVideo) throw new OwnerPartnerManagementException(422, 'invalid_slot_media');
    if ($size>($isVideo?NARRRFS_OWNER_PARTNER_VIDEO_MAX_BYTES:NARRRFS_OWNER_PARTNER_IMAGE_MAX_BYTES)) throw new OwnerPartnerManagementException(422,'media_too_large');
    if (!$isVideo) { $dimensions=@getimagesize($tmp); if(!is_array($dimensions)||($dimensions['mime']??'')!==$mime||(int)($dimensions[0]??0)<1||(int)($dimensions[1]??0)<1||(int)$dimensions[0]>4096||(int)$dimensions[1]>4096) throw new OwnerPartnerManagementException(422,'invalid_image'); }
    $directory=$directoryOverride??narrrfs_owner_partner_media_directory();
    if(!is_dir($directory)&&!mkdir($directory,0775,true)&&!is_dir($directory))throw new RuntimeException('partner_media_unavailable');
    if(!is_writable($directory))throw new RuntimeException('partner_media_unavailable');
    $filename='partner-'.$slot.'-'.bin2hex(random_bytes(16)).'.'.$extensions[$mime]; $target=$directory.DIRECTORY_SEPARATOR.$filename;
    if(file_exists($target)||!$move($tmp,$target)||!is_file($target)||(int)filesize($target)<1)throw new RuntimeException('partner_media_write_failed');
    return $filename;
}

/** Ensure Partner 2027 intake tables exist on writable DB connections. */
function narrrfs_partner_intake_ensure_schema(SQLite3 $db): void
{
    $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS tbl_partner_intake_settings (
    id INTEGER PRIMARY KEY CHECK (id = 1),
    intake_enabled INTEGER NOT NULL DEFAULT 0,
    updated_by TEXT,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);
INSERT OR IGNORE INTO tbl_partner_intake_settings (id, intake_enabled) VALUES (1, 0);
CREATE TABLE IF NOT EXISTS tbl_partner_submissions (
    submission_id INTEGER PRIMARY KEY AUTOINCREMENT,
    partner_name TEXT NOT NULL,
    partner_slug TEXT NOT NULL,
    partner_type TEXT NOT NULL,
    short_description TEXT NOT NULL,
    long_description TEXT DEFAULT '',
    website_url TEXT DEFAULT '',
    discord_url TEXT DEFAULT '',
    twitter_url TEXT DEFAULT '',
    youtube_url TEXT DEFAULT '',
    additional_info TEXT DEFAULT '',
    contact_handle TEXT DEFAULT '',
    logo_filename TEXT DEFAULT '',
    banner_filename TEXT DEFAULT '',
    gallery_images TEXT DEFAULT '[]',
    status TEXT NOT NULL DEFAULT 'pending',
    approved_partner_id INTEGER DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    reviewed_at DATETIME DEFAULT NULL
);
SQL);
}

function narrrfs_partner_intake_table_exists(SQLite3 $db, string $table): bool
{
    $stmt = $db->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
    $stmt->bindValue(':name', $table, SQLITE3_TEXT);
    $row = narrrfs_owner_partner_one($stmt);
    $stmt->close();
    return $row !== null;
}

function narrrfs_partner_intake_is_enabled(SQLite3 $db): bool
{
    if (!narrrfs_partner_intake_table_exists($db, 'tbl_partner_intake_settings')) {
        return false;
    }
    $val = $db->querySingle('SELECT intake_enabled FROM tbl_partner_intake_settings WHERE id = 1');
    return (int)$val === 1;
}

/** @return array{intake_enabled:bool,updated_at:string} */
function narrrfs_partner_intake_set_enabled(SQLite3 $db, bool $enabled, string $actor): array
{
    narrrfs_owner_partner_actor($actor);
    narrrfs_partner_intake_ensure_schema($db);
    $stmt = $db->prepare('UPDATE tbl_partner_intake_settings SET intake_enabled = :enabled, updated_by = :actor, updated_at = CURRENT_TIMESTAMP WHERE id = 1');
    $stmt->bindValue(':enabled', $enabled ? 1 : 0, SQLITE3_INTEGER);
    $stmt->bindValue(':actor', $actor, SQLITE3_TEXT);
    $stmt->execute();
    $stmt->close();
    $updatedAt = (string)($db->querySingle('SELECT updated_at FROM tbl_partner_intake_settings WHERE id = 1') ?: '');
    return ['intake_enabled' => $enabled, 'updated_at' => $updatedAt];
}

/** @return array{intake_enabled:bool,submissions:list<array<string,mixed>>} */
function narrrfs_partner_intake_list(SQLite3 $db): array
{
    $enabled = narrrfs_partner_intake_is_enabled($db);
    if (!narrrfs_partner_intake_table_exists($db, 'tbl_partner_submissions')) {
        return ['intake_enabled' => $enabled, 'submissions' => []];
    }
    $res = $db->query("SELECT submission_id, partner_name, partner_slug, partner_type, short_description, long_description, website_url, discord_url, twitter_url, youtube_url, additional_info, contact_handle, logo_filename, banner_filename, gallery_images, status, approved_partner_id, created_at, reviewed_at FROM tbl_partner_submissions WHERE status != 'archived' ORDER BY CASE status WHEN 'pending' THEN 0 ELSE 1 END, submission_id DESC LIMIT 100");
    $rows = [];
    while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
        $rows[] = [
            'submission_id' => (int)$row['submission_id'],
            'partner_name' => (string)$row['partner_name'],
            'partner_slug' => (string)$row['partner_slug'],
            'partner_type' => (string)$row['partner_type'],
            'short_description' => (string)$row['short_description'],
            'long_description' => (string)($row['long_description'] ?? ''),
            'website_url' => (string)($row['website_url'] ?? ''),
            'discord_url' => (string)($row['discord_url'] ?? ''),
            'twitter_url' => (string)($row['twitter_url'] ?? ''),
            'youtube_url' => (string)($row['youtube_url'] ?? ''),
            'additional_info' => (string)($row['additional_info'] ?? ''),
            'contact_handle' => (string)($row['contact_handle'] ?? ''),
            'logo_filename' => (string)($row['logo_filename'] ?? ''),
            'banner_filename' => (string)($row['banner_filename'] ?? ''),
            'gallery_images' => json_decode((string)($row['gallery_images'] ?? '[]'), true) ?: [],
            'status' => (string)$row['status'],
            'approved_partner_id' => $row['approved_partner_id'] !== null ? (int)$row['approved_partner_id'] : null,
            'created_at' => (string)($row['created_at'] ?? ''),
            'reviewed_at' => (string)($row['reviewed_at'] ?? ''),
        ];
    }
    $res->finalize();
    return ['intake_enabled' => $enabled, 'submissions' => $rows];
}

function narrrfs_partner_intake_extract_youtube_id(string $raw): ?string
{
    $v = trim($raw);
    if ($v === '') return null;
    if (preg_match('/^[A-Za-z0-9_-]{6,20}$/D', $v) === 1) return $v;
    if (preg_match('~(?:youtube\.com/watch\?v=|youtu\.be/|youtube\.com/embed/)([A-Za-z0-9_-]{6,20})~i', $v, $m) === 1) {
        return $m[1];
    }
    throw new OwnerPartnerManagementException(400, 'invalid_youtube_gallery_url');
}

/** @return array<string,mixed> */
function narrrfs_partner_intake_submit(SQLite3 $db, array $input): array
{
    narrrfs_partner_intake_ensure_schema($db);
    if (!narrrfs_partner_intake_is_enabled($db)) {
        throw new OwnerPartnerManagementException(403, 'partner_intake_closed');
    }
    $name = narrrfs_owner_partner_text($input, 'partner_name', 1, 160);
    $rawSlug = trim((string)($input['partner_slug'] ?? ''));
    if ($rawSlug === '') {
        $rawSlug = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
        if ($rawSlug === '') $rawSlug = 'partner-' . bin2hex(random_bytes(3));
    }
    $slug = narrrfs_owner_partner_slug(substr($rawSlug, 0, 80));
    $type = narrrfs_owner_partner_text($input, 'partner_type', 1, 80);
    $shortDesc = narrrfs_owner_partner_text($input, 'short_description', 1, 600, true);
    $longDesc = narrrfs_owner_partner_optional_text($input, 'long_description', 5000, true);
    $websiteUrl = narrrfs_owner_partner_url(narrrfs_owner_partner_optional_text($input, 'website_url', 500), 'website_url');
    $discordUrl = narrrfs_owner_partner_url(narrrfs_owner_partner_optional_text($input, 'discord_url', 500), 'discord_url');
    $twitterUrl = narrrfs_owner_partner_url(narrrfs_owner_partner_optional_text($input, 'twitter_url', 500), 'twitter_url');
    $youtubeUrl = narrrfs_owner_partner_url(narrrfs_owner_partner_optional_text($input, 'youtube_url', 500), 'youtube_url');
    $additionalInfo = narrrfs_owner_partner_optional_text($input, 'additional_info', 2000, true);
    $contactHandle = narrrfs_owner_partner_optional_text($input, 'contact_handle', 120);
    $logoFilename = ($input['logo_filename'] ?? '') === '' ? '' : narrrfs_owner_partner_image_filename($input['logo_filename']);
    $bannerFilename = ($input['banner_filename'] ?? '') === '' ? '' : narrrfs_owner_partner_image_filename($input['banner_filename']);
    $gallery = narrrfs_owner_partner_gallery($input['gallery_items'] ?? []);

    $stmt = $db->prepare('INSERT INTO tbl_partner_submissions (partner_name,partner_slug,partner_type,short_description,long_description,website_url,discord_url,twitter_url,youtube_url,additional_info,contact_handle,logo_filename,banner_filename,gallery_images,status) VALUES (:partner_name,:partner_slug,:partner_type,:short_description,:long_description,:website_url,:discord_url,:twitter_url,:youtube_url,:additional_info,:contact_handle,:logo_filename,:banner_filename,:gallery_images,\'pending\')');
    $stmt->bindValue(':partner_name', $name, SQLITE3_TEXT);
    $stmt->bindValue(':partner_slug', $slug, SQLITE3_TEXT);
    $stmt->bindValue(':partner_type', $type, SQLITE3_TEXT);
    $stmt->bindValue(':short_description', $shortDesc, SQLITE3_TEXT);
    $stmt->bindValue(':long_description', $longDesc, SQLITE3_TEXT);
    $stmt->bindValue(':website_url', $websiteUrl, SQLITE3_TEXT);
    $stmt->bindValue(':discord_url', $discordUrl, SQLITE3_TEXT);
    $stmt->bindValue(':twitter_url', $twitterUrl, SQLITE3_TEXT);
    $stmt->bindValue(':youtube_url', $youtubeUrl, SQLITE3_TEXT);
    $stmt->bindValue(':additional_info', $additionalInfo, SQLITE3_TEXT);
    $stmt->bindValue(':contact_handle', $contactHandle, SQLITE3_TEXT);
    $stmt->bindValue(':logo_filename', $logoFilename, SQLITE3_TEXT);
    $stmt->bindValue(':banner_filename', $bannerFilename, SQLITE3_TEXT);
    $stmt->bindValue(':gallery_images', json_encode($gallery, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), SQLITE3_TEXT);
    $stmt->execute();
    $stmt->close();

    return [
        'submission_id' => (int)$db->lastInsertRowID(),
        'partner_name' => $name,
        'partner_slug' => $slug,
        'status' => 'pending',
    ];
}

/** @return array{submission_id:int,status:string,approved_partner_id:?int} */
function narrrfs_partner_intake_set_status(SQLite3 $db, int $submissionId, string $status, ?int $approvedPartnerId = null): array
{
    if ($submissionId < 1 || !in_array($status, ['pending', 'approved', 'archived'], true)) {
        throw new OwnerPartnerManagementException(400, 'invalid_submission_status');
    }
    narrrfs_partner_intake_ensure_schema($db);
    $stmt = $db->prepare('UPDATE tbl_partner_submissions SET status = :status, approved_partner_id = COALESCE(:pid, approved_partner_id), reviewed_at = CURRENT_TIMESTAMP WHERE submission_id = :id');
    $stmt->bindValue(':status', $status, SQLITE3_TEXT);
    $stmt->bindValue(':pid', $approvedPartnerId, $approvedPartnerId === null ? SQLITE3_NULL : SQLITE3_INTEGER);
    $stmt->bindValue(':id', $submissionId, SQLITE3_INTEGER);
    $stmt->execute();
    $stmt->close();
    if ($db->changes() < 1) {
        throw new OwnerPartnerManagementException(404, 'submission_not_found');
    }
    return ['submission_id' => $submissionId, 'status' => $status, 'approved_partner_id' => $approvedPartnerId];
}
