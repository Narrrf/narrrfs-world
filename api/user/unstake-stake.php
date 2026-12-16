<?php
// 🧊 Unstake Stake API - Process early unstake with 15% penalty
// CORS handled by .htaccess - no duplicate headers here

// Enable error reporting for debugging (disable in production)
$isLocalhost = strpos($_SERVER['HTTP_HOST'] ?? '', 'localhost') !== false ||
               strpos($_SERVER['HTTP_HOST'] ?? '', '127.0.0.1') !== false;

if ($isLocalhost) {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
}

// Set JSON response header (must be before any output)
header('Content-Type: application/json');

// Handle preflight requests (OPTIONS)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/staking-contract-helpers.php';

function json_response($payload, $code = 200) {
    http_response_code($code);
    echo json_encode($payload);
    exit;
}

// Get user from session
session_start();

$LOCAL_TEST_DISCORD_ID = '328601656659017732'; // Narrrf's Discord ID for local testing
$session_user_id = $_SESSION['discord_id'] ?? '';

// Read JSON body once
$rawInput = file_get_contents('php://input');
$json_input = json_decode($rawInput, true);
if (!is_array($json_input)) {
    $json_input = [];
}

// Check if user_id is provided in POST/GET (for localhost testing only)
$request_user_id = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $request_user_id = $_POST['user_id'] ?? ($json_input['user_id'] ?? '');
} else {
    $request_user_id = $_GET['user_id'] ?? '';
}

// SECURITY FIX: Always use session user_id in production
// Only allow request user_id override for localhost testing
if ($isLocalhost && $request_user_id) {
    // Local development: Allow override for testing
    $user_id = $request_user_id;
    error_log("🧊 Unstake Stake: Using request user_id for localhost testing: {$user_id}");
} else {
    // Production: Always use session, verify request matches session
    $user_id = $session_user_id;

    // If request user_id provided, verify it matches session (security check)
    if ($request_user_id && $request_user_id !== $session_user_id) {
        error_log("🚨 SECURITY: Unstake Stake - user_id mismatch. Session: {$session_user_id}, Request: {$request_user_id}");
        json_response([
            'success' => false,
            'error' => 'Unauthorized: user_id mismatch'
        ], 403);
    }
}

// Local development fallback: Use Narrrf's ID on localhost if no user_id
if (!$user_id && $isLocalhost) {
    $user_id = $LOCAL_TEST_DISCORD_ID;
    error_log("🧊 Unstake Stake: Using local test user (Narrrf) for localhost");
}

if (!$user_id) {
    json_response([
        'success' => false,
        'error' => 'Not logged in'
    ], 401);
}

// Get request data
$data = !empty($_POST) ? $_POST : $json_input;

$stake_id = isset($data['stake_id']) ? (int)$data['stake_id'] : 0;
$unstake_reason = $data['reason'] ?? '';

if (!$stake_id) {
    json_response([
        'success' => false,
        'error' => 'Stake ID is required'
    ], 400);
}

try {
    $pdo = getDatabaseConnection();
} catch (Exception $e) {
    json_response([
        'success' => false,
        'error' => 'Database connection failed',
        'details' => $e->getMessage()
    ], 500);
}

// Get current season
$seasonStmt = $pdo->prepare("SELECT season_name FROM tbl_seasons WHERE is_active = 1 LIMIT 1");
$seasonStmt->execute();
$seasonRow = $seasonStmt->fetch(PDO::FETCH_ASSOC);
$currentSeason = $seasonRow['season_name'] ?? 'Season 6';

// Verify stake exists and belongs to user
$stakeStmt = $pdo->prepare("
    SELECT * FROM tbl_dspoinc_stakes 
    WHERE id = ? AND user_id = ?
");
$stakeStmt->execute([$stake_id, $user_id]);
$stake = $stakeStmt->fetch(PDO::FETCH_ASSOC);

if (!$stake) {
    json_response([
        'success' => false,
        'error' => 'Stake not found or does not belong to you'
    ], 404);
}

// Verify stake is active
if ($stake['status'] !== 'active') {
    json_response([
        'success' => false,
        'error' => 'Stake is not active. Only active stakes can be unstaked.',
        'current_status' => $stake['status']
    ], 400);
}

$genesisExitData = null;

/**
 * Season 13 V2 unstake exit record.
 *
 * Plain language for DEVS:
 * Early unstake already has its own DSPOINC penalty system.
 * For future V2 stakes, we also record the user's Genesis holder tier at exit
 * so support/devs can see whether the Genesis boost terms were still valid.
 */
if (staking_is_v2_stake($stake)) {
    $currentGenesisCount = staking_count_verified_genesis_for_user($pdo, $user_id);
    $currentGenesisTier = staking_get_genesis_tier($currentGenesisCount);
    $finalRewardData = staking_calculate_v2_final_reward($stake, $currentGenesisTier);

    $genesisExitData = [
        'genesis_count_at_exit' => $currentGenesisCount,
        'genesis_tier_at_exit' => $currentGenesisTier['key'],
        'genesis_multiplier_at_exit' => $currentGenesisTier['multiplier'],
        'genesis_terms_status' => $finalRewardData['terms_status'],
        'genesis_terms_penalty_amount' => $finalRewardData['genesis_terms_penalty_amount'],
        'final_reward_amount' => 0,
    ];
}

// Calculate penalty (15% of original amount)
$original_amount = (int)$stake['amount'];
$penalty_amount = (int)floor($original_amount * 0.15); // 15% penalty, rounded down
$returned_amount = $original_amount - $penalty_amount; // 85% returned

// Begin immediate write transaction
$transactionOpen = false;
try {
    $pdo->exec('BEGIN IMMEDIATE');
    $transactionOpen = true;

    $now = date('Y-m-d H:i:s');

    // Update stake status to cancelled.
// Phase A safety:
// Legacy stakes keep the old unstake update shape.
// Future V2 stakes additionally store the Genesis holder-tier exit record.
if ($genesisExitData !== null) {
    $updateStmt = $pdo->prepare("
        UPDATE tbl_dspoinc_stakes 
        SET status = 'cancelled',
            cancelled_at = ?,
            penalty_amount = ?,
            returned_amount = ?,
            unstake_reason = ?,
            genesis_count_at_exit = ?,
            genesis_tier_at_exit = ?,
            genesis_multiplier_at_exit = ?,
            genesis_terms_status = ?,
            genesis_terms_penalty_amount = ?,
            final_reward_amount = ?,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = ?
          AND user_id = ?
          AND status = 'active'
    ");
    $updateStmt->execute([
        $now,
        $penalty_amount,
        $returned_amount,
        $unstake_reason,
        $genesisExitData['genesis_count_at_exit'],
        $genesisExitData['genesis_tier_at_exit'],
        $genesisExitData['genesis_multiplier_at_exit'],
        $genesisExitData['genesis_terms_status'],
        $genesisExitData['genesis_terms_penalty_amount'],
        $genesisExitData['final_reward_amount'],
        $stake_id,
        $user_id
    ]);
} else {
    $updateStmt = $pdo->prepare("
        UPDATE tbl_dspoinc_stakes 
        SET status = 'cancelled',
            cancelled_at = ?,
            penalty_amount = ?,
            returned_amount = ?,
            unstake_reason = ?,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = ?
          AND user_id = ?
          AND status = 'active'
    ");
    $updateStmt->execute([
        $now,
        $penalty_amount,
        $returned_amount,
        $unstake_reason,
        $stake_id,
        $user_id
    ]);
}

if ($updateStmt->rowCount() !== 1) {
    $pdo->exec('ROLLBACK');
    $transactionOpen = false;
    json_response([
        'success' => false,
        'error' => 'Stake is no longer active or was already unstaked'
    ], 409);
}

    // CRITICAL: Add -penalty_amount to tbl_user_scores (NOT +returned_amount)
    // When staking, create-stake does NOT deduct from tbl_user_scores - the freeze is tracked
    // in tbl_dspoinc_stakes only. So the user's total_balance already includes the 1M.
    // When early unfreezing, we must apply the PENALTY (-150K) not add the return (+850K).
    // Adding +850K would double-credit: user would get 850K + the 1M they never lost = 1.85M.
    // Correct: add -penalty_amount so balance decreases by 150K (they lose the penalty).
    $scoreStmt = $pdo->prepare("
        INSERT INTO tbl_user_scores (user_id, score, game, source, season)
        VALUES (:user_id, :score, :game, :source, :season)
    ");
    $scoreStmt->execute([
        ':user_id' => $user_id,
        ':score' => -$penalty_amount, // Apply penalty (balance decreases by 150K)
        ':game' => 'staking',
        ':source' => 'unstake_penalty',
        ':season' => $currentSeason
    ]);

    // Create audit trail entry (amount = penalty for display consistency with balance change)
    $reason = sprintf(
        'Early unstake (15%% penalty): %d DSPOINC - %d penalty = %d returned (stake_id: %d)',
        $original_amount,
        $penalty_amount,
        $returned_amount,
        $stake_id
    );
    
    $adjustStmt = $pdo->prepare("
        INSERT INTO tbl_score_adjustments (user_id, admin_id, amount, action, reason, timestamp)
        VALUES (:user_id, :admin_id, :amount, :action, :reason, :timestamp)
    ");
    $adjustStmt->execute([
        ':user_id' => $user_id,
        ':admin_id' => 'system-staking',
        ':amount' => -$penalty_amount, // Negative = penalty (matches actual balance change)
        ':action' => 'remove',
        ':reason' => $reason,
        ':timestamp' => $now
    ]);

    // Get new balance
    $balanceStmt = $pdo->prepare("SELECT SUM(score) AS total_balance FROM tbl_user_scores WHERE user_id = ?");
    $balanceStmt->execute([$user_id]);
    $balanceRow = $balanceStmt->fetch(PDO::FETCH_ASSOC);
    $new_balance = (int)($balanceRow['total_balance'] ?? 0);

    $pdo->exec('COMMIT');
    $transactionOpen = false;

    json_response([
        'success' => true,
        'data' => [
            'stake_id' => $stake_id,
            'original_amount' => $original_amount,
            'penalty_amount' => $penalty_amount,
            'returned_amount' => $returned_amount,
            'status' => 'cancelled',
            'cancelled_at' => $now,
            'new_total_balance' => $new_balance
        ]
    ]);

} catch (Exception $e) {
    if ($transactionOpen) {
        try { $pdo->exec('ROLLBACK'); } catch (Throwable $ignore) {}
        $transactionOpen = false;
    }
    
    error_log("Error unstaking stake {$stake_id}: " . $e->getMessage());
    
    json_response([
        'success' => false,
        'error' => 'Failed to unstake stake',
        'details' => $isLocalhost ? $e->getMessage() : 'Internal server error'
    ], 500);
}

