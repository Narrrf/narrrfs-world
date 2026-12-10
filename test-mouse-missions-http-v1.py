"""Isolated HTTP/security/race tests. Never use Apache sessions or source DB writes."""
import base64
import concurrent.futures
import hashlib
from http.client import HTTPConnection
from contextlib import closing
import json
import os
from pathlib import Path
import shutil
import socket
import sqlite3
import subprocess
import tempfile
import time
import uuid

ROOT = Path(__file__).resolve().parent
PHP = Path('C:/xampp-server/php/php.exe')
SOURCE = Path(os.environ['NARRRFS_TEST_DB_SOURCE'])
OWNER = '1999999999999999999'
NONOWNER = '1888888888888888888'
checks = 0

def verify(ok, message):
    global checks
    checks += 1
    if not ok:
        raise AssertionError(message)

with tempfile.TemporaryDirectory(prefix='mouse-missions-http-') as temporary:
    temp = Path(temporary)
    dbfile = temp / 'sandbox.sqlite'
    shutil.copyfile(SOURCE, dbfile)
    # The source may have a calibrated Band-6 first world. HTTP authorization,
    # replay and race tests need one explicit starter fixture, not live tuning.
    seed_config = subprocess.run([str(PHP), '-r',
        "require $argv[1];$c=mm_default_level('Alien Planet');$c['active']=true;echo mm_json($c);",
        str(ROOT / 'api/lib/mouse-missions-v1.php')], check=True, capture_output=True, text=True)
    starter_config = json.loads(seed_config.stdout)
    with closing(sqlite3.connect(dbfile)) as fixture:
        fixture.execute('DELETE FROM tbl_mouse_mission_outbox')
        fixture.executescript('DELETE FROM tbl_mouse_mission_mouse_locks; DELETE FROM tbl_mouse_mission_item_locks; DELETE FROM tbl_mouse_mission_receipts; DELETE FROM tbl_mouse_mission_runs; DELETE FROM tbl_mouse_mission_audit;')
        fixture.execute("DELETE FROM tbl_user_scores WHERE user_id=? AND game='mouse_missions'", (OWNER,))
        fixture.execute("DELETE FROM tbl_score_adjustments WHERE user_id=? AND reason LIKE 'Mouse Mission%'", (OWNER,))
        fixture.execute("UPDATE tbl_mouse_mission_levels SET config_json=? WHERE background='Alien Planet'", (json.dumps(starter_config),))
        fixture.commit()
    config = temp / 'config.php'
    config.write_text("<?php return ['enabled'=>true,'db_path'=>'" + dbfile.as_posix() + "'];", encoding='utf-8')
    sessions = temp / 'sessions'
    sessions.mkdir()
    seed = "session_save_path($argv[1]);session_id($argv[2]);session_start();$_SESSION=['discord_id'=>$argv[3],'auth_provenance'=>'discord_oauth_v1','narrrfs_admin_auth_issued_at'=>time(),'narrrfs_admin_auth_last_seen_at'=>time(),'narrrfs_admin_auth_expires_at'=>time()+43200];session_write_close();"
    owner_session, nonowner_session = uuid.uuid4().hex, uuid.uuid4().hex
    for session, actor in [(owner_session, OWNER), (nonowner_session, NONOWNER)]:
        subprocess.run([str(PHP), '-r', seed, str(sessions), session, actor], check=True, capture_output=True)
    with socket.socket() as listener:
        listener.bind(('127.0.0.1', 0))
        port = listener.getsockname()[1]
    env = os.environ.copy()
    outbox_secret=uuid.uuid4().hex+uuid.uuid4().hex
    env.update(NARRRFS_MOUSE_MISSIONS_PREVIEW_CONFIG=str(config), NARRRFS_ADMIN_DISCORD_IDS=OWNER, NARRRFS_OWNER_SHELL_ENABLED='1', NARRRFS_MOUSE_MISSIONS_NOTIFICATIONS_ENABLED='1', NARRRFS_MOUSE_MISSIONS_OUTBOX_SECRET=outbox_secret)
    log = (temp / 'server.log').open('wb')
    process = subprocess.Popen([str(PHP), '-d', f'session.save_path={sessions}', '-S', f'127.0.0.1:{port}', '-t', str(ROOT)], env=env, stdout=log, stderr=log, creationflags=getattr(subprocess, 'CREATE_NO_WINDOW', 0))

    def http(path, method='GET', payload=None, session=None, token=None, origin='http://localhost', content_type='application/json', raw=None, host='localhost', authorization=None):
        connection = HTTPConnection('127.0.0.1', port, timeout=30)
        headers = {'Host': host, 'Origin': origin}
        if session:
            headers['Cookie'] = f'PHPSESSID={session}'
        if token:
            headers['X-CSRF-Token'] = token
        if authorization:
            headers['Authorization']=authorization
        body = raw if raw is not None else (json.dumps(payload) if payload is not None else None)
        if body is not None:
            headers['Content-Type'] = content_type
        connection.request(method, path, body=body, headers=headers)
        response = connection.getresponse()
        status, data = response.status, response.read()
        connection.close()
        try:
            data = json.loads(data)
        except ValueError:
            data = data.decode('utf-8', errors='replace')
        return status, data

    try:
        for _ in range(100):
            try:
                http('/public/mouse-missions.html')
                break
            except OSError:
                time.sleep(.05)
        player = '/api/user/mouse-missions.php'
        owner = '/api/owner-control/v1/mouse-missions.php'
        index = '/owner-control/v1/index.php'
        mission_link = 'href="/owner-control/v1/mouse-missions.php"'
        verify(http(index)[0] == 401, 'anonymous shell cannot see mission entry')
        verify(http(index, session=nonowner_session)[0] == 403, 'non-owner shell remains denied')
        status, shell = http(index, session=owner_session)
        verify(status == 200 and shell.count(mission_link) == 1 and 'LOCAL ALPHA' in shell, 'owner has one labeled Mission Foundry entry')
        status, shell = http(index, session=owner_session, host='narrrfs.world')
        verify(status == 200 and mission_link not in shell, 'production hostname cannot advertise local mission link')
        config.write_text("<?php return ['enabled'=>false,'db_path'=>'" + dbfile.as_posix() + "'];", encoding='utf-8')
        status, shell = http(index, session=owner_session)
        verify(status == 200 and mission_link not in shell, 'disabled preview leaves shell usable without entry link')
        verify(http('/owner-control/v1/mouse-missions.php', session=owner_session)[0] == 503, 'disabled preview cannot be entered directly')
        config.write_text("<?php return ['enabled'=>true,'db_path'=>'" + dbfile.as_posix() + "'];", encoding='utf-8')
        verify(http(player)[0] == 401, 'anonymous holder denied')
        verify(http(owner)[0] == 401, 'anonymous owner denied')
        verify(http(owner, session=nonowner_session)[0] == 403, 'non-owner denied')
        verify(http(player, host='narrrfs.world')[0] == 503, 'production hostname cannot enable preview')
        status,community=http('/api/user/mouse-mission-stats.php')
        verify(status==200 and community['data']['stats']['expeditions']==0,'public aggregate endpoint is read-only and available without login')
        verify(http('/api/discord/mouse-missions-outbox.php','POST',dict(action='lease'))[0]==401,'bot outbox requires bearer credential')
        verify(http('/api/discord/mouse-missions-outbox.php','POST',dict(action='lease'),authorization='Bearer '+'x'*32)[0]==401,'wrong bot credential rejected')
        # Exercise the new one-hour token lifetime without starting a mission.
        age_csrf = "session_save_path($argv[1]);session_id($argv[2]);session_start();$_SESSION['mouse_missions_csrf_holder']['at']=time()-(int)$argv[3];session_write_close();"
        for token_age, expected in [(600, 422), (3601, 403)]:
            issued = http(player, session=owner_session)[1]
            subprocess.run([str(PHP), '-r', age_csrf, str(sessions), owner_session, str(token_age)], check=True, capture_output=True)
            status, _ = http(player, 'POST', dict(action='invalid_fixture_action'), owner_session, issued['csrf_token'])
            verify(status == expected, f'CSRF age {token_age}: valid token reaches input validation; expired token rejected')
        status, loaded = http(player, session=owner_session)
        verify(status == 200 and len(loaded['data']['mice']) == 5, 'session holder owns five named mice')
        verify(len(loaded['data']['levels']) == 47, 'background catalog from snapshot')
        level = loaded['data']['levels'][0]
        depart = dict(action='depart', idempotency_key=uuid.uuid4().hex, level_id=level['level_id'], version=level['version'], days=1, tokens=['preview-mouse-1'], equipment=[])
        verify(http(player, 'POST', depart, owner_session)[0] == 403, 'missing csrf denied')
        verify(http(player, 'POST', depart, owner_session, loaded['csrf_token'], origin='https://invalid.example')[0] == 403, 'foreign origin denied')
        status, started = http(player, 'POST', depart, owner_session, loaded['csrf_token'])
        verify(status == 200, 'valid holder departure')
        run = started['result']['run_id']
        verify(http(player, 'POST', depart, owner_session, loaded['csrf_token'])[0] == 403, 'one-time csrf cannot replay')
        loaded = http(player, session=owner_session)[1]
        verify(http(player, 'POST', depart, owner_session, loaded['csrf_token'])[1]['result']['replayed'], 'fresh csrf safely replays same departure')
        loaded = http(player, session=owner_session)[1]
        changed = dict(depart, days=2)
        verify(http(player, 'POST', changed, owner_session, loaded['csrf_token'])[0] == 409, 'changed-payload replay refused')
        loaded = http(player, session=owner_session)[1]
        verify(loaded['data']['runs'][0]['reward'] is None, 'future outcome hidden over HTTP')
        status, completed = http(player, 'POST', dict(action='preview_complete', run_id=run, idempotency_key=uuid.uuid4().hex), owner_session, loaded['csrf_token'])
        verify(status == 200, 'explicit local-only completion')
        loaded = http(player, session=owner_session)[1]
        status, claimed = http(player, 'POST', dict(action='claim', run_id=run, idempotency_key=uuid.uuid4().hex), owner_session, loaded['csrf_token'])
        verify(status == 200 and claimed['result']['state'] == 'claimed', 'HTTP claim delivered')
        community=http('/api/user/mouse-mission-stats.php')[1]['data']
        verify(community['stats']['returned']==1 and community['stats']['claimed']==1,'community stats reflect real completed and claimed states')
        verify(OWNER not in json.dumps(community) and 'wallet' not in json.dumps(community),'public stats exclude account IDs and wallets')
        status,notification=http('/api/discord/mouse-missions-outbox.php','POST',dict(action='lease',targets=['personal']),authorization='Bearer '+outbox_secret)
        verify(status==200 and len(notification['result']['batch'])==1,'authenticated notifier discovers completed return')
        verify(notification['result']['batch'][0]['reward_claimed'] is True,'notification payload distinguishes credited loot')
        status, own = http(owner, session=owner_session)
        verify(status == 200 and len(own['levels']) == 47, 'owner reads configuration')
        level = own['levels'][0]
        config_data = json.loads(level['config_json'])
        verify(http(owner+'?mode=simulate','POST',dict(config=config_data,background='Alien Planet'),owner_session)[0] == 403, 'simulation requires csrf')
        token = http(owner+'?mode=csrf','POST',dict(action='simulate'),owner_session)[1]['csrf_token']
        with closing(sqlite3.connect(dbfile)) as fixture:
            before_simulation = fixture.execute('SELECT COUNT(*) FROM tbl_mouse_mission_audit').fetchone()[0]
        status, simulation = http(owner+'?mode=simulate','POST',dict(config=config_data,background='Alien Planet'),owner_session,token)
        verify(status == 200 and len(simulation.get('simulations', [])) == 5, 'owner simulation reaches five archetypes')
        with closing(sqlite3.connect(dbfile)) as fixture:
            verify(fixture.execute('SELECT COUNT(*) FROM tbl_mouse_mission_audit').fetchone()[0] == before_simulation, 'simulation creates no mutation audit')
        config_data['recall_cost'] = 5500
        save = dict(action='save_level', level_id=level['level_id'], version=level['version'], config=config_data, idempotency_key=uuid.uuid4().hex)
        verify(http(owner+'?mode=save','POST',save,owner_session)[0] == 403, 'owner writes require csrf')
        token = http(owner+'?mode=csrf','POST',dict(action='save'),owner_session)[1]['csrf_token']
        verify(http(owner+'?mode=save','POST',save,owner_session,token)[0] == 200, 'owner save succeeds')
        token = http(owner+'?mode=csrf','POST',dict(action='save'),owner_session)[1]['csrf_token']
        verify(http(owner+'?mode=save','POST',save,owner_session,token)[1]['result']['replayed'], 'owner save receipt replay')
        token = http(owner+'?mode=csrf','POST',dict(action='save'),owner_session)[1]['csrf_token']
        save['idempotency_key'] = uuid.uuid4().hex
        verify(http(owner+'?mode=save','POST',save,owner_session,token)[0] == 409, 'stale owner edit conflicts')
        token = http(owner+'?mode=csrf','POST',dict(action='upload'),owner_session)[1]['csrf_token']
        boundary = 'mission-test-boundary'
        raw = f'--{boundary}\r\nContent-Disposition: form-data; name="image"; filename="bad.svg"\r\nContent-Type: image/svg+xml\r\n\r\n<svg/>\r\n--{boundary}--\r\n'.encode()
        verify(http(owner+'?mode=upload','POST',session=owner_session,token=token,content_type='multipart/form-data; boundary='+boundary,raw=raw)[0] == 422, 'executable SVG rejected')
        token = http(owner+'?mode=csrf','POST',dict(action='upload'),owner_session)[1]['csrf_token']
        png=base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a0c0AAAAASUVORK5CYII=')
        raw=f'--{boundary}\r\nContent-Disposition: form-data; name="image"; filename="scenery.png"\r\nContent-Type: image/png\r\n\r\n'.encode()+png+f'\r\n--{boundary}--\r\n'.encode()
        status,upload=http(owner+'?mode=upload','POST',session=owner_session,token=token,content_type='multipart/form-data; boundary='+boundary,raw=raw)
        verify(status==200 and upload['image_path'].endswith('.png'),'valid artwork upload')
        uploaded=(ROOT/'public'/upload['image_path']).resolve()
        verify(uploaded.is_relative_to((ROOT/'public/img/mouse-missions/uploads').resolve()) and uploaded.is_file(),'upload confined to media directory')
        uploaded.unlink()
        verify(http('/owner-control/v1/mouse-missions.php',session=owner_session)[0] == 200, 'owner HTML served')
        # Six independent PHP processes contend for one crew, released together.
        # A DB transaction, not a JS runtime lock, decides the sole departure.
        barrier = temp / 'go'
        level_version = http(owner,session=owner_session)[1]['levels'][0]['version']
        jobs=[]
        for i in range(6):
            request = dict(depart, idempotency_key=uuid.uuid4().hex, version=level_version, tokens=['preview-mouse-2'])
            jobs.append(subprocess.Popen([str(PHP), str(ROOT/'test-mouse-missions-v1.php'), '--worker', str(dbfile), json.dumps(request), str(barrier)],stdout=subprocess.PIPE,stderr=subprocess.PIPE,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0)))
        barrier.write_text('go')
        results=[]
        for job in jobs:
            stdout, stderr=job.communicate(timeout=40)
            verify(job.returncode==0 and not stderr, 'race worker clean')
            results.append(json.loads(stdout))
        verify(sum('run_id' in r for r in results)==1, 'six-process race has one departure')
        verify(sum(r.get('error')=='mouse_unavailable' for r in results)==5, 'five conflicting departures rejected')
        with closing(sqlite3.connect(dbfile)) as db:
            verify(db.execute("SELECT COUNT(*) FROM tbl_mouse_mission_mouse_locks WHERE token_id='preview-mouse-2'").fetchone()[0]==1,'one durable crew lock')
            verify(db.execute("SELECT COUNT(*) FROM tbl_score_adjustments WHERE user_id=? AND reason LIKE 'Mouse Mission departure%';",(OWNER,)).fetchone()[0]==2,'only two legitimate entry debits')
            verify(db.execute('PRAGMA integrity_check').fetchone()[0]=='ok','HTTP/race fixture integrity')
            race_run=next(r['run_id'] for r in results if 'run_id' in r)
            db.execute('UPDATE tbl_mouse_mission_runs SET ready_at=? WHERE run_id=?',(int(time.time())-1,race_run))
            db.commit()
        barrier.unlink()
        jobs=[]
        for i in range(6):
            request=dict(action='claim',run_id=race_run,idempotency_key=uuid.uuid4().hex)
            jobs.append(subprocess.Popen([str(PHP),str(ROOT/'test-mouse-missions-v1.php'),'--worker',str(dbfile),json.dumps(request),str(barrier)],stdout=subprocess.PIPE,stderr=subprocess.PIPE,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0)))
        barrier.write_text('go')
        results=[]
        for job in jobs:
            stdout,stderr=job.communicate(timeout=40)
            verify(job.returncode==0 and not stderr,'claim race worker clean')
            results.append(json.loads(stdout))
        verify(sum(r.get('state')=='claimed' for r in results)==1,'concurrent claims credit once')
        verify(sum(r.get('error')=='mission_already_closed' for r in results)==5,'five claim replays with new keys rejected')
        with closing(sqlite3.connect(dbfile)) as db:
            verify(db.execute('SELECT COUNT(*) FROM tbl_score_adjustments WHERE reason=?',('Mouse Mission reward #'+race_run,)).fetchone()[0]==1,'one reward adjustment under concurrent claims')
        print(f'PASS Mouse Missions HTTP/security/concurrency: {checks} checks; six-process barrier race.')
    finally:
        process.terminate()
        process.wait(timeout=10)
        log.close()
