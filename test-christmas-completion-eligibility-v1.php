<?php
declare(strict_types=1);
require __DIR__ . '/api/lib/christmas-advent-2026-completion-v1.php';

/** Fail a disposable eligibility test with a clear label. */
function completion_check(bool $condition, string $label): void {
    if (!$condition) throw new RuntimeException($label);
}
$db = new SQLite3(':memory:');
$db->enableExceptions(true);
$db->exec('CREATE TABLE tbl_user_scores(id INTEGER PRIMARY KEY,user_id TEXT,score INTEGER,source TEXT)');
$db->exec('CREATE TABLE tbl_score_adjustments(id INTEGER PRIMARY KEY,user_id TEXT,amount INTEGER,action TEXT)');
$db->exec('CREATE TABLE tbl_christmas_advent_2026_claims(claim_id INTEGER PRIMARY KEY,event_key TEXT,user_id TEXT,actor_user_id TEXT,calendar_date TEXT,day_number INTEGER,reward_dspoinc INTEGER,score_id INTEGER,adjustment_id INTEGER,claimed_at TEXT)');
$db->exec('CREATE TABLE tbl_christmas_advent_2026_claim_receipts(claim_id INTEGER,user_id TEXT,day_number INTEGER,calendar_date TEXT,awarded_dspoinc INTEGER)');
$user = '123456789012345678';
for ($day = 1; $day <= 24; $day++) {
    $date = sprintf('2026-12-%02d', $day);
    $db->exec("INSERT INTO tbl_user_scores VALUES($day,'$user',100,'christmas_advent_2026')");
    $db->exec("INSERT INTO tbl_score_adjustments VALUES($day,'$user',100,'add')");
    $db->exec("INSERT INTO tbl_christmas_advent_2026_claims VALUES($day,'christmas_advent_2026','$user','$user','$date',$day,100,$day,$day,'2026-12-24')");
    $db->exec("INSERT INTO tbl_christmas_advent_2026_claim_receipts VALUES($day,'$user',$day,'$date',100)");
}
completion_check(christmas26_completion_has_all_days($db, $user), 'all 24 verified claims required');
$db->exec('DELETE FROM tbl_christmas_advent_2026_claims WHERE day_number=7');
completion_check(!christmas26_completion_has_all_days($db, $user), 'missing day must not qualify');
$db->exec("INSERT INTO tbl_christmas_advent_2026_claims VALUES(7,'christmas_advent_2026','$user','$user','2026-12-07',7,100,7,7,'2026-12-24')");
$db->exec('DELETE FROM tbl_christmas_advent_2026_claim_receipts WHERE day_number=8');
completion_check(!christmas26_completion_has_all_days($db, $user), 'missing receipt must not qualify');
$db->exec("INSERT INTO tbl_christmas_advent_2026_claim_receipts VALUES(8,'$user',8,'2026-12-08',100)");
$db->exec('UPDATE tbl_christmas_advent_2026_claim_receipts SET awarded_dspoinc=99 WHERE day_number=9');
try { christmas26_completion_has_all_days($db, $user); throw new RuntimeException('mismatch accepted'); }
catch (RuntimeException $error) { completion_check($error->getMessage() === 'completion_receipt_integrity_failed', 'mismatched receipt rejected'); }
completion_check(!christmas26_completion_has_all_days($db, '987654321098765432'), 'other member must not qualify');
echo "PASS verified completion eligibility: all 24, missing day/receipt, corrupted receipt and isolation\n";
