<?php
require_once __DIR__ . '/../../config/database.php';
/**
 * Local persistence helpers for an abandoned SPOINC_TO_DSPOINC claim.
 *
 * DEVS FOR DECADES:
 * Gensuki confirmation and SQLite persistence are separate systems. A retry
 * must record an already-confirmed external failure without issuing a second
 * confirmation. These helpers never settle, credit, debit, or otherwise
 * mutate an economy balance.
 */

const SPOINC_ABANDONED_CLAIM_BUSY_TIMEOUT_MS = 5000;
const SPOINC_ABANDONED_CLAIM_PENDING_STATUSES = [
    'pending', 'claim_pending', 'claim_payload_ready', 'created',
    'awaiting_signature', 'awaiting_user_signature', 'processing'
];
const SPOINC_ABANDONED_CLAIM_RECONCILABLE_FAILED_STATUS = 'failed';

/** Apply a bounded SQLite lock wait for this guarded recovery operation. */
function spoinc_abandoned_claim_set_busy_timeout(PDO $pdo, int $milliseconds = SPOINC_ABANDONED_CLAIM_BUSY_TIMEOUT_MS): void
{
    $milliseconds = max(1, min($milliseconds, 10000));
    $pdo->exec('PRAGMA busy_timeout = ' . $milliseconds);
}

/** Map only externally safe Gensuki states to this recovery flow. */
function spoinc_abandoned_claim_recovery_mode(string $gensukiStatus): string
{
    if (in_array($gensukiStatus, SPOINC_ABANDONED_CLAIM_PENDING_STATUSES, true)) {
        return 'confirm_failed';
    }
    if ($gensukiStatus === SPOINC_ABANDONED_CLAIM_RECONCILABLE_FAILED_STATUS) {
        return 'reconcile_failed';
    }
    return '';
}

/**
 * Record a proven no-broadcast failure under a guarded transaction.
 *
 * Returns false when another request changed the pending intent first. Throws
 * on database failure so callers preserve the pending state instead of
 * claiming a successful cleanup.
 */
function spoinc_abandoned_claim_close_local(
    PDO $pdo,
    int $intentId,
    string $userId,
    string $routeKey,
    string $errorMessage,
    string $safeResponse,
    int $busyTimeoutMs = SPOINC_ABANDONED_CLAIM_BUSY_TIMEOUT_MS
): bool {
    spoinc_abandoned_claim_set_busy_timeout($pdo, $busyTimeoutMs);
    narrrfs_sqlite_begin_immediate($pdo);

    try {
        $update = $pdo->prepare("UPDATE tbl_spoinc_bridge_intents
            SET status = 'failed',
                gensuki_status = 'abandoned_claim_failed_before_broadcast',
                narrrfs_status = 'abandoned_claim_failed_no_ledger_movement',
                failed_at = CURRENT_TIMESTAMP,
                error_message = :error,
                raw_response_json = :response,
                updated_at = CURRENT_TIMESTAMP
            WHERE intent_id = :intent_id
              AND discord_id = :discord_id
              AND route_key = :route_key
              AND status = 'claim_payload_ready'
              AND narrrfs_status = 'awaiting_user_signature'");
        $update->execute([
            ':error' => $errorMessage,
            ':response' => $safeResponse,
            ':intent_id' => $intentId,
            ':discord_id' => $userId,
            ':route_key' => $routeKey
        ]);
        if ($update->rowCount() !== 1) {
            narrrfs_sqlite_rollback($pdo);
            return false;
        }

        narrrfs_sqlite_commit($pdo);
        return true;
    } catch (Throwable $error) {
        if (narrrfs_sqlite_in_transaction($pdo)) {
            narrrfs_sqlite_rollback($pdo);
        }
        throw $error;
    }
}
