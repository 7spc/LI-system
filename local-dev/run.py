#!/usr/bin/env python3
"""Persistent Docker pilot with isolated disposable verification runs."""
import argparse
import base64
import contextlib
import json
import os
from pathlib import Path
import re
import secrets
import signal
import socket
import subprocess
import tempfile
import time
from threading import Thread

from inbox import INBOX, build_server
from gateway import build_gateway
from mobile import pair_code
import durable

ROOT = Path(__file__).resolve().parent.parent
BACKEND = ROOT / 'backend'
FIXTURE = ROOT / 'tests/verification/laboratory-approval'
OUTER = 'http://127.0.0.1:8090'
DB = 'li_browser_pilot_test'
SHELL_ENV = {k: os.environ[k] for k in ('PATH', 'PHPRC', 'PHP_INI_SCAN_DIR', 'LD_LIBRARY_PATH', 'LANG', 'HOME') if k in os.environ}
FLAGS = ('GEOGRAPHY_PILOT_ENABLED', 'AUDIT_PILOT_ENABLED', 'TEAM_PILOT_ENABLED', 'DASHBOARD_PILOT_ENABLED', 'INTAKE_PILOT_ENABLED', 'WORKSPACE_DIRECTORY_ENABLED', 'EMAIL_CONFIRMATION_ENABLED', 'REVIEW_QUEUE_ENABLED', 'APPROVAL_PILOT_ENABLED',
         'EVIDENCE_PILOT_ENABLED', 'MANAGER_SETUP_PILOT_ENABLED',
         'MANAGER_ACTIVATION_PILOT_ENABLED', 'EXISTING_MANAGER_ACTIVATION_PILOT_ENABLED')
STATE_BASENAME = 'li-local-owner-' + str(os.getuid())


def cmd(*args, env=SHELL_ENV, text=None, capture=False):
    return subprocess.run(args, cwd=BACKEND, env=env, input=text, text=True,
                          stdout=subprocess.PIPE if capture else None, check=True, timeout=540 if args[0]=="node" else 150).stdout


def mode600(path, data):
    with os.fdopen(os.open(path, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600), 'w') as f:
        f.write(data)


def state_path():
    return Path(tempfile.gettempdir()) / STATE_BASENAME


def private_state():
    f = state_path()
    fd = os.open(f, os.O_RDONLY | os.O_NOFOLLOW)
    with os.fdopen(fd) as handle:
        info = os.fstat(handle.fileno())
        if info.st_uid != os.getuid() or (info.st_mode & 0o077):
            raise RuntimeError('Unexpected local file ownership or permissions.')
        return json.load(handle)


def current_code(seed):
    value = cmd('php', '-r', 'require "vendor/autoload.php"; '
                'echo (new PragmaRX\\Google2FA\\Google2FA)->getCurrentOtp(trim(stream_get_contents(STDIN)));',
                text=seed, capture=True).strip()
    if not re.fullmatch('[0-9]{6}', value):
        raise RuntimeError('Temporary code generation failed.')
    return value


def operator_callbacks(fixture, owner, app, mailbox):
    state = durable.read(mailbox)
    messages = state['messages']
    tickets = state['tickets']
    staff = state['staff']

    def call(*args):
        result = subprocess.run(('php', str(FIXTURE / 'browser-fixture.php'), *args),
            cwd=BACKEND, env=owner, capture_output=True, text=True, timeout=15, check=True)
        return json.loads(result.stdout)

    def account():
        return 200, {'email': fixture['reviewer'], 'password': fixture['password'], 'issuer': fixture['issuer']}

    def collect():
        try:
            if len(messages) < 25:
                mail = call('collect')['message']
                if mail is not None:
                    case = mail['case']
                    if not re.fullmatch('[0-7][0-9A-HJKMNP-TV-Z]{25}', case):
                        raise ValueError('Invalid reference')
                    messages[case] = {'case': case, 'applicant': mail['applicant'], 'name': mail['name'],
                        'confirmation': OUTER + '/registration/email-confirmation#' + mail['fragment']}
                    durable.store(mailbox, state)
            updates = call('progress')
            return 200, {'items': [dict(item, **updates.get(item['case'], {}))
                                   for item in reversed(messages.values())]}
        except (subprocess.SubprocessError, ValueError, KeyError):
            return 503, {'error': 'تعذّر تحديث الرسائل حالياً.'}

    def code():
        try:
            value = current_code(fixture['totp'])
        except (RuntimeError, subprocess.SubprocessError):
            return 503, {'error':'ما كدرنا نولّد الرمز حالياً. تأكد إن الخادم شغّال.'}
        return 200, {'code': value, 'remaining': 30 - int(time.time()) % 30}

    def setup(case):
        if case not in messages:
            return 404, {'error':'حدّث الرسائل واختر طلباً أولاً.'}
        if case in tickets:
            return 200, {'url':tickets[case]}
        try:
            ticket = call('ticket', case)
            if 'rejected' in ticket:
                return 409, {'error':'رُفض الطلب. السبب هو ' + ticket['rejected']}
            fragment = ticket['fragment']
            if not isinstance(fragment, str) or not fragment.startswith('case=' + case + '&'):
                raise ValueError('Invalid localhost link')
        except (subprocess.SubprocessError, ValueError, KeyError):
            return 409, {'error':'رابط الإعداد مو جاهز. أكمل الموافقة واختيار الباقة من الداشبورد أولاً.'}
        tickets[case] = OUTER + '/registration/manager-setup#' + fragment
        durable.store(mailbox, state)
        return 200, {'url': tickets[case]}


    def team():
        try:
            data = call('team')
            for invitation in list(staff):
                if invitation not in data['live']:
                    del staff[invitation]
            item = data['mail']
            if item is not None:
                fragment = item.pop('fragment')
                if not re.fullmatch(r'organization_id=[0-7][0-9A-HJKMNP-TV-Z]{25}&token=[a-f0-9]{64}', fragment, re.I):
                    raise ValueError('Invalid invitation')
                item['url'] = OUTER + '/invitation#' + fragment
                staff[item['id']] = item
            durable.store(mailbox, state)
            return 200, {'items': list(reversed(staff.values()))}
        except (subprocess.SubprocessError, ValueError, KeyError):
            return 503, {'error': 'تعذّر تحديث دعوات الفريق.'}

    def recovery():
        try:
            result = subprocess.run(('php', str(FIXTURE/'recovery-mail.php')), cwd=BACKEND, env=app,
                                    capture_output=True, text=True, timeout=20, check=True)
            return 200, json.loads(result.stdout)
        except (subprocess.SubprocessError, ValueError):
            return 503, {'error':'تعذّر جلب رسائل الاستعادة.'}

    return account, code, collect, setup, team, recovery


def local_info(kind):
    try:
        s = private_state()
    except FileNotFoundError:
        raise SystemExit('Local server not ready. Start it and wait for LOCAL READY.')
    f = s['fixture']
    if kind == 'account':
        print('LOCAL TEST ACCOUNT (private sandbox)')
        print('Sign-in URL:', OUTER + '/platform/sign-in')
        print('Email:', f['reviewer'])
        print('Password:', f['password'])
        print('Licence issuer reference for the review form:', f['issuer'])
        print('Generate a fresh temporary MFA code separately: CODE.cmd')
    elif kind == 'code':
        code = current_code(f['totp'])
        print('Current 6-digit local test code:', code)
        print('Seconds until it changes:', 30 - int(time.time()) % 30)
        print('If already used, wait for the next 30-second window.')
    elif kind == 'pair':
        print('LI Care USB pairing code:', pair_code(s['mobile_seed'], int(time.time() // 120)))
        print('Single use. A new code is available every two minutes.')
    elif kind == 'inbox':
        print(INBOX + '/#' + s['operator_token'])
    elif kind == 'setup':
        print('Open the private inbox with OPEN-INBOX.cmd and select the submitted laboratory.')


def serve(docker, verify=False, check_intake=False):
    if docker and os.environ.get('LI_LOCAL_CONTAINER') != '1':
        raise SystemExit('Container mode is only allowed through the localhost Compose service.')
    p = state_path()
    if p.exists() and not docker:
        raise SystemExit('Server state already exists. Stop the running copy first.')
    if not (BACKEND / 'vendor/autoload.php').is_file():
        raise SystemExit('Laravel packages are missing. Run composer install in backend first.')
    os.umask(0o077)
    for port in (8090, 8091):
        with socket.socket() as available:
            available.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
            try:
                available.bind(('127.0.0.1', port))
            except OSError:
                raise SystemExit(f'Port {port} is already in use. Stop the other local service first.')
    with tempfile.TemporaryDirectory(prefix='li-localhost-') as folder:
        folder = Path(folder)
        persistent = docker and not verify and not check_intake
        root = Path('/var/lib/li/pilot') if persistent else folder/'scratch'
        with durable.locked(root) as (home, existing):
            if docker:
                p.unlink(missing_ok=True)
            run_instance(home, existing, docker, verify, check_intake, p, folder)
        if check_intake:
            from snapshot import clone
            clone(root, folder/'backup')
            clone(folder/'backup', folder/'restored', restore=True)
            print('PASS 17 cold PG17 copy, checksum and restore into new storage',flush=True)
            with durable.locked(folder/'restored') as (home, existing):
                if not existing:
                    raise RuntimeError('Missing restart data')
                run_instance(home, True, docker, False, True, p, folder)


def run_instance(home, existing, docker, verify, check_intake, p, folder):
    pgdata = home/'pg'
    config = home/'instance.json'
    if existing:
        saved = durable.read(config)
        if saved['schema'] != 13:
            raise RuntimeError('Unsupported pilot version. Existing files preserved.')
        pw, runtime_pw = saved['pg'], saved['runtime']
        app_key, match_key = saved['app'], saved['match']
    else:
        pw, runtime_pw = secrets.token_hex(24), secrets.token_hex(24)
        app_key = 'base64:' + base64.b64encode(secrets.token_bytes(32)).decode()
        match_key = base64.b64encode(secrets.token_bytes(32)).decode()
        passfile = folder/'pgpw'
        mode600(passfile, pw + '\n')
        cmd('initdb', '-D', str(pgdata), '-U', 'fixture_admin', '--no-locale', '--encoding=UTF8',
            '--auth=scram-sha-256', '--pwfile', str(passfile), capture=True)
        passfile.unlink()
    with socket.socket() as bound:
        bound.bind(('127.0.0.1', 0))
        pg_port = str(bound.getsockname()[1])
    def start(data):
        cmd('pg_ctl', '-D', str(data), '-l', str(folder/'postgres.log'), '-w', '-o',
            f"-h 127.0.0.1 -p {pg_port} -k '' -c timezone=UTC -c log_min_error_statement=panic",
            'start', capture=True)
    start(pgdata)
    pg_cli = ('psql', '-XAtq', '-h', '127.0.0.1', '-p', pg_port, '-U', 'fixture_admin', '-v', 'ON_ERROR_STOP=1')
    penv = dict(SHELL_ENV, PGPASSWORD=pw)
    env = dict(SHELL_ENV, APP_ENV='testing', APP_DEBUG='false', APP_URL=OUTER, FRONTEND_URL=OUTER,
               APP_KEY=app_key,
               DB_CONNECTION='pgsql', DB_HOST='127.0.0.1', DB_PORT=pg_port, DB_DATABASE=DB, DB_SSLMODE='disable',
               MAIL_MAILER='array', MAIL_FROM_ADDRESS='local@example.test', CACHE_STORE='database', SESSION_DRIVER='database', SESSION_SECURE_COOKIE='false',
               LI_WEB_REALM_SEPARATION_ENABLED='true', LOG_CHANNEL='stderr',
               LABORATORY_EVIDENCE_MATCHING_KEY=match_key,
               **{'LABORATORY_' + x:'true' for x in FLAGS})
    owner = dict(env, DB_USERNAME='fixture_admin', DB_PASSWORD=pw)
    app = dict(env, DB_USERNAME='li_app', DB_PASSWORD=runtime_pw)
    if verify and os.environ.get("LI_TEST_RENDERER"):
        app["LI_TEST_RENDERER"] = os.environ["LI_TEST_RENDERER"]
    parallel = verify and not docker and os.name == "posix"
    if parallel:
        app["PHP_CLI_SERVER_WORKERS"] = "3"
    server = None
    inbox_server = None
    inbox_thread = None
    gateway = None
    gateway_thread = None
    control = None
    state_created = False
    try:
        if existing:
            fixture = saved['fixture']
            cmd('php','artisan','migrate','--force','--no-interaction',env=owner,capture=True)
            cmd(*pg_cli, '-d', DB, env=penv, text='SELECT 1 FROM lab_registration.current_plans LIMIT 1;', capture=True)
        else:
            cmd(*pg_cli, '-d', 'postgres', env=penv, text=f"CREATE DATABASE {DB};\n"
                f"CREATE ROLE li_app LOGIN PASSWORD '{runtime_pw}' NOSUPERUSER NOBYPASSRLS NOCREATEDB NOCREATEROLE;\n")
            cmd('php', 'artisan', 'migrate', '--force', '--no-interaction', env=owner, capture=True)
            cmd(*pg_cli, '-d', DB, '-f', str(ROOT / 'scripts/database/grant_runtime.sql'), env=penv)
            cmd(*pg_cli, '-d', DB, '-f', str(FIXTURE / 'browser-grants.sql'), env=penv)
            fixture = json.loads(cmd('php', str(FIXTURE / 'browser-fixture.php'), 'start', env=owner, capture=True))
            durable.store(config, {'schema':13,'pg':pw,'runtime':runtime_pw,'app':app_key,'match':match_key,'fixture':fixture})
            durable.store(home/'inbox.json', {'messages':{},'tickets':{},'staff':{}})
            cmd('pg_ctl','-D',str(pgdata),'-w','-m','fast','stop',capture=True)
            home = home.rename(home.parent/'live')
            pgdata = home/'pg'
            start(pgdata)
        cmd(*pg_cli, '-d', DB, env=penv, text=(
            'GRANT EXECUTE ON FUNCTION lab_registration.correct_intake(text,text,text,text,text,text,text,text,integer,integer) TO li_app; '
            'GRANT SELECT ON lab_registration.live_portal TO li_app; '
            'GRANT EXECUTE ON FUNCTION lab_registration.publish_portal(text,bigint,bigint,integer,jsonb) TO li_app;'))
        cmd(*pg_cli, '-d', DB, '-f', str(FIXTURE / 'phase-one.sql'), env=penv)
        # Requires the subscription helpers and phase-one directory.
        cmd('php', 'artisan', 'migrate', '--path=database/lis/migrations', '--force',
            '--no-interaction', env=owner, capture=True)
        # Validate the actual runtime connection before starting any HTTP listener.
        cmd('psql', '-XAtq', '-h', '127.0.0.1', '-p', pg_port, '-U', 'li_app',
            '-v', 'ON_ERROR_STOP=1', '-d', DB, '-f', str(ROOT / 'scripts/database/lis_runtime_boundary.sql'),
            env=dict(SHELL_ENV, PGPASSWORD=runtime_pw))
        if (home/'restored43').is_file():
            cmd(*pg_cli, '-d', DB, env=penv, text='DELETE FROM public.sessions;', capture=True)
            (home/'restored43').unlink()
        if check_intake and existing:
            count=cmd(*pg_cli,'-d',DB,env=penv,text='SELECT count(*) FROM public.sessions;',capture=True)
            if count.strip()!='0':
                raise RuntimeError('Restored sessions must be empty')
            state = durable.read(home/'inbox.json')
            if len(state['messages']) != 2 or len(state['tickets']) != 1:
                raise RuntimeError('Restart failed to restore the test inbox.')
            result = cmd(*pg_cli, '-d', DB, env=penv, capture=True,
                         text="SELECT count(*) FROM lab_registration.current_plans WHERE code='gold' AND details->>'slots'='900';")
            if result.strip() != '1':
                raise RuntimeError('Restart failed to restore the test subscription.')
            cmd('php','-r',r'''require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$row = Illuminate\Support\Facades\DB::table("lab_registration.portal_support")->first();
$data = json_decode(Illuminate\Support\Facades\Crypt::decryptString($row->payload), true);
if ($data["message"] !== "Test local support") exit(2);
''',env=owner,capture=True)
            print('PASS database restart, retained plan, inbox and encrypted support. INTAKE CHECK COMPLETE',flush=True)
            return
        # The only network listener beyond this container is the explicit host-loopback mapping.
        host = '0.0.0.0' if docker else '127.0.0.1'
        with socket.socket() as listener:
            listener.bind(('127.0.0.1', 0))
            port = listener.getsockname()[1]
        server = subprocess.Popen(('php', '-S', '127.0.0.1:' + str(port), '-t', 'public', 'tests/Support/router.php'),
                                  cwd=BACKEND, env=app, start_new_session=parallel)
        with contextlib.suppress(OSError):
            for _ in range(100):
                if server.poll() is not None:
                    break
                try:
                    with socket.create_connection(('127.0.0.1', port), timeout=.2):
                        break
                except OSError:
                    time.sleep(.08)
        if server.poll() is not None:
            raise RuntimeError('Laravel failed to bind localhost.')
        key = secrets.token_urlsafe(32)
        gate = secrets.token_urlsafe(32)
        mobile_seed = secrets.token_urlsafe(32)
        gateway = build_gateway((host, 8090), port, gate, mobile_seed)
        gateway_thread = Thread(target=gateway.serve_forever, daemon=True)
        gateway_thread.start()
        inbox_server = build_server((host, 8091), key, gate, *operator_callbacks(fixture, owner, app, home/'inbox.json'))
        inbox_thread = Thread(target=inbox_server.serve_forever, daemon=True)
        inbox_thread.start()
        if (docker and not verify) or check_intake:
            import control43
            params=(gateway, inbox_server, server, (*pg_cli,'-d',DB), penv,
                                      dict(SHELL_ENV, PGPASSWORD=runtime_pw), home)
            if check_intake:
                probe=control43.commands(*params)
            else:
                control=control43.start(*params)
        mode600(p, json.dumps({'fixture':fixture, 'operator_token':key,'mobile_seed':mobile_seed}))
        state_created = True
        if not check_intake:
            print('LOCAL READY:', 'open the private inbox first', flush=True)
            print('Double-click OPEN-INBOX.cmd for the local browser inbox.', flush=True)
        if check_intake:
            from verify_intake import run_checks
            run_checks(key)
            cmd(*pg_cli, "-d", DB, "-f", str(FIXTURE/"isolation44.sql"),env=penv)
            print("PASS two-lab QC and task visibility and QC write isolation",flush=True)
            import native44
            native44.check(mobile_seed)
            state=json.loads(probe('status'))
            if probe('ping')!='ok' or not state['isolation'] or not state['sessions'] or len(state['devices'])!=1:
                raise RuntimeError('Missing operator state')
            handle=state['sessions'].split('|')[0]
            if probe('session '+handle)!='1' or probe('device all')!='1':
                raise RuntimeError('Revocation failed')
            after=json.loads(probe('status'))
            if after['devices'] or handle in after['sessions'] or 'local.revoke.device.all' not in after['audit']:
                raise RuntimeError('Stale operator state')
            print('PASS 17 health, runtime isolation guard, session and Android revocation, audit',flush=True)
        elif verify:
            test_env = dict(SHELL_ENV, PLAYWRIGHT_PATH=str(BACKEND / 'tests/browser/node_modules/playwright'))
            for name in ('TMPDIR', 'PLAYWRIGHT_BROWSERS_PATH', 'LAB_CHROMIUM_PATH'):
                if name in os.environ:
                    test_env[name] = os.environ[name]
            from verify_renewals import verify_runner
            verify_runner(cmd, pg_cli, penv, folder, ROOT / 'local-dev/inbox-smoke.cjs', test_env)
        else:
            server.wait()
    finally:
        if control is not None:
            control.shutdown()
            control.server_close()
        if gateway is not None:
            if gateway_thread is not None and gateway_thread.is_alive():
                gateway.shutdown()
            gateway.server_close()
        if state_created:
            p.unlink(missing_ok=True)
        if inbox_server is not None:
            if inbox_thread is not None and inbox_thread.is_alive():
                inbox_server.shutdown()
                inbox_thread.join(timeout=5)
            inbox_server.server_close()
        if server is not None and server.poll() is None:
            if parallel:
                os.killpg(server.pid, signal.SIGTERM)
            else:
                server.terminate()
            try:
                server.wait(timeout=8)
            except subprocess.TimeoutExpired:
                server.kill()
                server.wait()
        cmd('pg_ctl', '-D', str(pgdata), '-w', '-m', 'fast', 'stop', capture=True)


if __name__ == '__main__':
    ap = argparse.ArgumentParser(description=__doc__)
    ap.add_argument('action', choices=('serve','account','code','setup','inbox','pair'))
    ap.add_argument('--container', action='store_true')
    ap.add_argument('--verify', action='store_true')
    ap.add_argument('--check-intake', action='store_true')
    a = ap.parse_args()
    if a.action == 'serve':
        signal.signal(signal.SIGTERM, lambda *_: (_ for _ in ()).throw(KeyboardInterrupt()))
        try:
            serve(a.container, a.verify, a.check_intake)
        except KeyboardInterrupt:
            pass
    else:
        local_info(a.action)
