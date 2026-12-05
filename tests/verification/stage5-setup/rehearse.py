"""Run only against a fresh disposable loopback PostgreSQL cluster and PHP fixture servers."""

import argparse
import base64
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
        sql((HERE / 'enrollment.sql').read_text())
        sql((HERE / 'activation.sql').read_text())
        sql((HERE / 'existing-manager.sql').read_text())
        sql('\n'.join(f"ALTER ROLE {role} PASSWORD '{value}';" for role, value in passwords.items()))
        sql("""
            INSERT INTO setup_fixture.approval
            SELECT id, 1, 'recipient-' || id, 5, approved, verified, held, identity_kind
            FROM (VALUES
              ('new', true, true, false, 'new'), ('race', true, true, false, 'new'),
              ('rollback', true, true, false, 'new'), ('expired', true, true, false, 'new'),
              ('browser', true, true, false, 'new'),
              ('activate-revoked', true, true, false, 'new'),
              ('activate-unknown-plan', true, true, false, 'new'),
              ('enroll', true, true, false, 'new'), ('locked', true, true, false, 'new'),
              ('enroll-revoked', true, true, false, 'new'), ('enroll-expired', true, true, false, 'new'),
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
                  " AND table_name IN ('approval','proof','context','enrollment','activation_plan',"
                  "'lab_manager','subscription_start','activation_audit','existing_identity',"
                  "'ordinary_session','existing_attempt','existing_confirmation');").stdout.strip() == '12' and
              sql("SELECT count(*) FROM information_schema.tables WHERE table_schema NOT IN "
                  "('setup_fixture','information_schema','pg_catalog');").stdout.strip() == '0',
              'All tables are in the isolated fixture, not Laravel IAM or billing')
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
            check(bool(re.fullmatch(r'[0-9.]+', build)) and counts().endswith('|4|4') and
                  sql('SELECT count(*) FROM setup_fixture.enrollment WHERE verified_at IS NOT NULL;').stdout.strip() == '1'
                  and sql("SELECT count(*) FROM setup_fixture.subscription_start WHERE application_id='browser';"
                          ).stdout.strip() == '1',
                  f'Chromium {build}, mobile width: lost activation reply retries once, still no normal login')

        def endpoint(bind, action, payload):
            return request(bind, '/setup/' + action, 'POST', payload)

        def exchange(case):
            proof = issue(case)
            status, _, body = post(port, proof)
            check(status == 200, 'Synthetic case exchanges successfully: ' + case)
            return json.loads(body)['setup_context']

        def totp(seed, step):
            raw = hmac.new(base64.b32decode(seed), step.to_bytes(8, 'big'), hashlib.sha1).digest()
            offset = raw[-1] & 15
            return str((int.from_bytes(raw[offset:offset + 4], 'big') & 0x7fffffff) % 1000000).zfill(6)

        def start_enrollment(binding):
            status, headers, body = endpoint(port, 'password', {'context': binding, 'password': password})
            return status, headers, json.loads(body)['authenticator_key'] if status == 200 else ''

        def submit_factor(binding, code, bind=port):
            return endpoint(bind, 'factor', {'context': binding, 'code': code})

        def context_state(case):
            return sql("SELECT attempts, verified_at IS NOT NULL FROM setup_fixture.enrollment "
                       "JOIN setup_fixture.context ON digest=context_digest "
                       f"WHERE application_id='{case}';").stdout.strip()

        def activate(key, bind=port):
            return endpoint(bind, 'activate', {'context': key})

        def activation_counts(case):
            # Cases are constants from the synthetic seed above, never user input.
            return sql(f"""
                SELECT
                  (SELECT count(*) FROM setup_fixture.lab_manager WHERE application_id='{case}'),
                  (SELECT count(*) FROM setup_fixture.subscription_start WHERE application_id='{case}'),
                  (SELECT count(*) FROM setup_fixture.activation_audit WHERE application_id='{case}');
            """).stdout.strip()

        def activation_record(case):
            return sql(f"""
                SELECT m.granted_at=s.started_at AND s.started_at=a.event_at,
                       m.approval_revision, m.recipient_ref, s.plan_revision, s.tier, s.period
                FROM setup_fixture.lab_manager m JOIN setup_fixture.subscription_start s USING (application_id)
                JOIN setup_fixture.activation_audit a USING (application_id) WHERE application_id='{case}';
            """).stdout.strip()

        def verified_context(case):
            key = exchange(case)
            status, _, secret = start_enrollment(key)
            check(status == 200 and submit_factor(key, totp(secret, int(time.time()) // 30))[0] == 200,
                  'Server verifies enrollment: ' + case)
            return key

        reference = run('php', '-r',
                        'require $argv[1]; echo fixtureTotp("12345678901234567890", 1);',
                        '--', str(HERE / 'enrollment.php')).stdout
        check(reference == '287082', 'Six-digit verifier matches RFC 6238 SHA-1 vector suffix at t=59')
        password = secrets.token_urlsafe(24)
        sql("UPDATE setup_fixture.approval SET revision=2, plan_revision=99 WHERE id='activate-unknown-plan';")
        binding = exchange('enroll')
        check(endpoint(port, 'password', {'context': binding, 'password': 'short'})[0] == 403 and
              submit_factor(binding, '123456')[0] == 403 and
              start_enrollment(token)[0] == 403 and context_state('enroll') == '',
              'No MFA before password, weak password denied, proof is not a restricted context')
        status, headers, seed = start_enrollment(binding)
        check(status == 200 and bool(re.fullmatch('[A-Z2-7]{32}', seed)) and 'Set-Cookie' not in headers and
              context_state('enroll') == '0|f' and start_enrollment(binding)[0] == 403,
              'Password creates one unverified enrollment and cannot be overwritten')
        stored = sql("SELECT password_hash, sealed_seed FROM setup_fixture.enrollment "
                     "JOIN setup_fixture.context ON digest=context_digest WHERE application_id='enroll';").stdout.strip()
        stored_hash, cipher = stored.split('|')
        verified_password = run('php', '-r',
                                '$input=json_decode(file_get_contents("php://stdin"),true);'
                                'echo password_verify($input[0],$input[1])?"ok":"bad";',
                                input_data=json.dumps([password, stored_hash])).stdout
        check(stored_hash.startswith('$argon2id$') and verified_password == 'ok' and
              len(cipher) == 120 and base64.b32decode(seed).hex() not in cipher,
              'Database stores an Argon2id hash and encrypted seed, not the raw values')
        check(sql('SELECT sealed_seed FROM setup_fixture.enrollment;', role='setup_exchange', check_error=False).returncode != 0 and
              sql("SELECT setup_fixture.reserve_factor_attempt(repeat('a', 64));",
                  role='setup_issuer', check_error=False).returncode != 0,
              'Enrollment secrets are not table-readable by runtime and issuer cannot advance enrollment')
        check(activate(binding)[0] == 403 and activate(token)[0] == 403 and activation_counts('enroll') == '0|0|0',
              'Password-only or setup proof cannot grant access or start an entitlement')
        check(endpoint(port, 'factor', {'context': binding, 'code': '123456', 'setup_verified': True})[0] == 400 and
              context_state('enroll') == '0|f', 'A client cannot submit its own setup assurance')
        step = int(time.time()) // 30
        rejected = next(str(i).zfill(6) for i in range(10) if str(i).zfill(6) not in
                        {totp(seed, step + offset) for offset in range(-2, 3)})
        check(submit_factor(binding, rejected)[0] == 403 and context_state('enroll') == '1|f',
              'A wrong authenticator code consumes one attempt but does not set verification')
        live_code = totp(seed, int(time.time()) // 30)
        with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
            replies = [f.result() for f in [pool.submit(submit_factor, binding, live_code, addr)
                                            for addr in (port, other)]]
        check(sorted(reply[0] for reply in replies) == [200, 403] and
              context_state('enroll') == '2|t' and submit_factor(binding, live_code)[0] == 403 and
              request(port, '/platform/dashboard')[0] == 404,
              'Correct authenticator code marks setup once across two requests and never opens normal access')

        check(activation_counts('enroll') == '0|0|0' and request(port, '/setup/activate')[0] == 404 and
              activate(binding, off)[0] == 404 and activation_counts('enroll') == '0|0|0',
              'MFA completion alone, GET and disabled activation leave all rows untouched')
        check(endpoint(port, 'activate', {'context': binding, 'plan_revision': 6, 'started_at': '2099-01-01'})[0] == 400 and
              endpoint(port, 'activate', {'context': binding, 'verified': True})[0] == 400 and
              activation_counts('enroll') == '0|0|0', 'Activation takes no plan, timestamp or assurance from the client')
        check(sql('SELECT * FROM setup_fixture.lab_manager;', role='setup_exchange', check_error=False).returncode != 0 and
              sql("SELECT * FROM setup_fixture.activate_lab(repeat('a', 64));",
                  role='setup_issuer', check_error=False).returncode != 0,
              'Exchange role cannot read activation rows directly and issuer cannot activate')

        sql("""
            CREATE FUNCTION setup_fixture.reject_activation_audit() RETURNS trigger LANGUAGE plpgsql
            AS $$ BEGIN RAISE EXCEPTION 'synthetic audit failure'; END; $$;
            CREATE TRIGGER fixture_audit_fault BEFORE INSERT ON setup_fixture.activation_audit
            FOR EACH ROW EXECUTE FUNCTION setup_fixture.reject_activation_audit();
        """)
        check(activate(binding)[0] == 503 and activation_counts('enroll') == '0|0|0'
              and context_state('enroll') == '2|t',
              'Audit failure rolls back both access and subscription without invalidating setup')
        sql('DROP TRIGGER fixture_audit_fault ON setup_fixture.activation_audit;')

        lock_activation = child('psql', '-Xq', '-h', '127.0.0.1', '-p', str(pgport), '-U', 'fixture_admin',
                                 '-d', DB, env=dict(ENV, PGPASSWORD=admin, PGAPPNAME='fixture-activation-lock'),
                                 stdin=subprocess.PIPE)
        try:
            lock_activation.stdin.write("BEGIN; SELECT id FROM setup_fixture.approval WHERE id='enroll' FOR UPDATE;\n")
            lock_activation.stdin.flush()
            wait_for(lambda: sql("SELECT count(*) FROM pg_stat_activity WHERE application_name='fixture-activation-lock'"
                                 " AND state='idle in transaction';").stdout.strip() == '1',
                     'activation barrier lock not acquired')
            with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
                jobs = [pool.submit(activate, binding, addr) for addr in (port, other)]
                try:
                    wait_for(lambda: sql("SELECT count(*) FROM pg_stat_activity WHERE usename='setup_exchange'"
                                         " AND wait_event_type='Lock';").stdout.strip() == '2',
                             'two activation lock waiters not observed')
                finally:
                    lock_activation.stdin.write('COMMIT;\n')
                    lock_activation.stdin.flush()
                answers = [job.result() for job in jobs]
        finally:
            lock_activation.stdin.close()
            lock_activation.wait(timeout=5)

        check([answer[0] for answer in answers] == [200, 200] and answers[0][2] == answers[1][2]
              and activation_counts('enroll') == '1|1|1',
              'Two observed concurrent activation requests commit one membership, start and audit')
        committed = answers[0][2]
        result = json.loads(committed)['activation']
        check(result['chosen_plan_revision'] == 5 and result['tier'] == 'gold' and result['period'] == 'yearly'
              and activation_record('enroll') == 't|1|recipient-enroll|5|gold|yearly'
              and 'Set-Cookie' not in answers[0][1],
              'The three timestamps match and the approved Gold yearly revision is preserved')

        unknown = verified_context('activate-unknown-plan')
        check(activate(unknown)[0] == 403 and activation_counts('activate-unknown-plan') == '0|0|0',
              'Missing authoritative plan cannot start a subscription')
        removed = verified_context('activate-revoked')
        sql("UPDATE setup_fixture.approval SET revision=2, held=true WHERE id='activate-revoked';")
        check(activate(removed)[0] == 403 and activation_counts('activate-revoked') == '0|0|0',
              'A hold imposed after complete setup prevents activation')
        locked = exchange('locked')
        status, _, locked_seed = start_enrollment(locked)
        step = int(time.time()) // 30
        invalid = next(str(i).zfill(6) for i in range(10) if str(i).zfill(6) not in
                       {totp(locked_seed, step + offset) for offset in range(-2, 3)})
        outcomes = [submit_factor(locked, invalid)[0] for _ in range(5)]
        check(status == 200 and outcomes == [403] * 5 and
              submit_factor(locked, totp(locked_seed, int(time.time()) // 30))[0] == 403 and
              context_state('locked') == '5|f', 'Five failed attempts stop even a later correct code')

        for case, query in {
            'enroll-revoked': "UPDATE setup_fixture.approval SET revision=2, held=true WHERE id='enroll-revoked';",
            'enroll-expired': "UPDATE setup_fixture.context SET expires_at=clock_timestamp() WHERE application_id='enroll-expired';",
        }.items():
            previous = exchange(case)
            status, _, previous_seed = start_enrollment(previous)
            sql(query)
            check(status == 200 and submit_factor(previous, totp(previous_seed, int(time.time()) // 30))[0] == 403 and
                  context_state(case) == '0|f', 'Correct code fails for invalidated setup: ' + case)
        run('pg_ctl', '-D', str(data), '-m', 'fast', '-w', 'stop')
        pg.wait(timeout=5)
        pg = child('postgres', '-D', str(data), '-h', '127.0.0.1', '-p', str(pgport),
                   '-k', '', '-c', 'statement_timeout=10000', '-c', 'log_min_error_statement=panic')
        wait_for(lambda: sql('SELECT 1;', check_error=False).returncode == 0, 'enrollment restart failed')
        check(context_state('enroll') == '2|t' and context_state('locked') == '5|f' and
              start_enrollment(binding)[0] == 403 and
              submit_factor(locked, totp(locked_seed, int(time.time()) // 30))[0] == 403,
              'Database restart preserves completed enrollment and exhausted attempts')
        retry = activate(binding)
        check(retry[0] == 200 and retry[2] == committed and activation_counts('enroll') == '1|1|1',
              'After a database restart, retry returns the exact original subscription start')
        sql("UPDATE setup_fixture.approval SET revision=2, plan_revision=6 WHERE id='enroll';")
        replacement = verified_context('enroll')
        check(activate(binding)[0] == 403 and activate(replacement)[0] == 403 and
              activation_record('enroll') == 't|1|recipient-enroll|5|gold|yearly' and
              activation_counts('enroll') == '1|1|1',
              'A fresh revision cannot replace or rediscover the previous subscription')

        sql("""
            INSERT INTO setup_fixture.approval VALUES
                ('first-lab', 1, 'manager-a', 6, true, true, false, 'existing'),
                ('second-lab', 1, 'manager-a', 5, true, true, false, 'existing'),
                ('third-lab', 1, 'manager-a', 6, true, true, false, 'existing'),
                ('other-second', 1, 'manager-b', 6, true, true, false, 'existing'),
                ('platform-second', 1, 'manager-platform', 6, true, true, false, 'existing');
            INSERT INTO setup_fixture.lab_manager
                (application_id, approval_revision, recipient_ref, granted_at, authority)
            VALUES ('first-lab', 1, 'manager-a', '2026-01-01 12:00:00+00', 'existing_manager');
            INSERT INTO setup_fixture.subscription_start
            VALUES ('first-lab', 6, 'silver', 'monthly', '2026-01-01 12:00:00+00');
            INSERT INTO setup_fixture.activation_audit
            VALUES ('first-lab', '2026-01-01 12:00:00+00', 'fixture_lab_activated');
        """)

        def seed_manager(manager, platform=False):
            # Take only synthetic seed/password over stdin and serialize encrypted material for the fixture DB.
            seed = secrets.token_hex(20)
            script = """require $argv[1]; require $argv[2];
                $input=json_decode(file_get_contents("php://stdin"),true);
                $n=random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
                echo json_encode([
                  password_hash($input[1], PASSWORD_ARGON2ID),
                  bin2hex($n.sodium_crypto_aead_xchacha20poly1305_ietf_encrypt(
                    hex2bin($input[2]), $input[0], $n, existingFixtureKey()))
                ]);"""
            hashed, sealed = json.loads(run(
                'php', '-r', script, '--', str(HERE / 'proof.php'), str(HERE / 'existing-manager.php'),
                env=php_env('setup_issuer'), input_data=json.dumps([manager, secrets.token_urlsafe(24), seed]),
            ).stdout)
            sql(f"INSERT INTO setup_fixture.existing_identity VALUES "
                f"('{manager}', true, {str(platform).lower()}, 2, '{hashed}', '{sealed}');")
            return base64.b32encode(bytes.fromhex(seed)).decode()

        def new_session(manager, version=2, duration='15 minutes', revoked=False):
            raw = secrets.token_hex(32)
            digest = hmac.new(key.encode(), ('ordinary-fixture-session-v1:' + raw).encode(), hashlib.sha256).hexdigest()
            sql(f"INSERT INTO setup_fixture.ordinary_session VALUES "
                f"('{digest}', '{manager}', {version}, clock_timestamp()+interval '{duration}', {str(revoked).lower()});")
            return raw

        def link_existing(session, application, code, bind=port, **extra):
            return request(bind, '/setup/existing/activate', 'POST',
                           {'application': application, 'code': code, **extra},
                           headers={'Authorization': 'Bearer ' + session} if session is not None else None)

        def existing_snapshot():
            return sql("""
                SELECT jsonb_build_array(to_jsonb(i), to_jsonb(m), to_jsonb(s), to_jsonb(a))
                  FROM setup_fixture.existing_identity i
                  JOIN setup_fixture.lab_manager m ON m.recipient_ref=i.id
                  JOIN setup_fixture.subscription_start s USING (application_id)
                  JOIN setup_fixture.activation_audit a USING (application_id)
                 WHERE i.id='manager-a' AND m.application_id='first-lab';
            """).stdout.strip()

        seed_a = seed_manager('manager-a')
        seed_b = seed_manager('manager-b')
        seed_platform = seed_manager('manager-platform', True)
        session_a = new_session('manager-a')
        session_a_other = new_session('manager-a')
        session_b = new_session('manager-b')
        expired_a = new_session('manager-a', duration='-1 second')
        stale_a = new_session('manager-a', version=1)
        revoked_a = new_session('manager-a', revoked=True)
        platform_session = new_session('manager-platform')
        original = existing_snapshot()
        check(bool(original) and not issue('second-lab') and activation_counts('second-lab') == '0|0|0',
              'Existing manager uses no invitation or new-identity setup proof')
        code = totp(seed_a, int(time.time()) // 30)
        check(link_existing(None, 'second-lab', code)[0] == 403 and
              link_existing(binding, 'second-lab', code)[0] == 403 and
              link_existing(session_a, 'second-lab', code, off)[0] == 404 and
              link_existing(session_a, 'second-lab', code, identity='manager-a')[0] == 400 and
              activation_counts('second-lab') == '0|0|0',
              'Second-lab activation requires a live fixture session, never a setup proof or client identity')
        check(all(link_existing(s, 'second-lab', code)[0] == 403 for s in (expired_a, stale_a, revoked_a)) and
              link_existing(session_b, 'second-lab', totp(seed_b, int(time.time()) // 30))[0] == 403 and
              link_existing(platform_session, 'platform-second', totp(seed_platform, int(time.time()) // 30))[0] == 403,
              'Wrong identity, expired/stale/revoked sessions and platform history do not authorize a second lab')
        sql("UPDATE setup_fixture.existing_identity SET active=false WHERE id='manager-b';")
        check(link_existing(session_b, 'other-second', totp(seed_b, int(time.time()) // 30))[0] == 403 and
              activation_counts('other-second') == '0|0|0', 'A suspended ordinary identity cannot activate')
        step = int(time.time()) // 30
        invalid = next(str(i).zfill(6) for i in range(10) if str(i).zfill(6) not in
                       {totp(seed_a, step + offset) for offset in range(-2, 3)})
        check(link_existing(session_a, 'second-lab', invalid)[0] == 403 and activation_counts('second-lab') == '0|0|0',
              'Existing session without a fresh correct authenticator code cannot activate')
        sql("""
            CREATE TRIGGER fixture_existing_fault BEFORE INSERT ON setup_fixture.activation_audit
            FOR EACH ROW WHEN (NEW.application_id='second-lab')
            EXECUTE FUNCTION setup_fixture.reject_activation_audit();
        """)
        code = totp(seed_a, int(time.time()) // 30)
        check(link_existing(session_a, 'second-lab', code)[0] == 503 and
              activation_counts('second-lab') == '0|0|0' and existing_snapshot() == original and
              sql("SELECT count(*) FROM setup_fixture.existing_confirmation "
                  "WHERE application_id='second-lab';").stdout.strip() == '0',
              'Second-lab audit failure preserves first-lab state and rolls back activation and confirmation')
        sql('DROP TRIGGER fixture_existing_fault ON setup_fixture.activation_audit;')
        with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
            results = [job.result() for job in [pool.submit(link_existing, session_a, 'second-lab', code, addr)
                                                 for addr in (port, other)]]
        check([r[0] for r in results] == [200, 200] and results[0][2] == results[1][2] and
              activation_record('second-lab') == 't|1|manager-a|5|gold|yearly' and
              activation_counts('second-lab') == '1|1|1' and existing_snapshot() == original,
              'Same existing identity links second lab once while first membership, term and credentials are unchanged')
        check(link_existing(session_a_other, 'second-lab', code)[0] == 403 and
              link_existing(session_a, 'third-lab', code)[0] == 403 and
              activation_counts('third-lab') == '0|0|0',
              'Confirmed code cannot be reused by a different session or on another application')
        run('pg_ctl', '-D', str(data), '-m', 'fast', '-w', 'stop')
        pg.wait(timeout=5)
        pg = child('postgres', '-D', str(data), '-h', '127.0.0.1', '-p', str(pgport),
                   '-k', '', '-c', 'statement_timeout=10000', '-c', 'log_min_error_statement=panic')
        wait_for(lambda: sql('SELECT 1;', check_error=False).returncode == 0, 'existing manager restart failed')
        retry = link_existing(session_a, 'second-lab', code)
        check(retry[0] == 200 and retry[2] == results[0][2] and existing_snapshot() == original and
              activation_counts('second-lab') == '1|1|1',
              'Restart preserves the exact second-lab start without touching the original lab')
        sql("UPDATE setup_fixture.approval SET revision=2, held=true WHERE id='second-lab';")
        check(link_existing(session_a, 'second-lab', code)[0] == 403 and
              activation_counts('second-lab') == '1|1|1' and existing_snapshot() == original,
              'A later hold denies retry without rewriting history or first-lab access')
        sq_session = hmac.new(key.encode(), ('ordinary-fixture-session-v1:' + session_a).encode(),
                             hashlib.sha256).hexdigest()
        sql(f"UPDATE setup_fixture.ordinary_session SET revoked=true WHERE digest='{sq_session}';")
        next_code = totp(seed_a, int(time.time()) // 30 + 1)
        check(link_existing(session_a, 'third-lab', next_code)[0] == 403 and
              activation_counts('third-lab') == '0|0|0' and existing_snapshot() == original,
              'A newly revoked session cannot authorize another lab even with a valid code')
        check(sql("SELECT * FROM setup_fixture.commit_lab('third-lab',1,'existing_manager');",
                  role='setup_exchange', check_error=False).returncode != 0 and
              sql("SELECT sealed_seed FROM setup_fixture.existing_identity;", role='setup_issuer',
                  check_error=False).returncode != 0,
              'Neither public runtime nor issuer can call the private writer or read credentials directly')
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
