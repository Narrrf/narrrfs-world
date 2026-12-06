"""Disposable localhost HTTP security tests; never use the real local DB."""
import json, os, socket, sqlite3, subprocess, tempfile, time, uuid
from http.client import HTTPConnection
from pathlib import Path
from contextlib import closing

root = Path(__file__).resolve().parent
php = Path('C:/xampp-server/php/php.exe')
sodium_probe=subprocess.run([str(php),'-r',"echo extension_loaded('sodium')?'1':'0';"],check=True,capture_output=True,text=True)
sodium_args=[] if sodium_probe.stdout.strip()=='1' else ['-d','extension=php_sodium.dll']
with tempfile.TemporaryDirectory(prefix='holder-preview-http-') as name:
    temp = Path(name); db = temp/'fixture.sqlite'
    with closing(sqlite3.connect(db)) as con:
        con.executescript((root/'db/migrations/20261206_holder_wallet_links_preview_v1.sql').read_text(encoding='utf-8'))
    config = temp/'config.php'; config.write_text("<?php return ['enabled'=>true,'db_path'=>'"+db.as_posix()+"'];", encoding='utf-8')
    sessions=temp/'sessions'; sessions.mkdir(); sid=uuid.uuid4().hex; user='1999999999999999999'
    seed="session_save_path($argv[1]);session_id($argv[2]);session_start();$_SESSION=['discord_id'=>$argv[3],'auth_provenance'=>'discord_oauth_v1','narrrfs_admin_auth_issued_at'=>time(),'narrrfs_admin_auth_last_seen_at'=>time(),'narrrfs_admin_auth_expires_at'=>time()+43200];session_write_close();"
    subprocess.run([str(php),'-r',seed,str(sessions),sid,user],check=True,capture_output=True)
    with socket.socket() as sock: sock.bind(('127.0.0.1',0)); port=sock.getsockname()[1]
    env=os.environ.copy(); env['NARRRFS_MOUSE_MISSIONS_PREVIEW_CONFIG']=str(config); env['NARRRFS_ADMIN_DISCORD_IDS']=user; env['NARRRFS_OWNER_PLAYER_PROFILE_READ_ENABLED']='1'
    log=(temp/'log').open('wb')
    server=subprocess.Popen([str(php),*sodium_args,'-d',f'session.save_path={sessions}','-S',f'127.0.0.1:{port}','-t',str(root)],env=env,stdout=log,stderr=log,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
    def request(method='GET', payload=None, session=None, token=None, origin='http://localhost',host='localhost',path='/api/user/holder-wallet-preview-v1.php'):
        c=HTTPConnection('127.0.0.1',port,timeout=10); headers={'Host':host,'Origin':origin}
        if session: headers['Cookie']='PHPSESSID='+session
        if token: headers['X-CSRF-Token']=token
        body=json.dumps(payload) if payload is not None else None
        if body: headers['Content-Type']='application/json'
        c.request(method,path,body,headers); r=c.getresponse(); code=r.status; data=json.loads(r.read()); c.close(); return code,data
    checks=0
    def verify(ok,label):
        global checks
        checks+=1
        if not ok: raise AssertionError(label)
    try:
        for _ in range(100):
            try: request(); break
            except OSError: time.sleep(.05)
        verify(request()[0]==401,'anonymous denied')
        verify(request(session=sid,host='narrrfs.world')[0]==503,'non-local host denied')
        status,data=request(session=sid); verify(status==200 and data['wallets']==[],'signed-in empty status')
        token=data['csrf_token']; wallet='11111111111111111111111111111111'
        verify(request('POST',{'action':'challenge','wallet':wallet},sid)[0]==403,'csrf required')
        verify(request('POST',{'action':'challenge','wallet':wallet},sid,token,origin='https://invalid.example')[0]==403,'foreign origin denied')
        status,data=request('POST',{'action':'challenge','wallet':wallet},sid,token); verify(status==200 and 'Nonce:' in data['result']['message'],'challenge issued')
        verify(request('POST',{'action':'challenge','wallet':wallet},sid,token)[0]==403,'csrf single use')
        token=request(session=sid)[1]['csrf_token']
        status,data=request('POST',{'action':'link','wallet':wallet,'message':data['result']['message'],'signature':'0'*128},sid,token)
        verify(status==409 and data['error']=='wallet_proof_rejected','forged signature denied')
        with closing(sqlite3.connect(db)) as con: verify(con.execute('SELECT COUNT(*) FROM tbl_holder_wallet_links_v1').fetchone()[0]==0,'forgery did not write link')
        # Generate an ephemeral keypair and independently sign the server's challenge.
        gen="require $argv[1];$p=sodium_crypto_sign_keypair();echo json_encode(['wallet'=>fixture_base58(sodium_crypto_sign_publickey($p)),'secret'=>bin2hex(sodium_crypto_sign_secretkey($p))]);"
        generated=subprocess.run([str(php),*sodium_args,'-r',gen,str(root/'test-holder-wallet-proof-v1.php')],check=True,capture_output=True,text=True)
        keys=json.loads(generated.stdout.splitlines()[-1]); wallet=keys['wallet']
        token=request(session=sid)[1]['csrf_token']; status,data=request('POST',{'action':'challenge','wallet':wallet},sid,token)
        verify(status==200,'valid wallet challenge'); message=data['result']['message']
        signer="echo bin2hex(sodium_crypto_sign_detached($argv[1],hex2bin($argv[2])));"
        signature=subprocess.run([str(php),*sodium_args,'-r',signer,message,keys['secret']],check=True,capture_output=True,text=True).stdout
        token=request(session=sid)[1]['csrf_token']; status,data=request('POST',{'action':'link','wallet':wallet,'message':message,'signature':signature},sid,token)
        verify(status==200 and data.get('result',{}).get('action')=='linked','valid signed link: HTTP '+str(status)+' '+str(data.get('error','')))
        status,data=request(session=sid); verify(status==200 and len(data['wallets'])==1 and data['wallets'][0]['wallet']==wallet,'only own link returned')
        token=data['csrf_token']; verify(request('POST',{'action':'link','wallet':wallet,'message':message,'signature':signature},sid,token)[0]==409,'signed challenge cannot replay')
        print(f'PASS holder preview HTTP: {checks} checks; temporary DB and synthetic session only.')
    finally:
        server.terminate(); server.wait(timeout=10); log.close()
