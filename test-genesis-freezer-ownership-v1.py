"""Exercise the actual claim endpoint with disposable SQLite and a fixture RPC.
Only temporary copies replace database location and RPC factory; no live requests.
Usage: python test-genesis-freezer-ownership-v1.py [php-executable]
"""
from pathlib import Path
import base64, concurrent.futures, json, shutil, sqlite3, subprocess, sys, tempfile
from contextlib import closing
ROOT=Path(__file__).resolve().parent
PHP=sys.argv[1] if len(sys.argv)>1 else 'php'
W='11111111111111111111111111111111'
M='11111111111111111111111111111112'
checks=0
def check(ok,msg):
    global checks
    assert ok,msg
    checks+=1
with tempfile.TemporaryDirectory(prefix='freezer-claim-test-') as td:
    root=Path(td)
    for folder in ['api/config','api/user','api/lib']: (root/folder).mkdir(parents=True,exist_ok=True)
    for name in ['api/user/claim-genesis-nft-stake.php','api/user/genesis-nft-staking-helpers.php','api/lib/holder-wallet-proof-v1.php','api/lib/genesis-freezer-ownership-v1.php']:
        shutil.copyfile(ROOT/name,root/name)
    config=(ROOT/'api/config/database.php').read_text(encoding='utf-8-sig').replace('function getDatabasePath()', 'function originalGetDatabasePath()')
    config=config.replace('?>','')+"\nfunction getDatabasePath() { return getenv('FREEZER_TEST_DB'); }\n"
    (root/'api/config/database.php').write_text(config)
    helper=root/'api/lib/genesis-freezer-ownership-v1.php'
    text=helper.read_text().replace('function freezer_ownership_rpc(): callable','function production_freezer_ownership_rpc(): callable')
    text+='''
function freezer_ownership_rpc(): callable {
 return static function ($method,$params) {
  $fixture=json_decode(file_get_contents(getenv('FREEZER_TEST_RPC')),true);
  if ($method==='getSlot') {
   if (($params[0]['commitment']??'')!=='finalized') throw new Exception('commitment');
   return 100;
  }
  if ($method==='getAccountInfo') {
   if (($params[1]['minContextSlot']??0)!==100 || ($params[1]['commitment']??'')!=='finalized') throw new Exception('freshness');
   if (isset($fixture['throw'])) throw new Exception('outage');
   if (isset($fixture['mutate'])) {
    $db=getDatabaseConnection(); $db->exec($fixture['mutate']);
   }
   return $fixture;
  }
  if ($method==='getTokenAccountsByOwner') return $fixture['accounts'];
  throw new Exception('unexpected_method');
 };
}
'''
    helper.write_text(text)
    (root/'run.php').write_text("<?php $_SERVER['REQUEST_METHOD']='POST'; $_SERVER['HTTP_HOST']='localhost'; $_POST=['user_id'=>getenv('FREEZER_TEST_USER')?:'user1','stake_id'=>1]; require __DIR__.'/api/user/claim-genesis-nft-stake.php';")
    dbpath=root/'fixture.sqlite'; rpcpath=root/'rpc.json'
    def reset():
        if dbpath.exists(): dbpath.unlink()
        db=sqlite3.connect(dbpath)
        db.executescript('''
CREATE TABLE tbl_genesis_nft_stakes(id INTEGER PRIMARY KEY,user_id TEXT,wallet TEXT,token_id TEXT,collection TEXT,status TEXT,frozen_at TEXT,last_claimed_at TEXT,total_claimed INTEGER,ownership_check_status TEXT,ownership_checked_at TEXT,updated_at TEXT);
CREATE TABLE tbl_nft_ownership(ownership_id INTEGER PRIMARY KEY,user_id TEXT,username TEXT,wallet TEXT,token_id TEXT,collection TEXT,nft_name TEXT,image_url TEXT,is_verified INTEGER,verified_at TEXT,last_seen_at TEXT,acquired_at TEXT);
CREATE TABLE tbl_user_scores(user_id TEXT,game TEXT,score INTEGER,timestamp TEXT,source TEXT,game_type TEXT,season TEXT,created_at TEXT);
CREATE TABLE tbl_score_adjustments(id INTEGER PRIMARY KEY,user_id TEXT,admin_id TEXT,amount INTEGER,action TEXT,reason TEXT,timestamp TEXT,quest_id TEXT);
CREATE TABLE tbl_genesis_nft_stake_claims(claim_id INTEGER PRIMARY KEY,stake_id INTEGER,user_id TEXT,wallet TEXT,token_id TEXT,collection TEXT,claim_from TEXT,claim_to TEXT,full_days INTEGER,daily_reward INTEGER,base_reward_amount INTEGER,genesis_count_at_claim INTEGER,genesis_tier_at_claim TEXT,vip_verified_at_claim INTEGER,vip_bonus_percent_at_claim REAL,vip_bonus_amount INTEGER,final_reward_amount INTEGER,ownership_check_status TEXT,ownership_checked_at TEXT,ledger_adjustment_id INTEGER,metadata TEXT,claimed_at TEXT);
''')
        db.executescript((ROOT/'db/migrations/20261227_genesis_freezer_ownership_v1.sql').read_text())
        db.execute("INSERT INTO tbl_genesis_nft_stakes VALUES(1,'user1',?,?,'genesis','active',datetime('now','-2 days'),NULL,777,NULL,NULL,NULL)",(W,M))
        db.execute("INSERT INTO tbl_nft_ownership VALUES(1,'user1','fixture',?,?,'genesis','Mouse','',1,'2026-01-01',NULL,NULL)",(W,M))
        db.commit(); db.close()
    def fixture(owner=True,**kw):
        raw=b'\x01'+(b'\0'*32 if owner else b'\x02'*32)+b'\0'*9
        return {'context':{'slot':100},'value':{'owner':'CoREENxT6tW1HoK8ypY1SxRMZTcVPm7R94rH4PZNhX7d','executable':False,'data':[base64.b64encode(raw).decode(),'base64']},**kw}
    def run(f=None,user='user1'):
        if f is not None: rpcpath.write_text(json.dumps(f))
        import os
        env=dict(os.environ,FREEZER_TEST_DB=str(dbpath),FREEZER_TEST_RPC=str(rpcpath),FREEZER_TEST_USER=user)
        r=subprocess.run([PHP,str(root/'run.php')],env=env,capture_output=True,text=True,timeout=25)
        assert r.returncode==0,(r.stdout,r.stderr)
        return json.loads(r.stdout)
    def q(sql):
        with closing(sqlite3.connect(dbpath)) as d: return d.execute(sql).fetchone()[0]
    reset(); result=run(fixture()); check(result['success'],'owned claim'); check(q('SELECT COUNT(*) FROM tbl_genesis_nft_stake_claims')==1,'receipt'); check(q('SELECT COUNT(*) FROM tbl_score_adjustments')==1,'audit'); check(q('SELECT total_claimed FROM tbl_genesis_nft_stakes')>777,'historical paid preserved'); check(not run()['success'],'repeat no full day'); check(q('SELECT COUNT(*) FROM tbl_user_scores')==1,'no duplicate credit')
    reset(); result=run(fixture(False)); check(result.get('stake_closed') is True,'moved closure'); check(q("SELECT status FROM tbl_genesis_nft_stakes")=='closed_owner_changed','active entry gone'); check(q('SELECT total_claimed FROM tbl_genesis_nft_stakes')==777,'previous paid retained'); check(q('SELECT COUNT(*) FROM tbl_user_scores')==0,'no forfeiture payout'); check(q('SELECT COUNT(*) FROM tbl_genesis_freezer_closures_v1')==1,'closure audit'); check(run().get('stake_closed') is True,'closure replay'); check(q('SELECT COUNT(*) FROM tbl_genesis_freezer_closures_v1')==1,'no duplicate closure'); check(run(user='other').get('stake_closed') is not True,'cross-user isolation')
    for bad in [{'throw':True}, {'context':{'slot':99},'value':fixture()['value']}, {'context':{'slot':100},'value':None}, {'context':{'slot':100},'value':{'owner':'unknown','data':['','base64'],'executable':False}}, {'context':{'slot':100},'value':{**fixture()['value'],'data':['AA==','base64']}}]:
        reset(); result=run(bad); check(result.get('code')=='ownership_unknown','uncertain stays unknown'); check(q('SELECT status FROM tbl_genesis_nft_stakes')=='active','unknown retains entry'); check(q('SELECT COUNT(*) FROM tbl_user_scores')==0,'unknown no credit')
    reset(); result=run(fixture(mutate="UPDATE tbl_nft_ownership SET is_verified=0")); check(result.get('code')=='ownership_reverify','in-lock ownership recheck'); check(q('SELECT status FROM tbl_genesis_nft_stakes')=='active','owned unverified not forfeited')
    reset(); result=run(fixture(mutate="UPDATE tbl_genesis_nft_stakes SET last_claimed_at=CURRENT_TIMESTAMP")); check(not result['success'],'stale claim rejected'); check(q('SELECT COUNT(*) FROM tbl_user_scores')==0,'stale claim no credit')
    reset()
    with closing(sqlite3.connect(dbpath)) as d: d.executescript("CREATE TRIGGER fail_credit BEFORE INSERT ON tbl_user_scores BEGIN SELECT RAISE(ABORT,'injected'); END;")
    result=run(fixture()); check(not result['success'],'credit failure'); check(q('SELECT total_claimed FROM tbl_genesis_nft_stakes')==777,'credit rollback'); check(q('SELECT COUNT(*) FROM tbl_score_adjustments')==0,'audit rollback')
    reset()
    with closing(sqlite3.connect(dbpath)) as d: d.executescript("CREATE TRIGGER fail_closure BEFORE INSERT ON tbl_genesis_freezer_closures_v1 BEGIN SELECT RAISE(ABORT,'injected'); END;")
    result=run(fixture(False)); check(not result['success'],'closure audit failure'); check(q('SELECT status FROM tbl_genesis_nft_stakes')=='active','closure rollback')
    reset(); rpcpath.write_text(json.dumps(fixture()))
    with concurrent.futures.ThreadPoolExecutor(2) as pool: results=list(pool.map(lambda _:run(), range(2)))
    check(sum(r['success'] is True for r in results)==1,'concurrent claim only once'); check(q('SELECT COUNT(*) FROM tbl_user_scores')==1,'race one credit')
    reset(); rpcpath.write_text(json.dumps(fixture(False)))
    with concurrent.futures.ThreadPoolExecutor(2) as pool: results=list(pool.map(lambda _:run(), range(2)))
    check(q('SELECT COUNT(*) FROM tbl_genesis_freezer_closures_v1')==1,'concurrent closure one audit'); check(q('SELECT COUNT(*) FROM tbl_user_scores')==0,'closure race no payout')
    for program in ['TokenkegQfeZyiNwAJbNbGKPFXCWuBvf9Ss623VQ5DA','TokenzQdBNbLqP5VEhdkAS6EPFLC1PHnBqCXEpPxuEb']:
        mint=bytearray(82); mint[36]=1; mint[45]=1
        f={'context':{'slot':100},'value':{'owner':program,'executable':False,'data':[base64.b64encode(mint).decode(),'base64']},'accounts':{'context':{'slot':100},'value':[{'account':{'owner':program,'data':{'parsed':{'info':{'mint':M,'owner':W,'tokenAmount':{'amount':'1','decimals':0}}}}}}]}}
        reset(); check(run(f)['success'],'SPL/Token2022 owner claim')
        f['accounts']['value']=[]
        reset(); check(run(f).get('stake_closed') is True,'SPL/Token2022 moved closure')
    reset()
    with closing(sqlite3.connect(dbpath)) as d: d.executescript("DROP TABLE tbl_genesis_freezer_closures_v1;")
    check(not run(fixture(False))['success'],'missing migration blocks closure'); check(q('SELECT status FROM tbl_genesis_nft_stakes')=='active','missing migration rollback')
    reset(); check(run(fixture(False)).get('stake_closed') is True,'receipt present')
    for sql in ['DELETE FROM tbl_genesis_freezer_closures_v1','UPDATE tbl_genesis_freezer_closures_v1 SET evidence_slot=101']:
        with closing(sqlite3.connect(dbpath)) as d:
            try: d.execute(sql); raise AssertionError('immutable receipt was writable')
            except sqlite3.IntegrityError: check(True,'immutable closure receipt')
    reset(); result=run(fixture(mutate="UPDATE tbl_genesis_nft_stakes SET status='unstaked'")); check(not result['success'],'unfreeze while checking'); check(q('SELECT COUNT(*) FROM tbl_user_scores')==0,'unfreeze no claim')
    reset()
    runner=root/'run.php'
    original=runner.read_text()
    production=original.replace("$_SERVER['HTTP_HOST']='localhost';", "$_SERVER['HTTP_HOST']='narrrfs.world'; $_SERVER['CONTENT_TYPE']='application/json'; session_start(); $_SESSION['discord_id']='user1'; session_write_close();")
    runner.write_text(production)
    check(run(fixture())['success'],'production session claim')
    reset(); check(not run(fixture(),user='other')['success'],'production user mismatch')
    reset(); runner.write_text(production.replace("$_SERVER['CONTENT_TYPE']='application/json';", "$_SERVER['CONTENT_TYPE']='application/x-www-form-urlencoded';")); check(not run(fixture())['success'],'cross-site form rejected')
    reset(); runner.write_text(production.replace("$_SERVER['CONTENT_TYPE']='application/json';", "$_SERVER['CONTENT_TYPE']='application/json'; $_SERVER['HTTP_ORIGIN']='https://attacker.invalid';")); check(not run(fixture())['success'],'foreign origin rejected')
    runner.write_text(original)
print(f'PASS Freezer actual endpoint: {checks} disposable assertions; no live DB or RPC used.')
