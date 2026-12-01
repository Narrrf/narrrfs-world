<?php
/** Disposable SQLite checks for abandoned SPOINC claim local reconciliation. */

require_once __DIR__ . '/api/partner/spoinc/abandoned-claim-recovery-helpers.php';

function recovery_expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$path = tempnam(sys_get_temp_dir(), 'narrrfs-spoinc-recovery-');
if ($path === false) {
    throw new RuntimeException('Unable to create disposable SQLite path.');
}

try {
    $pdo = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec("CREATE TABLE tbl_spoinc_bridge_intents (
        intent_id INTEGER PRIMARY KEY,
        discord_id TEXT NOT NULL,
        route_key TEXT NOT NULL,
        status TEXT NOT NULL,
        gensuki_status TEXT,
        narrrfs_status TEXT NOT NULL,
        failed_at TEXT,
        error_message TEXT,
        raw_response_json TEXT,
        updated_at TEXT
    )");
    $pdo->exec("CREATE TABLE protected_balance_probe (balance INTEGER NOT NULL)");
    $pdo->exec("INSERT INTO protected_balance_probe VALUES (77)");
    $pdo->prepare("INSERT INTO tbl_spoinc_bridge_intents (intent_id, discord_id, route_key, status, narrrfs_status) VALUES (?, ?, ?, 'claim_payload_ready', 'awaiting_user_signature')")
        ->execute([1, 'fixture-user', 'SPOINC_TO_DSPOINC']);

    recovery_expect(spoinc_abandoned_claim_recovery_mode('pending') === 'confirm_failed', 'Pending status must require one failed confirm.');
    recovery_expect(spoinc_abandoned_claim_recovery_mode('failed') === 'reconcile_failed', 'Existing failed status must reconcile without another confirm.');
    recovery_expect(spoinc_abandoned_claim_recovery_mode('complete') === '', 'Settled/external unknown status must be blocked.');

    recovery_expect(spoinc_abandoned_claim_close_local($pdo, 1, 'fixture-user', 'SPOINC_TO_DSPOINC', 'fixture no broadcast', '{"fixture":true}'), 'Guarded close should update exactly one pending intent.');
    $row = $pdo->query('SELECT status, gensuki_status, narrrfs_status, failed_at, raw_response_json FROM tbl_spoinc_bridge_intents WHERE intent_id = 1')->fetch(PDO::FETCH_ASSOC);
    recovery_expect($row['status'] === 'failed', 'Close must mark the intent failed.');
    recovery_expect($row['gensuki_status'] === 'abandoned_claim_failed_before_broadcast', 'Close must retain no-broadcast external status.');
    recovery_expect($row['narrrfs_status'] === 'abandoned_claim_failed_no_ledger_movement', 'Close must retain no-ledger local status.');
    recovery_expect($row['failed_at'] !== null, 'Close must timestamp failure.');
    recovery_expect((int)$pdo->query('SELECT balance FROM protected_balance_probe')->fetchColumn() === 77, 'Close must not mutate balance data.');
    recovery_expect(!spoinc_abandoned_claim_close_local($pdo, 1, 'fixture-user', 'SPOINC_TO_DSPOINC', 'replay', '{}'), 'Replay after close must not update again.');

    $pdo->prepare("INSERT INTO tbl_spoinc_bridge_intents (intent_id, discord_id, route_key, status, narrrfs_status) VALUES (?, ?, ?, 'claim_payload_ready', 'awaiting_user_signature')")
        ->execute([2, 'fixture-user', 'SPOINC_TO_DSPOINC']);
    $locker = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $locker->exec('BEGIN EXCLUSIVE');
    $lockRaised = false;
    try {
        spoinc_abandoned_claim_close_local($pdo, 2, 'fixture-user', 'SPOINC_TO_DSPOINC', 'locked', '{}', 25);
    } catch (PDOException $error) {
        $lockRaised = str_contains(strtolower($error->getMessage()), 'locked');
    } finally {
        $locker->exec('ROLLBACK');
    }
    recovery_expect($lockRaised, 'Lock contention must fail closed without a partial update.');
    recovery_expect((string)$pdo->query('SELECT status FROM tbl_spoinc_bridge_intents WHERE intent_id = 2')->fetchColumn() === 'claim_payload_ready', 'Lock contention must preserve pending status.');
    recovery_expect(spoinc_abandoned_claim_close_local($pdo, 2, 'fixture-user', 'SPOINC_TO_DSPOINC', 'retry after lock', '{}'), 'Retry after released lock must close safely.');
    recovery_expect((int)$pdo->query('SELECT balance FROM protected_balance_probe')->fetchColumn() === 77, 'Lock/retry must not mutate balance data.');

    echo "PASS: abandoned SPOINC claim local reconciliation, replay guard, and lock rollback\n";
} finally {
    if (isset($pdo)) {
        $pdo = null;
    }
    if (isset($locker)) {
        $locker = null;
    }
    @unlink($path);
}
