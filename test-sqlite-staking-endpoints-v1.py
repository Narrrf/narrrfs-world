"""Run real staking/Freezer endpoint bodies against a disposable SQLite database.

No XAMPP, wallet RPC, production database or real accounts are used. Copies retain
the endpoint SQL and authorization; a fixture-only file barrier pauses requests
immediately before locking to reproduce stale-read interleavings deterministically.
Freezer activation uses its existing localhost proof path, not a wallet/RPC mock.
"""
import base64
import json
import os
from pathlib import Path
import shutil
import socket
import sqlite3
import subprocess
import tempfile
import time
import urllib.error
import urllib.request

ROOT = Path(__file__).resolve().parent
PHP = os.environ.get("NARRRFS_TEST_PHP", "C:/xampp-server/php/php.exe")
checks = 0


def check(condition, message):
    """Count verified outcomes and stop on the first failure."""
    global checks
    if not condition:
        raise AssertionError(message)
    checks += 1


with tempfile.TemporaryDirectory(prefix="xampp-narrrfs-endpoint-") as temporary:
    fixture = Path(temporary)
    (fixture / "db").mkdir()
    (fixture / "api/user").mkdir(parents=True)
    for name in ("database.php", "admin-authorization.php", "admin-session.php",
                 "session.php", "admin-route-policies.php"):
        shutil.copy2(ROOT / "api/config" / name, fixture / name)
    (fixture / "api/config").mkdir()
    for name in fixture.glob("*.php"):
        shutil.move(str(name), fixture / "api/config" / name.name)
    for name in ("staking-contract-helpers.php", "genesis-nft-staking-helpers.php",
                 "solana-memo-verification-helper.php"):
        shutil.copy2(ROOT / "api/user" / name, fixture / "api/user" / name)
    shutil.copy2(ROOT / "api/config/genesis-first-1k-cohort.php",
                 fixture / "api/config/genesis-first-1k-cohort.php")

    barrier = """
// Test fixture only: preserve endpoint SQL and stop before acquiring its lock.
if (getenv('NARRRFS_TEST_BARRIER')) {
    $gate = getenv('NARRRFS_TEST_BARRIER');
    file_put_contents($gate . '.' . getmypid() . '.ready', 'ready');
    $deadline = microtime(true) + 15;
    while (!is_file($gate . '.release')) {
        if (microtime(true) > $deadline) throw new RuntimeException('fixture barrier timeout');
        usleep(10000);
    }
}
"""
    anchors = {
        "complete-stake.php": "$due_stakes = $dueStakesStmt->fetchAll(PDO::FETCH_ASSOC);",
        "create-genesis-nft-stake.php": "$transactionOpen = false;\n    $pdo->exec('BEGIN IMMEDIATE');",
        "claim-stake-reward.php": "$transactionOpen = false;\ntry {\n    $pdo->exec('BEGIN IMMEDIATE');",
    }
    for name, anchor in anchors.items():
        source = (ROOT / "api/user" / name).read_text(encoding="utf-8")
        if source.count(anchor) != 1:
            raise RuntimeError(f"Review changed barrier anchor: {name}")
        # Completion pauses after reading candidates; the others pause before BEGIN.
        replacement = anchor + barrier if name == "complete-stake.php" else barrier + anchor
        (fixture / "api/user" / name).write_text(source.replace(anchor, replacement), encoding="utf-8")
    (fixture / "worker.php").write_text("""<?php
$_SERVER['REQUEST_METHOD']='POST'; $_SERVER['HTTP_HOST']='localhost';
$_SERVER['DOCUMENT_ROOT']=__DIR__;
$_POST=json_decode(base64_decode($argv[2]),true);
require __DIR__.'/api/user/'.$argv[1];
""", encoding="utf-8")
    db = sqlite3.connect(fixture / "db/narrrf_world.sqlite")
    # WAL permits the deliberate competing commit while an endpoint still owns
    # a read cursor; DELETE-journal reader locking would mask this interleaving.
    db.execute("PRAGMA journal_mode=WAL")
    db.executescript("""
CREATE TABLE tbl_seasons(season_name TEXT,is_active INTEGER);
INSERT INTO tbl_seasons VALUES('Fixture Season',1);
CREATE TABLE tbl_dspoinc_stakes(id INTEGER PRIMARY KEY,user_id TEXT,amount INTEGER,
 expected_reward INTEGER,reward_paid INTEGER,status TEXT,unfreeze_at TEXT,
 completed_at TEXT,updated_at TEXT,staking_contract_version TEXT);
CREATE TABLE tbl_user_scores(user_id TEXT,score INTEGER,game TEXT,source TEXT,season TEXT);
CREATE TABLE tbl_score_adjustments(user_id TEXT,admin_id TEXT,amount INTEGER,action TEXT,reason TEXT,timestamp TEXT);
CREATE TABLE tbl_nft_ownership(ownership_id INTEGER PRIMARY KEY,user_id TEXT,username TEXT,
 wallet TEXT,token_id TEXT,collection TEXT,nft_name TEXT,image_url TEXT,is_verified INTEGER,
 verified_at TEXT,last_seen_at TEXT,acquired_at TEXT);
CREATE TABLE tbl_genesis_nft_stake_challenges(id INTEGER PRIMARY KEY,user_id TEXT,wallet TEXT,
 token_id TEXT,collection TEXT,action TEXT,status TEXT,expires_at TEXT,message TEXT,nonce TEXT,
 memo_signature TEXT,used_at TEXT);
CREATE TABLE tbl_genesis_nft_stakes(id INTEGER PRIMARY KEY,user_id TEXT,username TEXT,wallet TEXT,
 token_id TEXT,collection TEXT,nft_name TEXT,image_url TEXT,status TEXT,frozen_at TEXT,
 last_claimed_at TEXT,total_claimed INTEGER,genesis_count_at_freeze INTEGER,genesis_tier_at_freeze TEXT,
 daily_reward_at_freeze INTEGER,freezer_slots_at_freeze INTEGER,vip_verified_at_freeze INTEGER,
 vip_bonus_percent_at_freeze INTEGER,freeze_challenge_id INTEGER,freeze_memo_signature TEXT,
 ownership_check_status TEXT,ownership_checked_at TEXT,metadata TEXT,created_at TEXT,updated_at TEXT);
""")
    db.commit()
    children = []

    def launch(endpoint, payload=None, gate=None):
        """Execute a copied real endpoint in a separate PHP process."""
        env = os.environ.copy()
        env.pop("NARRRFS_TEST_BARRIER", None)
        if gate:
            env["NARRRFS_TEST_BARRIER"] = str(gate)
        encoded = base64.b64encode(json.dumps(payload or {}).encode()).decode()
        child = subprocess.Popen([PHP, str(fixture / "worker.php"), endpoint, encoded],
                                 env=env, stdout=subprocess.PIPE, stderr=subprocess.PIPE)
        children.append(child)
        return child

    def result(child):
        """Require a successful PHP process and parse its endpoint JSON."""
        out, err = child.communicate(timeout=20)
        if child.returncode:
            raise AssertionError(err.decode(errors="replace"))
        return json.loads(out.decode("utf-8"))

    def release(gate, count, mutate=None):
        """Wait for all pre-lock readers, apply an optional competing write, release."""
        deadline = time.monotonic() + 10
        while len(list(fixture.glob(gate.name + ".*.ready"))) != count:
            if time.monotonic() > deadline:
                raise AssertionError("Endpoint never reached pre-lock barrier")
            time.sleep(.01)
        if mutate:
            mutate()
            db.commit()
        Path(str(gate) + ".release").touch()

    def stake(version="legacy_v1", status="active"):
        """Reset only disposable completion fixtures."""
        db.executescript("DELETE FROM tbl_dspoinc_stakes; DELETE FROM tbl_user_scores; DELETE FROM tbl_score_adjustments;")
        db.execute("INSERT INTO tbl_dspoinc_stakes VALUES(1,'fixture-user',1000,100,0,?,'2000-01-01',NULL,NULL,?)", (status, version))
        db.commit()

    try:
        stake()
        gate = fixture / "completion-race"
        workers = [launch("complete-stake.php", gate=gate) for _ in range(2)]
        release(gate, 2)
        responses = [result(worker) for worker in workers]
        check(sum(r["data"]["stakes_processed"] for r in responses) == 1, "two stale workers completed once")
        check(db.execute("SELECT COUNT(*),SUM(score) FROM tbl_user_scores").fetchone() == (1, 1100), "one principal/reward payout")
        check(db.execute("SELECT COUNT(*) FROM tbl_score_adjustments").fetchone()[0] == 1, "one audit row")
        check(result(launch("complete-stake.php"))["data"]["stakes_processed"] == 0, "completion replay skipped")
        stake()
        gate = fixture / "unstake-race"
        worker = launch("complete-stake.php", gate=gate)
        release(gate, 1, lambda: db.execute("UPDATE tbl_dspoinc_stakes SET status='cancelled' WHERE id=1"))
        check(result(worker)["data"]["stakes_processed"] == 0, "stale completion respects competing unstake transition")
        check(db.execute("SELECT COUNT(*) FROM tbl_user_scores").fetchone()[0] == 0, "no payout after competing transition")
        stake("season13_v2")
        check(result(launch("complete-stake.php"))["data"]["stakes_processed"] == 1, "V2 maturity processed")
        check(db.execute("SELECT status,reward_paid FROM tbl_dspoinc_stakes").fetchone() == ("completed", 0), "V2 remains unpaid until claim")
        check(db.execute("SELECT COUNT(*) FROM tbl_user_scores").fetchone()[0] == 0, "V2 maturity creates no credit")
        stake()
        db.executescript("CREATE TRIGGER reject_audit BEFORE INSERT ON tbl_score_adjustments BEGIN SELECT RAISE(ABORT,'fixture failure'); END;")
        check(result(launch("complete-stake.php"))["data"]["stakes_processed"] == 0, "audit failure not processed")
        check(db.execute("SELECT status,reward_paid FROM tbl_dspoinc_stakes").fetchone() == ("active", 0), "stake update rolled back")
        check(db.execute("SELECT COUNT(*) FROM tbl_user_scores").fetchone()[0] == 0, "credit rolled back after audit failure")
        db.executescript("DROP TRIGGER reject_audit;")

        stake(status="completed")
        gate = fixture / "claim-race"
        payload = {"stake_id": 1, "user_id": "fixture-user"}
        workers = [launch("claim-stake-reward.php", payload, gate) for _ in range(2)]
        release(gate, 2)
        responses = [result(worker) for worker in workers]
        check(sum(r.get("success") is True for r in responses) == 1, "one real claim succeeds")
        check(db.execute("SELECT COUNT(*),SUM(score) FROM tbl_user_scores").fetchone() == (1, 1100), "duplicate claim creates one credit")

        # Two verified fixture mice have three slots. Two historical frozen rows
        # leave one slot, reproducing two distinct pending challenge requests.
        tokens = json.loads(subprocess.check_output([PHP, "-r",
            "$c=require $argv[1]; echo json_encode(array_column(array_slice($c['tokens'],0,2),'token_id'));",
            str(fixture / "api/config/genesis-first-1k-cohort.php")], encoding="utf-8"))

        def freezer():
            """Reset only disposable ownership, challenges and Freezer rows."""
            db.executescript("DELETE FROM tbl_nft_ownership; DELETE FROM tbl_genesis_nft_stakes; DELETE FROM tbl_genesis_nft_stake_challenges;")
            for index, token in enumerate(tokens, 1):
                db.execute("INSERT INTO tbl_nft_ownership(ownership_id,user_id,wallet,token_id,collection,is_verified) VALUES(?,'fixture-user','fixture-wallet',?,'genesis',1)", (index, token))
                db.execute("INSERT INTO tbl_genesis_nft_stake_challenges(id,user_id,wallet,token_id,collection,action,status,expires_at) VALUES(?,'fixture-user','fixture-wallet',?,'genesis','freeze','pending','2099-01-01')", (index, token))
                db.execute("INSERT INTO tbl_genesis_nft_stakes(user_id,token_id,collection,status) VALUES('fixture-user',?,'genesis','active')", (f"historical-{index}",))
            db.commit()

        freezer()
        freeze_payload = {"user_id": "fixture-user", "local_dev_confirm": "I_UNDERSTAND_THIS_IS_LOCAL_ONLY"}
        gate = fixture / "freezer-last-slot"
        workers = [launch("create-genesis-nft-stake.php", dict(freeze_payload, challenge_id=i), gate) for i in (1, 2)]
        release(gate, 2)
        responses = [result(worker) for worker in workers]
        check(sum(r.get("success") is True for r in responses) == 1, "one last-slot freeze succeeds")
        check(db.execute("SELECT COUNT(*) FROM tbl_genesis_nft_stakes WHERE status='active'").fetchone()[0] == 3, "Freezer stays within three slots")
        check(db.execute("SELECT COUNT(*) FROM tbl_genesis_nft_stake_challenges WHERE status='used'").fetchone()[0] == 1, "only one challenge consumed")
        winner = next(r["data"]["challenge_id"] for r in responses if r.get("success"))
        check(result(launch("create-genesis-nft-stake.php", dict(freeze_payload, challenge_id=winner))).get("success") is False, "consumed challenge replay rejected")
        freezer()
        db.execute("DELETE FROM tbl_genesis_nft_stakes")
        db.execute("UPDATE tbl_genesis_nft_stake_challenges SET token_id=? WHERE id=2", (tokens[0],))
        db.commit()
        gate = fixture / "freezer-same-token"
        workers = [launch("create-genesis-nft-stake.php", dict(freeze_payload, challenge_id=i), gate) for i in (1, 2)]
        release(gate, 2)
        responses = [result(worker) for worker in workers]
        check(sum(r.get("success") is True for r in responses) == 1, "same token with distinct challenges freezes once")
        check(db.execute("SELECT COUNT(*) FROM tbl_genesis_nft_stakes").fetchone()[0] == 1, "no duplicate active token")
        freezer()
        gate = fixture / "freezer-ownership-loss"
        worker = launch("create-genesis-nft-stake.php", dict(freeze_payload, challenge_id=1), gate)
        release(gate, 1, lambda: db.execute("DELETE FROM tbl_nft_ownership WHERE ownership_id=1"))
        check(result(worker).get("success") is False, "under-lock ownership loss rejects freeze")
        check(db.execute("SELECT status FROM tbl_genesis_nft_stake_challenges WHERE id=1").fetchone()[0] == "pending", "ownership failure preserves pending challenge")
        freezer()
        db.executescript("CREATE TRIGGER reject_freeze BEFORE INSERT ON tbl_genesis_nft_stakes BEGIN SELECT RAISE(ABORT,'fixture failure'); END;")
        check(result(launch("create-genesis-nft-stake.php", dict(freeze_payload, challenge_id=1))).get("success") is False, "Freezer insert failure rejected")
        check(db.execute("SELECT status FROM tbl_genesis_nft_stake_challenges WHERE id=1").fetchone()[0] == "pending", "insert failure rolls challenge consumption back")
        check(db.execute("SELECT COUNT(*) FROM tbl_genesis_nft_stakes").fetchone()[0] == 2, "insert failure leaves no partial freeze")
        db.executescript("DROP TRIGGER reject_freeze;")

        # Real HTTP authorization: cli-server must not inherit the CLI bypass.
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0))
            port = sock.getsockname()[1]
        env = os.environ.copy()
        env["NARRRFS_STAKING_CRON_KEY"] = "disposable-fixture-only"
        server = subprocess.Popen([PHP, "-S", f"127.0.0.1:{port}", "-t", str(fixture)], env=env,
                                  stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        children.append(server)
        url = f"http://127.0.0.1:{port}/api/user/complete-stake.php"
        for _ in range(100):
            try:
                with socket.create_connection(("127.0.0.1", port), timeout=.1):
                    break
            except OSError:
                time.sleep(.03)

        def request(headers):
            """Request only the disposable loopback HTTP server."""
            try:
                response = urllib.request.urlopen(urllib.request.Request(url, data=b'{}', headers=headers), timeout=5)
            except urllib.error.HTTPError as error:
                response = error
            with response:
                return response.status, json.loads(response.read())

        stake()
        for headers in ({}, {"X-Cron-Key": "wrong"}, {"X-Admin-Id": "123456789012345678"}):
            status, body = request(headers)
            check(status >= 400 and body.get("success") is False, "untrusted HTTP request denied")
        check(db.execute("SELECT status FROM tbl_dspoinc_stakes").fetchone()[0] == "active", "denied HTTP requests write nothing")
        status, body = request({"X-Cron-Key": "disposable-fixture-only"})
        check(status == 200 and body["data"]["stakes_processed"] == 1, "verified cron HTTP request accepted")
        print(f"PASS real staking/Freezer endpoint bodies: {checks} checks; two-process stale-read, claim and last-slot races, ownership loss, rollback, V2 and loopback HTTP auth.")
    finally:
        for child in children:
            if child.poll() is None:
                child.terminate()
            child.wait(timeout=5)
        db.close()
