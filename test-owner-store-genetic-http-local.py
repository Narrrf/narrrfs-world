"""Exercise real Owner Control HTTP routes using only synthetic sessions and a temporary SQLite DB."""
import json, os, pathlib, shutil, socket, sqlite3, subprocess, tempfile, time, urllib.error, urllib.request

ROOT = pathlib.Path(__file__).resolve().parent
PHP = r'C:\xampp-server\php\php.exe'
OWNER, OTHER = '222222222222222222', '333333333333333333'

with tempfile.TemporaryDirectory(prefix='owner-catalog-http-') as directory:
    root = pathlib.Path(directory)
    (root / 'db').mkdir()
    sessions = root / 'sessions'
    sessions.mkdir()
    dbpath = root / 'db/narrrf_world.sqlite'
    db = sqlite3.connect(dbpath)
    db.executescript('''
      CREATE TABLE tbl_store_items (item_id INTEGER PRIMARY KEY, item_name TEXT NOT NULL, description TEXT,
        price INTEGER NOT NULL, image_url TEXT, is_active INTEGER DEFAULT 1, active INTEGER DEFAULT 1,
        quantity INTEGER DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP);
      INSERT INTO tbl_store_items(item_id,item_name,description,price,image_url,is_active,active,quantity)
        VALUES(1,'Synthetic crate','Fixture only',100,'',1,1,5);
      CREATE TABLE tbl_genetic_trait_catalog (catalog_id INTEGER PRIMARY KEY, trait_type TEXT NOT NULL,
        trait_value TEXT NOT NULL, display_title TEXT NOT NULL, description TEXT DEFAULT '', rarity_tier TEXT DEFAULT 'common',
        rarity_count INTEGER DEFAULT 0, base_price_dspoinc INTEGER DEFAULT 0, image_type TEXT DEFAULT 'png',
        image_path TEXT DEFAULT '', preview_path TEXT DEFAULT '', source_origin TEXT DEFAULT 'mint_seed',
        effect_metadata_json TEXT DEFAULT '{}', is_active INTEGER DEFAULT 0, is_visible INTEGER DEFAULT 0,
        sort_order INTEGER DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
        UNIQUE(trait_type,trait_value));
      INSERT INTO tbl_genetic_trait_catalog(catalog_id,trait_type,trait_value,display_title,description)
        VALUES(1,'Accessories','Fixture','Synthetic item','Fixture only');
    ''')
    db.executescript((ROOT / 'db/migrations/20261128_owner_control_store_genetic_v1.sql').read_text(encoding='utf-8'))
    db.close()
    files = ['api/config/admin-authorization.php', 'api/config/admin-session.php', 'api/config/admin-route-policies.php',
             'api/config/session.php', 'api/config/database.php', 'api/lib/owner-store-management-v1.php',
             'api/lib/owner-genetic-catalog-v1.php', 'owner-control/v1/store-management.php',
             'owner-control/v1/genetic-catalog-manager.php']
    files += [str(p.relative_to(ROOT)).replace('\\','/') for folder in ('store','genetic')
              for p in (ROOT / 'api/owner-control/v1' / folder).glob('*.php')]
    for file in files:
        target = root / file
        target.parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(ROOT / file, target)
    for sid, user in [('ownerfixture', OWNER), ('otherfixture', OTHER)]:
        code = ("session_id('"+sid+"');session_start();$n=time();$_SESSION=['discord_id'=>'"+user+
                "','auth_provenance'=>'discord_oauth_v1','narrrfs_admin_auth_issued_at'=>$n,"
                "'narrrfs_admin_auth_last_seen_at'=>$n,'narrrfs_admin_auth_expires_at'=>$n+43200];session_write_close();")
        subprocess.run([PHP, '-d', 'session.save_path='+str(sessions), '-r', code], check=True, capture_output=True)
    sock = socket.socket(); sock.bind(('127.0.0.1', 0)); port = sock.getsockname()[1]; sock.close()
    env = dict(os.environ, NARRRFS_ADMIN_DISCORD_IDS=OWNER)
    for prefix in ('STORE_MANAGEMENT', 'GENETIC_CATALOG_MANAGER'):
        for gate in ('UI', 'READ', 'WRITE', 'UPLOAD'):
            env['NARRRFS_OWNER_'+prefix+'_'+gate+'_ENABLED'] = '1'
    server = subprocess.Popen([PHP, '-d', 'session.save_path='+str(sessions), '-S', f'127.0.0.1:{port}', '-t', str(root)],
                              env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    def call(path, body=None, sid=None, token=None, origin='http://localhost'):
        headers={'Origin':origin}; data=None
        if body is not None:
            headers['Content-Type']='application/json'; data=json.dumps(body).encode()
        if sid: headers['Cookie']='PHPSESSID='+sid
        if token: headers['X-CSRF-Token']=token
        req=urllib.request.Request(f'http://127.0.0.1:{port}'+path,data=data,headers=headers)
        try:
            with urllib.request.urlopen(req,timeout=5) as response: return response.status,response.read().decode()
        except urllib.error.HTTPError as error: return error.code,error.read().decode()
    try:
        for attempt in range(50):
            try: socket.create_connection(('127.0.0.1',port),.1).close(); break
            except OSError: time.sleep(.1)
        for kind, page in [('store','store-management.php'),('genetic','genetic-catalog-manager.php')]:
            api='/api/owner-control/v1/'+kind+'/'
            for path in ('/owner-control/v1/'+page,api+'items.php'):
                for sid, expected in [(None,401),('otherfixture',403),('ownerfixture',200)]:
                    result=call(path,sid=sid); assert result[0]==expected,(path,sid,result)
            assert call(api+'csrf.php',{'action':'save'},'ownerfixture',origin='http://evil.invalid')[0]==403
            status,body=call(api+'items.php',sid='ownerfixture'); item=json.loads(body)['items'][0]
            assert len(item['edit_fingerprint'])==64
            if kind=='store':
                payload={'item_id':1,'expected_fingerprint':item['edit_fingerprint'],'item_name':'Synthetic crate',
                         'description':'Fixture changed','price':100,'quantity':4,'image_url':'','is_active':1,
                         'idempotency_key':'http_store_fixture_0001'}
            else:
                payload={'catalog_id':1,'expected_fingerprint':item['edit_fingerprint'],'display_title':'Synthetic edited',
                         'description':'Fixture only','rarity_tier':'common','rarity_count':0,'base_price_dspoinc':0,
                         'sort_order':0,'image_type':'png','image_path':'','preview_path':'','is_active':0,'is_visible':0,
                         'idempotency_key':'http_genetic_fixture_01'}
            def save(value):
                status,body=call(api+'csrf.php',{'action':'save'},'ownerfixture'); assert status==200,(status,body)
                return call(api+'item-save.php',value,'ownerfixture',json.loads(body)['csrf_token'])
            status,body=save(payload); assert status==200,(kind,status,body); result=json.loads(body); assert not result['replayed']
            status,body=save(payload); assert status==200 and json.loads(body)['replayed'],(kind,status,body)
            changed=dict(payload)
            changed['description']='Same key, different request'
            status,body=save(changed); assert status==409 and json.loads(body)['error']=='idempotency_key_reused',(kind,status,body)
            stale=dict(payload,idempotency_key='http_stale_fixture_0002')
            status,body=save(stale); assert status==409 and json.loads(body)['error']=='version_conflict',(kind,status,body)
        db=sqlite3.connect(dbpath)
        for table in ('tbl_owner_store_catalog_audit','tbl_owner_store_catalog_receipts',
                      'tbl_owner_genetic_catalog_audit','tbl_owner_genetic_catalog_receipts'):
            assert db.execute('SELECT COUNT(*) FROM '+table).fetchone()[0]==1,table
        db.close()
        print('PASS: disposable HTTP owner/anonymous/non-owner, origin, both catalog saves, replay, stale conflict and audit/receipts')
    finally:
        server.terminate(); server.wait(timeout=5)
