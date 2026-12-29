from pathlib import Path
import json,os,shutil,sqlite3,subprocess,tempfile

root=Path(__file__).resolve().parent
php=os.environ.get('PHP_BIN') or shutil.which('php') or r'C:\xampp-server\php\php.exe'
migration=root/'db/migrations/20261228_labyrinth_blast_runs_v1.sql'
user='123456789012345678'; token='a'*48
with tempfile.TemporaryDirectory(ignore_cleanup_errors=True) as tmp:
 db=Path(tmp)/'token-race.sqlite'
 c=sqlite3.connect(db);c.executescript(migration.read_text(encoding='utf8'));c.execute('INSERT INTO tbl_labyrinth_blast_runs(run_token,discord_id,character_id,started_at,expires_at) VALUES (?,?,?,?,?)',(token,user,'bear',1700000000,1700086400));c.commit();c.close()
 env=os.environ.copy();env['NARRRFS_DISPOSABLE_DB']=str(db);env['NARRRFS_TOKEN_ROOT']=str(root);env['NARRRFS_TEST_TOKEN']=token;env['NARRRFS_TEST_USER']=user
 code='''$p=new PDO("sqlite:".getenv("NARRRFS_DISPOSABLE_DB"));$p->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);require getenv("NARRRFS_TOKEN_ROOT")."/api/config/database.php";require getenv("NARRRFS_TOKEN_ROOT")."/api/dev/start-labyrinth-blast-run.php";narrrfs_sqlite_begin_immediate($p);$ok=labyrinth_consume_run_token($p,getenv("NARRRFS_TEST_USER"),getenv("NARRRFS_TEST_TOKEN"),12000,1700000020);narrrfs_sqlite_commit($p);echo json_encode($ok);'''
 ps=[subprocess.Popen([php,'-r',code],stdout=subprocess.PIPE,stderr=subprocess.PIPE,env=env,text=True,encoding='utf8') for _ in range(6)]
 values=[]
 for p in ps:
  out,err=p.communicate(timeout=20)
  if p.returncode!=0:raise RuntimeError('token worker failed: '+err)
  values.append(json.loads(out))
 assert values.count(True)==1 and values.count(False)==5,values
 c=sqlite3.connect(db);row=c.execute('SELECT used_at,used_score FROM tbl_labyrinth_blast_runs WHERE run_token=?',(token,)).fetchone();c.close();assert row==(1700000020,12000),row
 print('PASS: six concurrent disposable token consumptions produced exactly one winner')
