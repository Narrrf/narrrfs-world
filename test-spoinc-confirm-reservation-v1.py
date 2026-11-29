"""Race the endpoint's exact reservation SQL on disposable SQLite connections."""
import concurrent.futures, json, pathlib, re, sqlite3, tempfile, threading
source=(pathlib.Path(__file__).parent/'api/partner/spoinc/confirm-spoinc-to-dspoinc-deposit.php').read_text(encoding='utf-8')
match=re.search(r'\$reserveStmt = \$pdo->prepare\("([^"]+)"\)',source)
assert match, 'reservation SQL missing'
sql=match.group(1)
with tempfile.TemporaryDirectory(prefix='spoinc-reservation-') as temp:
    path=pathlib.Path(temp)/'fixture.sqlite'; original=json.dumps({'safe_response':{'transaction':'fixture'}})
    c=sqlite3.connect(path)
    c.execute('CREATE TABLE tbl_spoinc_bridge_intents(intent_id INTEGER PRIMARY KEY,discord_id TEXT,status TEXT,narrrfs_status TEXT,raw_response_json TEXT,updated_at TEXT)')
    c.execute('INSERT INTO tbl_spoinc_bridge_intents VALUES(1,?,?,?,?,NULL)',('fixture','claim_payload_ready','awaiting_user_signature',original));c.commit();c.close()
    barrier=threading.Barrier(2)
    def reserve(index):
        c=sqlite3.connect(path,timeout=5);barrier.wait()
        n=c.execute(sql,(json.dumps({'attempt':index}),1,'fixture',original)).rowcount;c.commit();c.close();return n
    with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool: results=list(pool.map(reserve,[1,2]))
    assert sorted(results)==[0,1],results
    c=sqlite3.connect(path);assert c.execute('SELECT status FROM tbl_spoinc_bridge_intents').fetchone()[0]=='claim_confirm_pending';c.close()
print('PASS: actual reservation SQL permits one confirmation attempt across independent connections')
