"""Run only against a fresh disposable loopback PostgreSQL cluster and PHP fixture servers."""

import argparse
import concurrent.futures
import hashlib
import hmac
import http.client
import json
import os
from pathlib import Path
import re
import secrets
import socket
import subprocess
import tempfile
import time


HERE = Path(__file__).resolve().parent
DB = 'li_stage5_setup_fixture'
TOOLS = ('php', 'initdb', 'postgres', 'pg_ctl', 'psql')
ENV = {k: os.environ[k] for k in ('PATH', 'PHPRC', 'LD_LIBRARY_PATH', 'LANG') if k in os.environ}
ENV.update(PGCONNECT_TIMEOUT='2')


def check(condition, label):
    if not condition:
        raise RuntimeError(label)
    print('PASS:', label, flush=True)


def run(*args, env=ENV, input_data=None, allow_error=False):
    result = subprocess.run(args, env=env, input=input_data, text=True, capture_output=True, timeout=30)
    if result.returncode and not allow_error:
        # Do not print command arguments, output or environment (can include ephemeral values).
        raise RuntimeError(f'{args[0]} exited {result.returncode}')
    return result


def free_port():
    with socket.socket() as listener:
        listener.bind(('127.0.0.1', 0))
        return listener.getsockname()[1]


def wait_for(fn, label):
    for _ in range(100):
        if fn():
            return
        time.sleep(0.025)
    raise RuntimeError(label)


def rehearse(root, browser_path):
    pgport = free_port()
    data = root / 'db'
    admin = secrets.token_hex(24)
    passwords = {role: secrets.token_hex(24) for role in ('setup_issuer', 'setup_exchange')}
    key = secrets.token_hex(32)
    pg = None
    web = []
    (root / 'pg-password').write_text(admin + '\n')
    run('initdb', '-D', str(data), '-U', 'fixture_admin', '--auth=scram-sha-256',
        '--pwfile', str(root / 'pg-password'), '--no-locale', '--encoding=UTF8')
    (root / 'pg-password').unlink()

    def sql(query, *, database=DB, role='fixture_admin', check_error=True):
        password = admin if role == 'fixture_admin' else passwords[role]
        return run('psql', '-X', '-h', '127.0.0.1', '-p', str(pgport), '-U', role,
                   '-d', database, '-Atq', '-v', 'ON_ERROR_STOP=1',
                   env=dict(ENV, PGPASSWORD=password), input_data=query, allow_error=not check_error)

    def child(*args, env=ENV, stdin=subprocess.DEVNULL):
        return subprocess.Popen(args, env=env, stdin=stdin, stdout=subprocess.DEVNULL,
                                stderr=subprocess.DEVNULL, text=True)

    def php_env(role):
        return dict(ENV, LI_SETUP_FIXTURE='1', LI_SETUP_PGPORT=str(pgport),
                    LI_SETUP_PG_PASSWORD=passwords[role], LI_SETUP_FIXTURE_KEY=key)

    def issue(case):
        php = 'require $argv[1]; echo fixtureIssue($argv[2]) ?? "";'
        return run('php', '-d', 'display_errors=0', '-r', php, '--', str(HERE / 'proof.php'), case,
                   env=php_env('setup_issuer')).stdout

    def request(port, path, method='GET', payload=None, origin=None, headers=None):
        connection = http.client.HTTPConnection('127.0.0.1', port, timeout=5)
        h = dict(headers or {})
        if payload is not None:
            h.update({'Content-Type': 'application/json', 'Origin': origin or f'http://127.0.0.1:{port}'})
        try:
            connection.request(method, path, body=None if payload is None else json.dumps(payload), headers=h)
            r = connection.getresponse()
            return r.status, dict(r.getheaders()), r.read()
        finally:
            connection.close()

    def post(port, proof):
        return request(port, '/setup/exchange', 'POST', {'proof': proof})

    def start_web(enabled):
        port = free_port()
        # Empty docroot means the fixture source cannot be served as static files.
        empty = root / 'empty'
        empty.mkdir(exist_ok=True)
        env = dict(php_env('setup_exchange'), LI_SETUP_FIXTURE=str(int(enabled)),
                   LI_SETUP_FIXTURE_HOST=f'127.0.0.1:{port}')
        web.append(child('php', '-d', 'display_errors=0', '-S', f'127.0.0.1:{port}',
                         '-t', str(empty), str(HERE / 'router.php'), env=env))

        def ready():
            try:
                return request(port, '/setup')[0] == (200 if enabled else 404)
            except OSError:
                return False

        wait_for(ready, 'fixture web server did not start')
        return port

    def counts():
        return sql('SELECT count(*), count(consumed_at), '
                   '(SELECT count(*) FROM setup_fixture.context) FROM setup_fixture.proof;').stdout.strip()

    try:
        pg = child('postgres', '-D', str(data), '-h', '127.0.0.1', '-p', str(pgport),
                   '-k', '', '-c', 'statement_timeout=10000', '-c', 'log_min_error_statement=panic')
        wait_for(lambda: sql('SELECT 1;', database='postgres', check_error=False).returncode == 0,
                 'fresh PostgreSQL did not start')
        print(run('postgres', '--version').stdout.strip())
        print(run('php', '-v').stdout.splitlines()[0])
        sql(f'CREATE DATABASE {DB};', database='postgres')
        sql((HERE / 'schema.sql').read_text())
        sql('\n'.join(f"ALTER ROLE {role} PASSWORD '{value}';" for role, value in passwords.items()))
        sql("""
            INSERT INTO setup_fixture.approval
            SELECT id, 1, 'recipient-' || id, 5, approved, verified, held, identity_kind
            FROM (VALUES
              ('new', true, true, false, 'new'), ('race', true, true, false, 'new'),
              ('rollback', true, true, false, 'new'), ('expired', true, true, false, 'new'),
              ('browser', true, true, false, 'new'),
              ('revised', true, true, false, 'new'), ('recipient', true, true, false, 'new'),
              ('plan', true, true, false, 'new'), ('held-later', true, true, false, 'new'),
              ('pending', false, true, false, 'new'), ('unverified', true, false, false, 'new'),
              ('held', true, true, true, 'new'), ('existing', true, true, false, 'existing'),
              ('suspended', true, true, false, 'suspended'), ('platform', true, true, false, 'platform')
            ) AS x(id, approved, verified, held, identity_kind);
        """)
        port = start_web(True)
        other = start_web(True)
        off = start_web(False)
        check(all(not issue(c) for c in ('pending', 'unverified', 'held', 'existing', 'suspended', 'platform', 'missing'))
              and counts() == '0|0|0', 'Only a currently eligible new manager can receive a proof')
        token = issue('new')
        check(bool(re.fullmatch('[0-9a-f]{64}', token)) and not issue('new') and counts() == '1|0|0',
              'Issuer creates one proof for each approved revision')
        page = request(port, '/setup')
        check(page[0] == 200 and page[1].get('Cache-Control') == 'no-store' and
              'Set-Cookie' not in page[1] and token.encode() not in page[2] and counts() == '1|0|0',
              'Opening setup is read-only, renders no proof and issues no session cookie')
        check(request(off, '/setup')[0] == 404 and post(off, token)[0] == 404 and
              request(port, '/setup', headers={'Host': 'unrelated.invalid'})[0] == 404 and
              request(port, '/setup/exchange', 'POST', {'proof': token}, origin='http://unrelated.invalid')[0] == 403 and
              request(port, '/setup/exchange', 'POST', {'proof': token}, headers={'Cookie': 'session=fixture'})[0] == 403 and
              counts() == '1|0|0', 'Disabled, foreign host/origin and cookie-bearing requests cannot consume')
        check(request(port, '/setup/exchange', 'POST', {'proof': token, 'application_id': 'race'})[0] == 400 and
              request(port, '/setup/exchange', 'POST', {'proof': 'x' * 300})[0] == 400 and
              counts() == '1|0|0', 'Payload cannot override application or smuggle extra fields')
        status, headers, body = post(port, token)
        context = json.loads(body)['setup_context'] if status == 200 else ''
        check(status == 200 and bool(re.fullmatch('[0-9a-f]{64}', context)) and 'Set-Cookie' not in headers and
              counts() == '1|1|1' and request(port, '/platform/dashboard')[0] == 404,
              'Confirmed exchange grants only a restricted setup context, without normal login')
        hashes = sql('SELECT digest FROM setup_fixture.proof UNION ALL SELECT digest FROM setup_fixture.context;').stdout.splitlines()
        check(set(hashes) == {hmac.new(key.encode(), (purpose + ':' + value).encode(), hashlib.sha256).hexdigest()
                         for purpose, value in [('new-lab-manager-setup-v1', token),
                                                ('restricted-setup-context-v1', context)]} and
              all(raw not in hashes for raw in (token, context)) and
              post(port, token)[0] == 403 and post(port, context)[0] == 403 and counts() == '1|1|1',
              'Purpose-separated digests only; consumed proof and context cannot exchange again')
        changes = {
            'expired': "UPDATE setup_fixture.proof SET expires_at=clock_timestamp() WHERE application_id='expired';",
            'revised': "UPDATE setup_fixture.approval SET revision=2 WHERE id='revised';",
            'recipient': "UPDATE setup_fixture.approval SET revision=2, recipient_ref='different' WHERE id='recipient';",
            'plan': "UPDATE setup_fixture.approval SET revision=2, plan_revision=6 WHERE id='plan';",
            'held-later': "UPDATE setup_fixture.approval SET revision=2, held=true WHERE id='held-later';",
        }
        for case, query in changes.items():
            stale = issue(case)
            sql(query)
            check(bool(stale) and post(port, stale)[0] == 403 and counts().endswith('|1|1'),
                  f'Exchange rechecks authoritative binding: {case}')
        check(sql("UPDATE setup_fixture.approval SET revision=1 WHERE id='revised';",
                  check_error=False).returncode != 0 and
              sql("UPDATE setup_fixture.approval SET held=false WHERE id='held-later';",
                  check_error=False).returncode != 0,
              'An old approval revision cannot be restored or changed in place')
        check(sql('SELECT * FROM setup_fixture.proof;', role='setup_exchange', check_error=False).returncode != 0 and
              sql("SELECT setup_fixture.issue('new', repeat('a', 64));", role='setup_exchange', check_error=False).returncode != 0 and
              sql("SELECT setup_fixture.exchange(repeat('a', 64), repeat('b', 64));", role='setup_issuer',
                  check_error=False).returncode != 0, 'Database roles cannot read proofs or use each other’s function')
        rollback = issue('rollback')
        sql("""
            CREATE FUNCTION setup_fixture.reject_context() RETURNS trigger LANGUAGE plpgsql AS
            $$ BEGIN RAISE EXCEPTION 'synthetic write fault'; END; $$;
            CREATE TRIGGER fixture_fault BEFORE INSERT ON setup_fixture.context
            FOR EACH ROW EXECUTE FUNCTION setup_fixture.reject_context();
        """)
        check(post(port, rollback)[0] == 503 and counts().endswith('|1|1'),
              'A context write failure rolls back proof consumption')
        sql('DROP TRIGGER fixture_fault ON setup_fixture.context;')
        check(post(port, rollback)[0] == 200 and counts().endswith('|2|2'),
              'After rollback, the valid proof can be retried once')
        race = issue('race')
        lock = child('psql', '-Xq', '-h', '127.0.0.1', '-p', str(pgport), '-U', 'fixture_admin',
                     '-d', DB, env=dict(ENV, PGPASSWORD=admin, PGAPPNAME='setup-fixture-lock'),
                     stdin=subprocess.PIPE)
        try:
            lock.stdin.write("BEGIN; SELECT id FROM setup_fixture.approval WHERE id='race' FOR UPDATE;\n")
            lock.stdin.flush()
            wait_for(lambda: sql("SELECT count(*) FROM pg_stat_activity WHERE application_name='setup-fixture-lock'"
                                 " AND state='idle in transaction';").stdout.strip() == '1', 'lock not acquired')
            with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
                attempts = [pool.submit(post, bind, race) for bind in (port, other)]
                try:
                    wait_for(lambda: sql("SELECT count(*) FROM pg_stat_activity WHERE usename='setup_exchange'"
                                         " AND wait_event_type='Lock';").stdout.strip() == '2',
                             'two concurrent lock waiters not observed')
                finally:
                    lock.stdin.write('COMMIT;\n')
                    lock.stdin.flush()
                observed = [attempt.result()[0] for attempt in attempts]
            check(sorted(observed) == [200, 403] and counts().endswith('|3|3'),
                  'Two observed concurrent exchanges produce exactly one restricted context')
        finally:
            lock.stdin.close()
            lock.wait(timeout=5)
        check(sql("SELECT count(*) FROM information_schema.tables WHERE table_schema='setup_fixture'"
                  " AND table_name IN ('approval','proof','context');").stdout.strip() == '3' and
              sql("SELECT count(*) FROM information_schema.tables WHERE table_schema NOT IN "
                  "('setup_fixture','information_schema','pg_catalog');").stdout.strip() == '0',
              'No IAM, membership, or subscription tables exist in the rehearsal database')
        run('pg_ctl', '-D', str(data), '-m', 'fast', '-w', 'stop')
        pg.wait(timeout=5)
        pg = child('postgres', '-D', str(data), '-h', '127.0.0.1', '-p', str(pgport),
                   '-k', '', '-c', 'statement_timeout=10000', '-c', 'log_min_error_statement=panic')
        wait_for(lambda: sql('SELECT 1;', check_error=False).returncode == 0, 'PostgreSQL restart failed')
        check(post(port, token)[0] == 403 and post(other, race)[0] == 403 and counts().endswith('|3|3'),
              'Restart preserves the consumed proofs and cannot create a second context')
        if browser_path:
            browser_proof = issue('browser')
            # Use stdin; never put the proof in the browser runner's environment or command arguments.
            browser_env = {k: v for k, v in ENV.items() if k != 'LD_LIBRARY_PATH'}
            build = run('node', str(HERE / 'browser.cjs'), str(port), browser_path,
                        env=browser_env, input_data=browser_proof).stdout.strip()
            check(bool(re.fullmatch(r'[0-9.]+', build)) and counts().endswith('|4|4'),
                  f'Chromium {build}, mobile width: fragment stays local, click exchanges once, no new login')
    finally:
        for proc in web:
            proc.terminate()
            proc.wait(timeout=5)
        if pg is not None:
            run('pg_ctl', '-D', str(data), '-m', 'fast', '-w', 'stop', allow_error=True)
            pg.wait(timeout=5)


if __name__ == '__main__':
    import shutil
    missing = [tool for tool in TOOLS if shutil.which(tool) is None]
    if missing:
        raise SystemExit('Missing fixture tools: ' + ', '.join(missing))
    cli = argparse.ArgumentParser(description=__doc__)
    cli.add_argument('--chromium', type=lambda value: str(Path(value).resolve()))
    args = cli.parse_args()
    with tempfile.TemporaryDirectory(prefix='li-stage5-setup-') as directory:
        rehearse(Path(directory), args.chromium)
