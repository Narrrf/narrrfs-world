<?php
declare(strict_types=1);

// Persisted disposable fixture for Labyrinth Blast Run Token + Elapsed Time Guard (Option 1)
// Verifies:
// 1. start-labyrinth-blast-run.php issues a 48-char hex token in tbl_labyrinth_blast_runs.
// 2. save-labyrinth-blast-score.php rejects missing/invalid/expired/replayed tokens and implausible timing.
// 3. Atomic single-use consumption (used_at IS NULL) succeeds once and blocks concurrent/replay reuse.

require_once __DIR__ . '/api/config/database.php';
require_once __DIR__ . '/api/dev/start-labyrinth-blast-run.php';

$saveSource = file_get_contents(__DIR__ . '/api/dev/save-labyrinth-blast-score.php');
$runSource = file_get_contents(__DIR__ . '/api/dev/start-labyrinth-blast-run.php');
if (!is_string($saveSource) || !is_string($runSource)) {
    throw new RuntimeException('Failed to read Labyrinth Blast PHP files');
}
foreach (['missing_run_token', 'labyrinth_verify_run_token', 'labyrinth_consume_run_token'] as $needle) {
    if (!str_contains($saveSource, $needle)) {
        throw new RuntimeException("Missing '{$needle}' in save-labyrinth-blast-score.php");
    }
}
foreach (['invalid_run_token', 'run_token_already_used', 'run_token_expired', 'implausible_run_timing', 'used_at IS NULL'] as $needle) {
    if (!str_contains($runSource, $needle)) {
        throw new RuntimeException("Missing '{$needle}' in start-labyrinth-blast-run.php");
    }
}

$tmpDb = tempnam(sys_get_temp_dir(), 'narrrfs_lb_tok_') . '.sqlite';
try {
    $pdo = new PDO('sqlite:' . $tmpDb);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $schemaMissing = false;
    try { labyrinth_issue_run_token($pdo, '328601656659017732', 'nightfox', 1700000000); } catch (RuntimeException $e) { $schemaMissing = true; }
    if (!$schemaMissing || (int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='tbl_labyrinth_blast_runs'")->fetchColumn() !== 0) throw new RuntimeException('Missing schema did not fail closed');

    $migration = file_get_contents(__DIR__ . '/db/migrations/20261228_labyrinth_blast_runs_v1.sql');
    if (!is_string($migration)) throw new RuntimeException('Run-token migration missing');
    $pdo->exec($migration);

    $issued = labyrinth_issue_run_token($pdo, '328601656659017732', 'nightfox', 1700000000);
    $token = (string)($issued['run_token'] ?? '');
    if (!preg_match('/\A[a-f0-9]{48}\z/', $token)) {
        throw new RuntimeException('Issued token is not 48-char hex');
    }

    // Exercise the real validation function; a token only proves timing and identity, not gameplay.
    $ok = labyrinth_verify_run_token($pdo, '328601656659017732', $token, 12000, 1, 1700000010);
    if (($ok['ok'] ?? false) !== true) throw new RuntimeException('Expected valid run token');
    $wrong = labyrinth_verify_run_token($pdo, '123456789012345678', $token, 12000, 1, 1700000010);
    if (($wrong['code'] ?? '') !== 'invalid_run_token') throw new RuntimeException('Wrong-account token accepted');
    $early = labyrinth_verify_run_token($pdo, '328601656659017732', $token, 12000, 1, 1700000001);
    if (($early['code'] ?? '') !== 'implausible_run_timing') throw new RuntimeException('Early token accepted');
    $expired = labyrinth_verify_run_token($pdo, '328601656659017732', $token, 12000, 1, 1700086401);
    if (($expired['code'] ?? '') !== 'run_token_expired') throw new RuntimeException('Expired token accepted');

    $character = labyrinth_verify_run_token($pdo, '328601656659017732', $token, 12000, 1, 1700000010, 'bear');
    if (($character['code'] ?? '') !== 'run_character_mismatch') throw new RuntimeException('Wrong-character token accepted');

    // Invoke the production helper instead of reproducing its SQL in the fixture.
    narrrfs_sqlite_begin_immediate($pdo);
    if (!labyrinth_consume_run_token($pdo, '328601656659017732', $token, 12000, 1700000025)) throw new RuntimeException('First consumption failed');
    narrrfs_sqlite_commit($pdo);
    narrrfs_sqlite_begin_immediate($pdo);
    if (labyrinth_consume_run_token($pdo, '328601656659017732', $token, 12000, 1700000030)) throw new RuntimeException('Replay consumption succeeded');
    narrrfs_sqlite_rollback($pdo);
    $replayed = labyrinth_verify_run_token($pdo, '328601656659017732', $token, 12000, 1, 1700000030);
    if (($replayed['code'] ?? '') !== 'run_token_already_used') throw new RuntimeException('Consumed token passed verification');

    echo "PASS: Labyrinth Blast Run Token V1 (48-hex issuance, single-use atomic consumption, timing & replay guards)\n";
} finally {
    if (file_exists($tmpDb)) {
        @unlink($tmpDb);
    }
}
