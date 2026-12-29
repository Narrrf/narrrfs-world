from pathlib import Path
import json,os,sqlite3,subprocess,tempfile,shutil
php=os.environ.get('PHP_BIN') or shutil.which('php') or r'C:\xampp-server\php\php.exe';endpoint=str(Path(__file__).resolve().parent/'api/user/claim-level1-fountain-reward.php')
with tempfile.TemporaryDirectory(ignore_cleanup_errors=True) as tmp:
 db=Path(tmp)/'race.sqlite';c=sqlite3.connect(db);c.executescript('''
 CREATE TABLE tbl_riddle_completions(id INTEGER PRIMARY KEY,discord_id TEXT,discord_name TEXT,riddle_id TEXT,level_id TEXT,base_reward INTEGER,multiplier REAL,total_reward INTEGER,completed_at TEXT DEFAULT CURRENT_TIMESTAMP,session_id TEXT,metadata TEXT,UNIQUE(discord_id,riddle_id));
 CREATE TABLE tbl_genetic_trait_catalog(catalog_id INTEGER PRIMARY KEY,trait_type TEXT,trait_value TEXT,display_title TEXT);INSERT INTO tbl_genetic_trait_catalog VALUES(62,'Accessories','Gold','Gold');
 CREATE TABLE tbl_user_genetic_items(genetic_item_id INTEGER PRIMARY KEY,user_id TEXT,catalog_id INTEGER,trait_type TEXT,trait_value TEXT,current_level INTEGER,upgrade_status TEXT,acquired_method TEXT,is_listed_for_sale INTEGER,created_at TEXT,updated_at TEXT,last_owner_user_id TEXT);
 CREATE TABLE tbl_genetic_item_history(genetic_item_id INTEGER,listing_id INTEGER,user_id TEXT,action_type TEXT,old_value_json TEXT,new_value_json TEXT,admin_user_id TEXT,created_at TEXT);
 ''');c.commit();c.close()
 env=os.environ.copy();env['NARRRFS_DISPOSABLE_DB']=str(db);env['NARRRFS_DISPOSABLE_ENDPOINT']=endpoint
 code='$p=new PDO("sqlite:".getenv("NARRRFS_DISPOSABLE_DB"));$p->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);require getenv("NARRRFS_DISPOSABLE_ENDPOINT");echo json_encode(execute_level1_fountain_claim($p,"fixture_user"));'
 procs=[subprocess.Popen([php,'-r',code],stdout=subprocess.PIPE,stderr=subprocess.PIPE,env=env,text=True,encoding='utf8') for _ in range(6)]
 results=[]
 for p in procs:
  out,err=p.communicate(timeout=20)
  if p.returncode!=0:raise RuntimeError('fixture worker failed: '+err)
  results.append(json.loads(out))
 assert sum(not r['already_claimed'] for r in results)==1
 c=sqlite3.connect(db);assert c.execute('SELECT COUNT(*) FROM tbl_user_genetic_items').fetchone()[0]==1;assert c.execute('SELECT COUNT(*) FROM tbl_genetic_item_history').fetchone()[0]==1;assert c.execute('SELECT COUNT(*) FROM tbl_riddle_completions').fetchone()[0]==1;c.close()
 print('PASS: 6 concurrent disposable fountain claims produced one item, one audit and one receipt')
