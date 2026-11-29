"""Race real PHP cancellation and expiry against a temporary SQLite file."""
import pathlib, shutil, sqlite3, subprocess, tempfile, time
ROOT = pathlib.Path(__file__).resolve().parent
PHP = shutil.which('php') or r'C:\xampp-server\php\php.exe'
SCRIPT = str(ROOT / 'test-mousefight-pvp-lifecycle-v1.php')
with tempfile.TemporaryDirectory(prefix='mousefight-pvp-race-') as tmp:
    db = pathlib.Path(tmp) / 'fixture.sqlite'
    barrier = pathlib.Path(tmp) / 'go'
    subprocess.run([PHP, SCRIPT, '--create-fixture', str(db)], check=True, capture_output=True)
    workers = [subprocess.Popen([PHP, SCRIPT, '--race-worker', str(db), action, str(barrier)], stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True) for action in ('cancel','expire')]
    deadline = time.monotonic() + 10
    while not all(pathlib.Path(str(barrier)+'.'+action+'.ready').exists() for action in ('cancel','expire')):
        if time.monotonic() > deadline:
            for worker in workers: worker.kill()
            raise RuntimeError('Workers did not reach the race barrier')
        time.sleep(.01)
    barrier.touch()
    results = [p.communicate(timeout=15) for p in workers]
    assert all(p.returncode == 0 for p in workers), results
    outputs = [out for out, _ in results]
    assert sum(out == 'success' for out in outputs) == 1, outputs
    assert sum(out.startswith('refused:') for out in outputs) == 1, outputs
    c = sqlite3.connect(db)
    assert c.execute('SELECT status FROM tbl_mousefights').fetchone()[0] == 'cancelled'
    assert c.execute('SELECT COUNT(*), COALESCE(SUM(score),0) FROM tbl_user_scores').fetchone() == (1,100)
    assert c.execute('SELECT COUNT(*) FROM tbl_score_adjustments').fetchone()[0] == 1
    assert c.execute('SELECT status FROM tbl_mousefight_dspoinc_stakes').fetchone()[0] == 'refunded'
    c.close()
    print('PASS: independent processes race cancellation and expiry; one refund and one audit')
