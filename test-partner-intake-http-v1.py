"""Disposable HTTP tests for public Partner Intake; never access a live DB."""
import concurrent.futures, json, os, shutil, socket, sqlite3, subprocess, tempfile, time
from pathlib import Path
from contextlib import closing
from urllib.request import Request, urlopen
from urllib.error import HTTPError
root=Path(__file__).resolve().parent
php=Path('C:/xampp-server/php/php.exe')
with tempfile.TemporaryDirectory(prefix='partner-intake-http-') as name:
 d=Path(name); (d/'api/user').mkdir(parents=True);(d/'api/lib').mkdir();(d/'api/config').mkdir()
 for rel in ['api/user/partner-intake.php','api/lib/owner-partner-management-v1.php']:
  shutil.copyfile(root/rel,d/rel)
 db=d/'fixture.sqlite';sqlite3.connect(db).close()
 (d/'api/config/database.php').write_text("<?php function getDatabasePath(){return "+json.dumps(db.as_posix())+";}",encoding='utf-8')
 with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
 with socket.socket() as sock:sock.bind(('127.0.0.1',0));port2=sock.getsockname()[1]
 servers=[subprocess.Popen([str(php),'-d','upload_max_filesize=1K','-d','post_max_size=8M','-S',f'127.0.0.1:{p}','-t',str(d)],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0)) for p in (port,port2)]
 def request(target=None):
  target=target or port
  payload={'partner_name':'Fixture Partner','partner_type':'Community','short_description':'Fixture description'}
  req=Request(f'http://127.0.0.1:{target}/api/user/partner-intake.php',data=json.dumps(payload).encode(),headers={'Content-Type':'application/json'},method='POST')
  try:
   with urlopen(req,timeout=10) as r:return r.status,json.load(r)
  except HTTPError as e:return e.code,json.load(e)
 try:
  for i in range(50):
   try:
    code,body=request();break
   except OSError:time.sleep(.1)
  assert (code,body['error'])==(403,'partner_intake_closed')
  with closing(sqlite3.connect(db)) as con:assert not con.execute("SELECT 1 FROM sqlite_master WHERE name LIKE 'tbl_partner_%'").fetchone()
  code="require $argv[1];$db=new SQLite3($argv[2]);narrrfs_partner_intake_ensure_schema($db);$db->exec('UPDATE tbl_partner_intake_settings SET intake_enabled=1 WHERE id=1');"
  subprocess.run([str(php),'-r',code,str(d/'api/lib/owner-partner-management-v1.php'),str(db)],check=True)
  # A real multipart upload above PHP's per-file limit must return a useful JSON error.
  with urlopen(f'http://127.0.0.1:{port}/api/user/partner-intake.php',timeout=10) as response:
   limits=json.load(response)['limits']
  assert limits['php_upload_max_bytes'] > 0 and limits['php_post_max_bytes'] > 0
  assert limits['text_length_mode'] in ('characters','utf8_bytes')
  # The test server runs with explicit 1 KiB file and 8 MiB request limits.
  assert limits['php_upload_max_bytes'] == 1024
  payload=(b'--X\r\nContent-Disposition: form-data; name="logo_file"; filename="oversize.png"\r\nContent-Type: image/png\r\n\r\n'+b'a'*2048+b'\r\n--X--\r\n')
  req=Request(f'http://127.0.0.1:{port}/api/user/partner-intake.php',data=payload,headers={'Content-Type':'multipart/form-data; boundary=X'},method='POST')
  try:
   urlopen(req,timeout=10)
   raise AssertionError('Oversize upload unexpectedly accepted')
  except HTTPError as error:
   data=json.load(error);assert error.code==422 and data['error']=='media_too_large',(error.code,data)
  code,body=request();assert code==200 and body['submission']['status']=='pending',(code,body)
  with closing(sqlite3.connect(db)) as con:
   con.executemany("INSERT INTO tbl_partner_submissions(partner_name,partner_slug,partner_type,short_description) VALUES('Fixture','fixture','Community','Fixture')",[() for _ in range(98)])
   con.commit()
  with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:results=list(pool.map(request,(port,port2)))
  assert sorted(x[0] for x in results)==[200,429],results
  with closing(sqlite3.connect(db)) as con:assert con.execute("SELECT COUNT(*) FROM tbl_partner_submissions WHERE status='pending'").fetchone()[0]==100
  print('PASS Partner Intake HTTP: closed without schema writes; open submit; 100-entry cap and concurrent requests; disposable DB only')
 finally:
  for server in servers:server.terminate()
  for server in servers:server.wait(timeout=10)
