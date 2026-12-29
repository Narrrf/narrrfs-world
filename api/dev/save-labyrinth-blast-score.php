<?php
declare(strict_types=1);

// LABYRINTH BLAST SECURITY RECOVERY V1.
//
// DEVS FOR DECADES:
// The browser reports bounded gameplay facts only.
// Identity, display name, role multiplier, final DSPOINC reward, and season
// are resolved by the server.
//
// Successful rewarded run:
//   tbl_tetris_scores      = seasonal leaderboard
//   tbl_user_scores        = DSPOINC ledger
//   tbl_score_adjustments  = Profile/audit history
//
// All three writes are one SQLite transaction.
//
// Important limitation:
// Raw gameplay score still originates in the browser. Authentication,
// server-side role resolution, reward calculation, and replay protection make
// the economy substantially safer, but do not constitute server-proven gameplay.

error_reporting(0);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

date_default_timezone_set('UTC');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

const LABYRINTH_GAME_KEY = 'labyrinth_blast';
const LABYRINTH_GAME_SOURCE = 'game_reward';
const LABYRINTH_GAME_NAME = 'Labyrinth Blast';

const LABYRINTH_CONVERSION_RATE = 10;
const LABYRINTH_MAX_DSP_REWARD = 10000;
const LABYRINTH_MAX_RAW_SCORE = 1000000;
const LABYRINTH_MAX_LEVEL = 250;
const LABYRINTH_MAX_DURATION_SECONDS = 86400;
const LABYRINTH_MAX_REQUEST_BYTES = 8192;
const LABYRINTH_REPLAY_WINDOW_SECONDS = 30;


/**
 * End one request with a non-sensitive JSON response.
 */
function labyrinth_response(
    int $status,
    array $payload
): never {
    http_response_code($status);
    echo json_encode($payload);
    exit;
}


/**
 * Normalize Discord role presentation so emoji and non-emoji variants use
 * the same server-owned reward rule.
 */
function labyrinth_normalize_role_name(
    string $roleName
): string {
    $normalized = preg_replace(
        '/[\x{1F300}-\x{1FAFF}]/u',
        '',
        $roleName
    );

    return trim(
        is_string($normalized)
            ? $normalized
            : $roleName
    );
}


/**
 * Resolve the strongest approved Labyrinth Blast multiplier from roles stored
 * in tbl_user_roles. Browser multiplier values are never used.
 */
function labyrinth_role_bonus(array $roles): array
{
    $multipliers = [
        'VIP Holder' => 2.0,
        'Holder' => 1.5,
        'Champion' => 1.4,
        'Season Tester' => 1.3,
        'WL' => 1.3,
        'Early Bird' => 1.2,
        'Cheese Hunter' => 1.1,
    ];

    $bestRole = null;
    $bestMultiplier = 1.0;

    foreach ($roles as $storedRole) {
        $roleName = trim(
            (string)$storedRole
        );

        foreach ([
            $roleName,
            labyrinth_normalize_role_name($roleName)
        ] as $candidate) {
            if (!isset($multipliers[$candidate])) {
                continue;
            }

            $candidateMultiplier =
                (float)$multipliers[$candidate];

            if ($candidateMultiplier > $bestMultiplier) {
                $bestMultiplier = $candidateMultiplier;
                $bestRole = $roleName;
            }
        }
    }

    return [
        'role' => $bestRole,
        'multiplier' => $bestMultiplier,
    ];
}


/**
 * Preserve the existing Labyrinth Blast economy formula:
 *
 * floor(raw score × server role multiplier / 10)
 *
 * Reward is capped by LABYRINTH_MAX_DSP_REWARD for an accepted positive run.
 */
function labyrinth_calculate_reward(
    int $rawScore,
    float $roleMultiplier
): int {
    if ($rawScore <= 0) {
        return 0;
    }

    $safeMultiplier = max(
        1.0,
        min(2.0, $roleMultiplier)
    );

    $reward = (int)floor(
        ($rawScore * $safeMultiplier)
        / LABYRINTH_CONVERSION_RATE
    );

    if ($reward < 1) {
        return 1;
    }

    return min(
        $reward,
        LABYRINTH_MAX_DSP_REWARD
    );
}


$requestMethod = strtoupper(
    (string)($_SERVER['REQUEST_METHOD'] ?? '')
);

if ($requestMethod !== 'POST') {
    header('Allow: POST');

    labyrinth_response(405, [
        'success' => false,
        'code' => 'method_not_allowed',
        'error' => 'POST is required.',
    ]);
}


$contentType = strtolower(trim(
    explode(
        ';',
        (string)($_SERVER['CONTENT_TYPE'] ?? ''),
        2
    )[0]
));

if ($contentType !== 'application/json') {
    labyrinth_response(415, [
        'success' => false,
        'code' => 'unsupported_media_type',
        'error' => 'application/json is required.',
    ]);
}


$origin = strtolower(rtrim(
    trim((string)($_SERVER['HTTP_ORIGIN'] ?? '')),
    '/'
));

if (
    $origin !== '' &&
    !in_array($origin, [
        'https://narrrfs.world',
        'http://localhost',
        'http://127.0.0.1',
    ], true)
) {
    labyrinth_response(403, [
        'success' => false,
        'code' => 'origin_rejected',
        'error' => 'Request origin is not allowed.',
    ]);
}


$fetchSite = strtolower(trim(
    (string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '')
));

if (
    $fetchSite !== '' &&
    !in_array(
        $fetchSite,
        ['same-origin', 'same-site', 'none'],
        true
    )
) {
    labyrinth_response(403, [
        'success' => false,
        'code' => 'cross_site_rejected',
        'error' => 'Cross-site score submission is not allowed.',
    ]);
}


/*
 * Shared session bootstrap is the only authentication path.
 * There is deliberately no Host-based localhost authentication fallback.
 */
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/start-labyrinth-blast-run.php';

$sessionDiscordId = trim(
    (string)($_SESSION['discord_id'] ?? '')
);

if (
    !preg_match(
        '/\A[0-9]{17,20}\z/',
        $sessionDiscordId
    )
) {
    labyrinth_response(401, [
        'success' => false,
        'code' => 'authentication_required',
        'error' => 'Authentication is required.',
    ]);
}


$rawBody = file_get_contents('php://input');

if (
    !is_string($rawBody) ||
    $rawBody === '' ||
    strlen($rawBody) > LABYRINTH_MAX_REQUEST_BYTES
) {
    labyrinth_response(400, [
        'success' => false,
        'code' => 'invalid_request_body',
        'error' => 'A bounded JSON object is required.',
    ]);
}


$request = json_decode(
    $rawBody,
    true
);

if (
    !is_array($request) ||
    json_last_error() !== JSON_ERROR_NONE
) {
    labyrinth_response(400, [
        'success' => false,
        'code' => 'invalid_json',
        'error' => 'A valid JSON object is required.',
    ]);
}


/*
 * Existing clients may send discord_id, user_id, or both.
 * Every submitted identity must agree with the authenticated PHP session.
 */
$requestDiscordId = trim(
    (string)($request['discord_id'] ?? '')
);

$requestUserId = trim(
    (string)($request['user_id'] ?? '')
);

if (
    $requestDiscordId === '' &&
    $requestUserId === ''
) {
    labyrinth_response(400, [
        'success' => false,
        'code' => 'missing_request_identity',
        'error' => 'A request identity is required.',
    ]);
}

foreach ([
    'discord_id' => $requestDiscordId,
    'user_id' => $requestUserId,
] as $identityField => $identityValue) {
    if ($identityValue === '') {
        continue;
    }

    if (
        !preg_match(
            '/\A[0-9]{17,20}\z/',
            $identityValue
        )
    ) {
        labyrinth_response(400, [
            'success' => false,
            'code' => 'invalid_request_identity',
            'error' =>
                $identityField .
                ' is not a valid Discord identity.',
        ]);
    }

    if (
        !hash_equals(
            $sessionDiscordId,
            $identityValue
        )
    ) {
        labyrinth_response(403, [
            'success' => false,
            'code' => 'identity_mismatch',
            'error' =>
                'The request identity does not match the authenticated session.',
        ]);
    }
}


$requestGame = strtolower(trim(
    (string)($request['game'] ?? LABYRINTH_GAME_KEY)
));

if ($requestGame !== LABYRINTH_GAME_KEY) {
    labyrinth_response(400, [
        'success' => false,
        'code' => 'invalid_game',
        'error' => 'Invalid Labyrinth Blast game key.',
    ]);
}


/*
 * Raw gameplay facts remain client-originated but are tightly bounded.
 */
$submittedRawScore =
    $request['score']
    ?? $request['raw_score']
    ?? null;

if (
    (!is_int($submittedRawScore) &&
        !is_float($submittedRawScore)) ||
    !is_finite((float)$submittedRawScore)
) {
    labyrinth_response(400, [
        'success' => false,
        'code' => 'invalid_raw_score',
        'error' => 'Raw score must be a JSON number.',
    ]);
}

$rawScore = (int)floor(
    (float)$submittedRawScore
);

if (
    $rawScore <= 0 ||
    $rawScore > LABYRINTH_MAX_RAW_SCORE
) {
    labyrinth_response(400, [
        'success' => false,
        'code' => 'raw_score_out_of_range',
        'error' => 'Raw score is outside the accepted range.',
    ]);
}


$levelValue = $request['level'] ?? 1;

if (
    !is_int($levelValue) &&
    !is_float($levelValue)
) {
    labyrinth_response(400, [
        'success' => false,
        'code' => 'invalid_level',
        'error' => 'Level is invalid.',
    ]);
}

$level = (int)floor(
    (float)$levelValue
);

if (
    $level < 1 ||
    $level > LABYRINTH_MAX_LEVEL
) {
    labyrinth_response(400, [
        'success' => false,
        'code' => 'invalid_level',
        'error' => 'Level is outside the accepted range.',
    ]);
}


$durationValue =
    $request['duration_seconds']
    ?? $request['time']
    ?? 0;

if (
    !is_int($durationValue) &&
    !is_float($durationValue)
) {
    labyrinth_response(400, [
        'success' => false,
        'code' => 'invalid_duration',
        'error' => 'Duration is invalid.',
    ]);
}

$durationSeconds = (int)floor(
    (float)$durationValue
);

if (
    $durationSeconds < 0 ||
    $durationSeconds >
        LABYRINTH_MAX_DURATION_SECONDS
) {
    labyrinth_response(400, [
        'success' => false,
        'code' => 'invalid_duration',
        'error' => 'Duration is outside the accepted range.',
    ]);
}


$status = strtolower(trim(
    (string)($request['status'] ?? '')
));

if (
    !in_array(
        $status,
        ['won', 'lost'],
        true
    )
) {
    labyrinth_response(400, [
        'success' => false,
        'code' => 'invalid_status',
        'error' => 'Run status is invalid.',
    ]);
}


$character = strtolower(trim(
    (string)($request['character'] ?? '')
));

if (
    !in_array(
        $character,
        ['nightfox', 'bear', 'bull'],
        true
    )
) {
    labyrinth_response(400, [
        'success' => false,
        'code' => 'invalid_character',
        'error' => 'Character is invalid.',
    ]);
}

$runToken = strtolower(trim(
    (string)($request['run_token'] ?? '')
));

if (!preg_match('/\A[a-f0-9]{48}\z/', $runToken)) {
    labyrinth_response(400, [
        'success' => false,
        'code' => 'missing_run_token',
        'error' => 'A valid Labyrinth Blast run token is required.',
    ]);
}


$dbPath = __DIR__
    . '/../../db/narrrf_world.sqlite';

if (
    !is_file($dbPath) ||
    !is_writable($dbPath)
) {
    labyrinth_response(503, [
        'success' => false,
        'code' => 'score_store_unavailable',
        'error' => 'Score storage is unavailable.',
    ]);
}


try {
    $db = new PDO(
        'sqlite:' . $dbPath,
        null,
        null,
        [
            PDO::ATTR_ERRMODE =>
                PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE =>
                PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 5,
        ]
    );

    // Serialize the run-token verification, season, roles, duplicate check and reward writes together.
    narrrfs_sqlite_begin_immediate($db);

    $nowTs = time();
    $tokenCheck = labyrinth_verify_run_token($db, $sessionDiscordId, $runToken, $rawScore, $level, $nowTs, $character);
    if (($tokenCheck['ok'] ?? false) !== true) {
        narrrfs_sqlite_rollback($db);
        labyrinth_response((int)($tokenCheck['status'] ?? 403), [
            'success' => false,
            'code' => (string)($tokenCheck['code'] ?? 'invalid_run_token'),
            'error' => (string)($tokenCheck['error'] ?? 'Run token verification failed.'),
        ]);
    }


    /*
     * Require exactly one active season.
     * No stale historical fallback is permitted on an economy route.
     */
    $seasonStmt = $db->query(
        'SELECT season_name
         FROM tbl_seasons
         WHERE is_active = 1
         ORDER BY start_date DESC
         LIMIT 2'
    );

    $activeSeasons = $seasonStmt->fetchAll(
        PDO::FETCH_COLUMN
    );

    if (
        count($activeSeasons) !== 1 ||
        trim((string)$activeSeasons[0]) === ''
    ) {
        labyrinth_response(503, [
            'success' => false,
            'code' => 'active_season_unavailable',
            'error' => 'Active season state is unavailable.',
        ]);
    }

    $season = trim(
        (string)$activeSeasons[0]
    );


    /*
     * Resolve display identity from server-owned tbl_users.
     * Browser discord_name is ignored.
     */
    $nameStmt = $db->prepare(
        'SELECT username
         FROM tbl_users
         WHERE discord_id = ?
         LIMIT 1'
    );

    $nameStmt->execute([
        $sessionDiscordId
    ]);

    $discordName = trim(
        (string)$nameStmt->fetchColumn()
    );

    if ($discordName === '') {
        $discordName = $sessionDiscordId;
    }


    /*
     * Resolve role multiplier from server-owned Discord roles.
     */
    $roleStmt = $db->prepare(
        'SELECT role_name
         FROM tbl_user_roles
         WHERE user_id = ?'
    );

    $roleStmt->execute([
        $sessionDiscordId
    ]);

    $storedRoles = $roleStmt->fetchAll(
        PDO::FETCH_COLUMN
    );

    $roleBonus = labyrinth_role_bonus(
        is_array($storedRoles)
            ? $storedRoles
            : []
    );

    $roleMultiplier = (float)(
        $roleBonus['multiplier']
        ?? 1.0
    );

    $reward = labyrinth_calculate_reward(
        $rawScore,
        $roleMultiplier
    );

    if ($reward <= 0) {
        labyrinth_response(400, [
            'success' => false,
            'code' => 'reward_below_minimum',
            'error' => 'Run does not produce a positive DSPOINC reward.',
        ]);
    }




    /*
     * Atomically consume the single-use run token before writing any reward.
     */
    if (!labyrinth_consume_run_token($db, $sessionDiscordId, $runToken, $rawScore, $nowTs)) {
        narrrfs_sqlite_rollback($db);
        labyrinth_response(409, [
            'success' => false,
            'code' => 'run_token_already_used',
            'error' => 'This Labyrinth Blast run token has already been used.',
        ]);
    }

    /*
     * Prevent an immediate exact replay from issuing a second reward.
     *
     * Historical tbl_tetris_scores stores the DSPOINC reward in score.
     */
    $duplicateStmt = $db->prepare(
        "SELECT id
         FROM tbl_tetris_scores
         WHERE discord_id = ?
           AND game = ?
           AND season = ?
           AND score = ?
           AND timestamp >= datetime(
               'now',
               '-30 seconds'
           )
         ORDER BY id DESC
         LIMIT 1"
    );

    $duplicateStmt->execute([
        $sessionDiscordId,
        LABYRINTH_GAME_KEY,
        $season,
        $reward,
    ]);

    $existingScoreId =
        $duplicateStmt->fetchColumn();


    if ($existingScoreId !== false) {
        /*
         * A duplicate is accepted only if the matching V1 audit exists.
         * Missing audit means state is ambiguous, so fail closed and do not
         * issue another DSPOINC reward.
         */
        $reasonMarker =
            '(score_id: ' .
            (int)$existingScoreId .
            ')';

        $auditStmt = $db->prepare(
            "SELECT id
             FROM tbl_score_adjustments
             WHERE user_id = ?
               AND admin_id = 'system'
               AND amount = ?
               AND action = 'add'
               AND reason LIKE ?
             ORDER BY id DESC
             LIMIT 1"
        );

        $auditStmt->execute([
            $sessionDiscordId,
            $reward,
            '%' . $reasonMarker,
        ]);

        $existingAuditId =
            $auditStmt->fetchColumn();

        narrrfs_sqlite_commit($db);

        if ($existingAuditId === false) {
            labyrinth_response(409, [
                'success' => false,
                'code' =>
                    'duplicate_reward_state_unverified',
                'error' =>
                    'A matching leaderboard result exists without a verified reward audit. No additional reward was credited.',
                'score_id' =>
                    (int)$existingScoreId,
            ]);
        }

        labyrinth_response(200, [
            'success' => true,
            'duplicate' => true,
            'score_id' =>
                (int)$existingScoreId,
            'game' =>
                LABYRINTH_GAME_KEY,
            'season' => $season,
            'user_id' =>
                $sessionDiscordId,
            'discord_name' =>
                $discordName,
            'raw_score' => $rawScore,
            'dspoinc_score' =>
                $reward,
            'role_multiplier' =>
                $roleMultiplier,
            'role_bonus_role' =>
                $roleBonus['role'],
            'level' => $level,
            'status' => $status,
            'character' => $character,
            'duration_seconds' =>
                $durationSeconds,
        ]);
    }


    /*
     * All three persistence writes are atomic.
     */
    $leaderboardStmt = $db->prepare(
        'INSERT INTO tbl_tetris_scores
         (
             wallet,
             score,
             discord_id,
             discord_name,
             game,
             season
         )
         VALUES (?, ?, ?, ?, ?, ?)'
    );

    $leaderboardStmt->execute([
        $sessionDiscordId,
        $reward,
        $sessionDiscordId,
        $discordName,
        LABYRINTH_GAME_KEY,
        $season,
    ]);

    $scoreId = (int)$db->lastInsertId();


    $ledgerStmt = $db->prepare(
        'INSERT INTO tbl_user_scores
         (
             user_id,
             game,
             score,
             source,
             season
         )
         VALUES (?, ?, ?, ?, ?)'
    );

    $ledgerStmt->execute([
        $sessionDiscordId,
        LABYRINTH_GAME_KEY,
        $reward,
        LABYRINTH_GAME_SOURCE,
        $season,
    ]);


    $rewardReason =
        LABYRINTH_GAME_NAME .
        ' game reward: ' .
        $reward .
        ' DSPOINC from raw score ' .
        $rawScore .
        ' at server role multiplier ' .
        number_format(
            $roleMultiplier,
            1,
            '.',
            ''
        ) .
        'x (score_id: ' .
        $scoreId .
        ')';


    $adjustmentStmt = $db->prepare(
        'INSERT INTO tbl_score_adjustments
         (
             user_id,
             admin_id,
             amount,
             action,
             reason
         )
         VALUES (?, ?, ?, ?, ?)'
    );

    $adjustmentStmt->execute([
        $sessionDiscordId,
        'system',
        $reward,
        'add',
        $rewardReason,
    ]);


    narrrfs_sqlite_commit($db);


    labyrinth_response(200, [
        'success' => true,
        'duplicate' => false,
        'message' =>
            'Labyrinth Blast score and DSPOINC reward saved.',
        'score_id' => $scoreId,
        'game' =>
            LABYRINTH_GAME_KEY,
        'season' => $season,
        'user_id' =>
            $sessionDiscordId,
        'discord_name' =>
            $discordName,
        'raw_score' => $rawScore,
        'dspoinc_score' =>
            $reward,
        'role_multiplier' =>
            $roleMultiplier,
        'role_bonus_role' =>
            $roleBonus['role'],
        'level' => $level,
        'status' => $status,
        'character' => $character,
        'duration_seconds' =>
            $durationSeconds,
    ]);

} catch (Throwable $error) {
    if (
        isset($db) &&
        $db instanceof PDO &&
        narrrfs_sqlite_in_transaction($db)
    ) {
        narrrfs_sqlite_rollback($db);
    }

    error_log(
        'Labyrinth Blast secure score save failed: ' .
        $error->getMessage()
    );

    labyrinth_response(500, [
        'success' => false,
        'code' => 'score_save_failed',
        'error' =>
            'Labyrinth Blast score saving failed.',
    ]);
}
