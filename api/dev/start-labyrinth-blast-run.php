<?php
declare(strict_types=1);

// LABYRINTH BLAST RUN TOKEN ISSUER V1.
// Issues a single-use, session-bound server run token before gameplay begins so
// save-labyrinth-blast-score.php can verify run ownership and real elapsed time.

error_reporting(0);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
date_default_timezone_set('UTC');

const LABYRINTH_RUN_TOKEN_TTL_SECONDS = 86400;

function labyrinth_run_response(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload);
    exit;
}

function labyrinth_ensure_runs_table(PDO $db): void
{
    $stmt = $db->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = ? LIMIT 1");
    $stmt->execute(['tbl_labyrinth_blast_runs']);
    if (!$stmt->fetchColumn()) {
        throw new RuntimeException('Labyrinth run-token schema unavailable');
    }
}

function labyrinth_issue_run_token(PDO $db, string $discordId, string $character = 'nightfox', ?int $now = null): array
{
    $ts = $now ?? time();
    $token = bin2hex(random_bytes(24)); // 48-char hex token
    $expiresAt = $ts + LABYRINTH_RUN_TOKEN_TTL_SECONDS;

    labyrinth_ensure_runs_table($db);

    narrrfs_sqlite_begin_immediate($db);
    try {
        // Prune expired unused tokens for this user to keep table bounded
        $prune = $db->prepare('DELETE FROM tbl_labyrinth_blast_runs WHERE discord_id = ? AND expires_at < ?');
        $prune->execute([$discordId, $ts]);

        $ins = $db->prepare("
            INSERT INTO tbl_labyrinth_blast_runs (
                run_token, discord_id, character_id, started_at, expires_at
            ) VALUES (?, ?, ?, ?, ?)
        ");
        $ins->execute([$token, $discordId, $character, $ts, $expiresAt]);

        narrrfs_sqlite_commit($db);
    } catch (Throwable $e) {
        narrrfs_sqlite_rollback($db);
        throw $e;
    }

    return [
        'success' => true,
        'run_token' => $token,
        'started_at' => $ts,
        'expires_at' => $expiresAt,
    ];
}

function labyrinth_verify_run_token(PDO $db, string $discordId, string $runToken, int $rawScore, int $level, ?int $now = null, ?string $character = null): array
{
    $ts = $now ?? time();
    labyrinth_ensure_runs_table($db);
    $stmt = $db->prepare('SELECT run_token, discord_id, character_id, started_at, expires_at, used_at FROM tbl_labyrinth_blast_runs WHERE run_token = ? LIMIT 1');
    $stmt->execute([$runToken]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row || !hash_equals((string)$row['discord_id'], $discordId)) {
        return ['ok' => false, 'status' => 403, 'code' => 'invalid_run_token', 'error' => 'Labyrinth Blast run token is invalid or belongs to another session.'];
    }
    if ($character !== null && !hash_equals((string)($row['character_id'] ?? ''), $character)) {
        return ['ok' => false, 'status' => 403, 'code' => 'run_character_mismatch', 'error' => 'The character does not match the started run.'];
    }
    if ($row['used_at'] !== null) {
        return ['ok' => false, 'status' => 409, 'code' => 'run_token_already_used', 'error' => 'This Labyrinth Blast run token has already been used.'];
    }
    if ($ts > (int)$row['expires_at']) {
        return ['ok' => false, 'status' => 410, 'code' => 'run_token_expired', 'error' => 'This Labyrinth Blast run token has expired.'];
    }
    $elapsed = max(0, $ts - (int)$row['started_at']);
    $minSeconds = $rawScore >= 5000 ? 8 : 2;
    $maxPlausibleRaw = $level * 25000;
    if ($elapsed < $minSeconds || $rawScore > $maxPlausibleRaw) {
        return ['ok' => false, 'status' => 422, 'code' => 'implausible_run_timing', 'error' => 'Run timing or level progression could not be verified.'];
    }
    return ['ok' => true, 'now' => $ts, 'elapsed' => $elapsed];
}

function labyrinth_consume_run_token(PDO $db, string $discordId, string $runToken, int $rawScore, int $nowTs): bool
{
    $stmt = $db->prepare('UPDATE tbl_labyrinth_blast_runs SET used_at = ?, used_score = ? WHERE run_token = ? AND discord_id = ? AND used_at IS NULL');
    $stmt->execute([$nowTs, $rawScore, $runToken, $discordId]);
    return $stmt->rowCount() === 1;
}

if (realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, max-age=0');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        labyrinth_run_response(405, ['success' => false, 'code' => 'method_not_allowed', 'error' => 'Method not allowed.']);
    }

    $fetchSite = strtolower(trim((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '')));
    if ($fetchSite !== '' && !in_array($fetchSite, ['same-origin', 'same-site', 'none'], true)) {
        labyrinth_run_response(403, ['success' => false, 'code' => 'cross_site_rejected', 'error' => 'Cross-site request rejected.']);
    }

    require_once __DIR__ . '/../config/session.php';
    require_once __DIR__ . '/../config/database.php';

    $sessionDiscordId = trim((string)($_SESSION['discord_id'] ?? ''));
    if (!preg_match('/\A[0-9]{17,20}\z/', $sessionDiscordId)) {
        labyrinth_run_response(401, ['success' => false, 'code' => 'authentication_required', 'error' => 'Authentication is required.']);
    }

    $contentType = strtolower(trim(explode(';', (string)($_SERVER['CONTENT_TYPE'] ?? ''), 2)[0]));
    $origin = strtolower(rtrim(trim((string)($_SERVER['HTTP_ORIGIN'] ?? '')), '/'));
    if ($contentType !== 'application/json' || ($origin !== '' && !in_array($origin, ['https://narrrfs.world', 'http://localhost', 'http://127.0.0.1'], true))) {
        labyrinth_run_response(403, ['success' => false, 'code' => 'request_rejected', 'error' => 'Request rejected.']);
    }
    $rawBody = file_get_contents('php://input', false, null, 0, 8193);
    if (!is_string($rawBody) || $rawBody === '' || strlen($rawBody) > 8192) {
        labyrinth_run_response(400, ['success' => false, 'code' => 'invalid_request', 'error' => 'Invalid request.']);
    }
    $req = json_decode($rawBody, true);
    if (!is_array($req) || json_last_error() !== JSON_ERROR_NONE) {
        labyrinth_run_response(400, ['success' => false, 'code' => 'invalid_request', 'error' => 'Invalid request.']);
    }
    $character = is_array($req) ? strtolower(trim((string)($req['character'] ?? 'nightfox'))) : 'nightfox';
    if (!in_array($character, ['nightfox', 'bear', 'bull'], true)) {
        $character = 'nightfox';
    }

    $dbPath = __DIR__ . '/../../db/narrrf_world.sqlite';
    if (!is_file($dbPath) || !is_writable($dbPath)) {
        labyrinth_run_response(503, ['success' => false, 'code' => 'score_store_unavailable', 'error' => 'Score storage is unavailable.']);
    }

    try {
        $db = new PDO('sqlite:' . $dbPath, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 5,
        ]);
        $result = labyrinth_issue_run_token($db, $sessionDiscordId, $character);
        labyrinth_run_response(200, $result);
    } catch (Throwable $e) {
        error_log('start-labyrinth-blast-run error: ' . $e->getMessage());
        labyrinth_run_response(500, ['success' => false, 'code' => 'run_token_failed', 'error' => 'Could not start Labyrinth Blast run.']);
    }
}
