#!/usr/bin/env python3
"""Disposable Laravel web/session/CSRF rehearsal on the synthetic registration case."""
import argparse
import base64
import hmac
import http.cookiejar
import json
import re
import secrets
import socket
import subprocess
import sys
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent / 'laboratory-approval'))
from rehearse import BASE, ROOT, run  # noqa: E402


def free_port():
    with socket.socket() as bound:
        bound.bind(('127.0.0.1', 0))
        return bound.getsockname()[1]


def request(origin, path, payload=None, opener=None):
    data = urllib.parse.urlencode(payload).encode() if payload is not None else None
    req = urllib.request.Request(origin + path, data=data, headers={'Accept': 'application/json'})
    open_request = opener.open if opener else urllib.request.urlopen
    try:
        with open_request(req, timeout=5) as response:
            return response.status, response.read(), response.headers
    except urllib.error.HTTPError as error:
        return error.code, error.read(), error.headers


def checks(origin, params, count):
    browser = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    status, page, headers = request(origin, '/confirm', opener=browser)
    assert status == 200 and headers['Referrer-Policy'] == 'no-referrer'
    assert 'no-store' in headers['Cache-Control'] and 'noindex' in headers['X-Robots-Tag']
    assert params['proof'].encode() not in page
    assert count() == '0'
    status, _, _ = request(origin, '/registration-confirm.js')
    assert status == 200
    assert request(origin, '/confirm', params, opener=browser)[0] == 419
    assert count() == '0'
    csrf = re.search(rb'name="_token" value="([^"]+)"', page)
    assert csrf is not None
    form = dict(params, _token=csrf[1].decode())
    assert request(origin, '/confirm', dict(form, proof='0' * 64), opener=browser)[0] == 422
    assert count() == '0'
    status, body, _ = request(origin, '/confirm', form, opener=browser)
    assert status == 200 and json.loads(body) == {'confirmed': True}
    assert request(origin, '/confirm', form, opener=browser)[0] == 422
    assert count() == '1'
    print('PASS: real HTTP/session/CSRF and exactly one initial review submission', flush=True)


def session():
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))


def csrf(origin, client):
    status, body, _ = request(origin, '/api/v1/auth/csrf', opener=client)
    assert status == 200
    return json.loads(body)['csrf_token']


def login(origin, account, client, *, platform=True):
    prefix = '/api/v1/platform' if platform else '/api/v1'
    assert request(origin, prefix + '/auth/login', {
        '_token': csrf(origin, client), 'email': account['email'], 'password': account['password'],
    }, opener=client)[0] == 200


def verify_session(origin, account, client):
    assert request(origin, '/api/v1/auth/mfa/challenge', {
        '_token': csrf(origin, client), 'code': account['recovery'],
    }, opener=client)[0] == 204


def totp(seed, shift=0):
    key = base64.b32decode(seed + '=' * (-len(seed) % 8), casefold=True)
    digest = hmac.digest(key, (int(time.time()) // 30 + shift).to_bytes(8, 'big'), 'sha1')
    offset = digest[-1] & 15
    return f"{(int.from_bytes(digest[offset:offset + 4], 'big') & 0x7fffffff) % 1000000:06d}"


def review(origin, cases, accounts, scalar):
    clear, held, matching = (cases[key]['case'] for key in ('clear', 'held', 'matching'))
    route = lambda case: '/platform/registration-review/' + case
    assert request(origin, route(clear))[0] == 401

    ordinary = session()
    login(origin, accounts['ordinary'], ordinary, platform=False)
    verify_session(origin, accounts['ordinary'], ordinary)
    assert request(origin, route(clear), opener=ordinary)[0] == 403

    reviewer = session()
    login(origin, accounts['clear'], reviewer)
    assert request(origin, route(clear), opener=reviewer)[0] == 403
    verify_session(origin, accounts['clear'], reviewer)
    assert request(origin, route(matching), opener=reviewer)[0] == 404
    status, page, _ = request(origin, route(clear), opener=reviewer)
    assert status == 200 and (clear.lower() + '@example.test').encode() not in page
    assert 'مراجعة طلب المختبر'.encode() in page

    base = {'revision': 1, 'tier': 'gold', 'term': 'yearly'}
    assert request(origin, route(clear), dict(base, code=totp(accounts['clear']['seed'])), opener=reviewer)[0] == 419
    form = dict(base, _token=csrf(origin, reviewer))
    assert request(origin, route(clear), dict(form, code=accounts['clear']['recovery']), opener=reviewer)[0] == 422
    assert request(origin, route(clear), dict(form, code=totp(accounts['clear']['seed']), reviewer_id=clear),
                   opener=reviewer)[0] == 422
    assert scalar(f"SELECT count(*) FROM lab_registration.approval_decisions WHERE application_id='{clear}'") == '0'
    rollback = session()
    login(origin, accounts['rollback'], rollback)
    verify_session(origin, accounts['rollback'], rollback)
    failed_form = dict(base, _token=csrf(origin, rollback), code=totp(accounts['rollback']['seed']))
    scalar("""ALTER TABLE audit_events ADD CONSTRAINT fixture_fail_review_audit
              CHECK (event <> 'registration.fixture_approved_pending_setup') NOT VALID""")
    try:
        assert request(origin, route(clear), failed_form, opener=rollback)[0] == 500
    finally:
        scalar('ALTER TABLE audit_events DROP CONSTRAINT fixture_fail_review_audit')
    assert scalar(f"SELECT count(*) FROM lab_registration.approval_decisions WHERE application_id='{clear}'") == '0'
    assert scalar(f"SELECT max(revision) FROM lab_registration.review_evidence WHERE application_id='{clear}'") == '1'

    live_form = dict(form, code=totp(accounts['clear']['seed']))
    status, body, _ = request(origin, route(clear), live_form, opener=reviewer)
    assert status == 200 and json.loads(body)['status'] == 'approved_pending_setup', (status, body)
    assert request(origin, route(clear), live_form, opener=reviewer)[0] == 422
    assert scalar(f"SELECT tier || '|' || term || '|' || evidence_revision FROM lab_registration.current_reviewed_approvals "
                  f"WHERE application_id='{clear}'") == 'gold|yearly|2'
    assert scalar(f"SELECT reviewer_id FROM lab_registration.approval_decisions WHERE application_id='{clear}'") == accounts['clear']['id'].upper()

    other = session()
    login(origin, accounts['stale'], other)
    verify_session(origin, accounts['stale'], other)
    status, body, _ = request(origin, route(clear), dict(base, term='monthly',
        _token=csrf(origin, other), code=totp(accounts['stale']['seed'])), opener=other)
    assert status == 409 and json.loads(body)['status'] == 'stale'
    assert scalar(f"SELECT count(*) FROM lab_registration.approval_decisions WHERE application_id='{clear}'") == '1'

    stale = session()
    login(origin, accounts['revoked'], stale)
    verify_session(origin, accounts['revoked'], stale)
    actor = accounts['revoked']['id']
    assert re.fullmatch(r'[0-7][0-9A-HJKMNP-TV-Z]{25}', actor, re.I)
    stale_form = dict(base, _token=csrf(origin, stale), code=totp(accounts['revoked']['seed']))
    scalar(f"UPDATE platform_role_assignments SET revoked_at=clock_timestamp() WHERE user_id='{actor}'")
    assert request(origin, route(held), stale_form, opener=stale)[0] == 401

    duplicate_reviewer = session()
    login(origin, accounts['held'], duplicate_reviewer)
    verify_session(origin, accounts['held'], duplicate_reviewer)
    duplicate_form = dict(base, _token=csrf(origin, duplicate_reviewer), code=totp(accounts['held']['seed']))
    status, body, _ = request(origin, route(held), duplicate_form, opener=duplicate_reviewer)
    assert status == 200 and json.loads(body)['status'] == 'held_duplicate'
    assert scalar(f"SELECT duplicate_state FROM lab_registration.current_review_evidence WHERE application_id='{held}'") == 'held'
    assert scalar(f"SELECT count(*) FROM lab_registration.approval_decisions WHERE application_id IN ('{held}','{matching}')") == '0'
    assert scalar(f"SELECT count(*) FROM audit_events WHERE target_id IN ('{clear}','{held}') "
                  "AND event IN ('registration.fixture_approved_pending_setup','registration.fixture_held_duplicate')") == '2'
    assert scalar("SELECT count(*) FROM organizations o JOIN lab_registration.approval_cases c ON o.id=c.target_organization_id "
                  f"WHERE c.application_id IN ('{clear}','{held}','{matching}')") == '0'
    print('PASS: platform session, fresh authenticator, exact evidence, atomic audit rollback, duplicate hold and no activation', flush=True)


def activation(origin, cases, accounts, manager, other_manager, scalar, seed):
    clear, held, cancel = (cases[key]['case'] for key in ('clear', 'held', 'cancel'))
    assert seed('prepare', held) is None
    target = seed('prepare', clear)
    assert target is not None and seed('prepare', clear) is None
    reviewer = session()
    login(origin, accounts['cancel'], reviewer)
    verify_session(origin, accounts['cancel'], reviewer)
    code = totp(accounts['cancel']['seed'])
    status, body, _ = request(origin, '/platform/registration-review/' + cancel, {
        '_token': csrf(origin, reviewer), 'revision': 1, 'tier': 'silver', 'term': 'monthly', 'code': code,
    }, opener=reviewer)
    assert status == 200 and json.loads(body)['status'] == 'approved_pending_setup'
    stopped = seed('prepare', cancel)
    assert stopped is not None
    scalar(f"""INSERT INTO lab_registration.approval_decisions
        (application_id, revision, operation_id, reviewer_id, event)
        SELECT application_id, 2, '01KD0000000000000000000099', reviewer_id, 'invalidated'
        FROM lab_registration.approval_decisions WHERE application_id='{cancel}' AND revision=1""")

    actor, first = manager['id'], manager['first']
    lab = target['target']
    for value in (actor, first, lab, stopped['target']):
        assert re.fullmatch(r'[0-7][0-9A-HJKMNP-TV-Z]{25}', value, re.I)

    def first_snapshot():
        return scalar(f"""SELECT md5(u.password || u.mfa_secret || u.security_version::text) || '|' ||
              m.id || '|' || m.authz_version || '|' || ra.id || '|' || ra.role_id || '|' || s.tier || '|' ||
              s.term || '|' || s.started_at
            FROM users u JOIN organization_memberships m ON m.user_id=u.id
            JOIN role_assignments ra ON ra.membership_id=m.id AND ra.organization_id=m.organization_id
            JOIN lab_registration.fixture_subscription_starts s ON s.organization_id=m.organization_id
            WHERE u.id='{actor}' AND m.organization_id='{first}' AND ra.revoked_at IS NULL""")

    def untouched_pending():
        assert scalar(f"SELECT status FROM organizations WHERE id='{lab}'") == 'pending_activation'
        assert scalar(f"SELECT count(*) FROM organization_memberships WHERE organization_id='{lab}'") == '0'
        assert scalar(f"SELECT count(*) FROM lab_registration.fixture_subscription_starts WHERE organization_id='{lab}'") == '0'
        assert scalar(f"SELECT accepted_at IS NULL FROM lab_registration.fixture_manager_setup WHERE application_id='{clear}'") == 't'

    snapshot = first_snapshot()
    assert snapshot and 'silver|monthly' in snapshot
    untouched_pending()
    path = '/registration/setup/' + clear
    assert request(origin, path)[0] in (404, 405)
    trusted = session()
    login(origin, manager, trusted, platform=False)
    payload = {'_token': csrf(origin, trusted), 'code': totp(manager['seed']), 'token': target['token']}
    assert request(origin, path, payload, opener=trusted)[0] == 403
    verify_session(origin, manager, trusted)
    other = session()
    login(origin, other_manager, other, platform=False)
    verify_session(origin, other_manager, other)
    assert request(origin, path, {'_token': csrf(origin, other), 'code': totp(other_manager['seed']),
                                  'token': target['token']}, opener=other)[0] == 409
    payload = {'_token': csrf(origin, trusted), 'code': totp(manager['seed']), 'token': target['token']}
    assert request(origin, '/registration/setup/' + cancel, dict(payload, token=stopped['token']), opener=trusted)[0] == 409
    assert scalar(f"SELECT count(*) FROM lab_registration.fixture_subscription_starts WHERE organization_id='{stopped['target']}'") == '0'
    untouched_pending()

    scalar("""ALTER TABLE audit_events ADD CONSTRAINT fixture_fail_activation_audit
              CHECK (event <> 'registration.fixture_manager_activated') NOT VALID""")
    try:
        status, body, _ = request(origin, path, payload, opener=trusted)
        assert status == 500, (status, body)
    finally:
        scalar('ALTER TABLE audit_events DROP CONSTRAINT fixture_fail_activation_audit')
    untouched_pending()
    payload['code'] = totp(manager['seed'])
    status, body, _ = request(origin, path, payload, opener=trusted)
    assert status == 200 and json.loads(body)['status'] == 'activated', (status, body)
    assert request(origin, path, payload, opener=trusted)[0] in (409, 422, 429)

    assert scalar(f"SELECT status FROM organizations WHERE id='{lab}'") == 'active'
    assert scalar(f"""SELECT count(*) FROM organization_memberships m JOIN role_assignments a
                   ON a.organization_id=m.organization_id AND a.membership_id=m.id
                   JOIN roles r ON r.organization_id=a.organization_id AND r.id=a.role_id
                   WHERE m.organization_id='{lab}' AND m.user_id='{actor}' AND m.status='active'
                     AND a.revoked_at IS NULL AND r.key='organization_admin'""") == '1'
    assert scalar(f"SELECT tier || '|' || term FROM lab_registration.fixture_subscription_starts WHERE organization_id='{lab}'") == 'gold|yearly'
    assert scalar(f"SELECT count(*) FROM audit_events WHERE organization_id='{lab}' AND event='registration.fixture_manager_activated'") == '1'
    assert scalar(f"SELECT digest IS NULL AND accepted_at IS NOT NULL FROM lab_registration.fixture_manager_setup WHERE application_id='{clear}'") == 't'
    assert first_snapshot() == snapshot
    for organization in (first, lab):
        assert request(origin, '/api/v1/organizations/' + organization, opener=trusted)[0] == 200
    print('PASS: bound existing-manager setup, revoked decision, atomic rollback, single subscription and preserved first lab', flush=True)
    return [target['token'], stopped['token']]


def new_manager(origin, fixture, reviewer_account, scalar, seed):
    case = fixture['case']
    assert seed('prepare-new', case) is None
    reviewer = session()
    login(origin, reviewer_account, reviewer)
    verify_session(origin, reviewer_account, reviewer)
    status, body, _ = request(origin, '/platform/registration-review/' + case, {
        '_token': csrf(origin, reviewer), 'revision': 1, 'tier': 'silver', 'term': 'monthly',
        'code': totp(reviewer_account['seed']),
    }, opener=reviewer)
    assert status == 200 and json.loads(body)['status'] == 'approved_pending_setup'
    prep = seed('prepare-new', case)
    assert prep is not None and seed('prepare-new', case) is None
    lab, email, token = prep['target'], prep['email'], prep['token']
    assert re.fullmatch(r'[0-7][0-9A-HJKMNP-TV-Z]{25}', lab)
    assert email == case.lower() + '@example.test'
    enroll = '/registration/enroll/' + case
    activate = '/registration/setup/' + case
    assert request(origin, enroll)[0] in (404, 405)
    assert scalar(f"SELECT count(*) FROM users WHERE email='{email}'") == '0'

    def not_active():
        assert scalar(f"SELECT status FROM organizations WHERE id='{lab}'") == 'pending_activation'
        assert scalar(f"SELECT count(*) FROM organization_memberships WHERE organization_id='{lab}'") == '0'
        assert scalar(f"SELECT count(*) FROM lab_registration.fixture_subscription_starts WHERE organization_id='{lab}'") == '0'

    candidate = session()
    password = 'Synthetic!' + secrets.token_hex(20)
    signup = {'_token': csrf(origin, candidate), 'email': email, 'token': token,
              'password': password, 'password_confirmation': password}
    assert request(origin, enroll, dict(signup, email='different@example.test'), opener=candidate)[0] == 409
    not_active()
    status, body, _ = request(origin, enroll, signup, opener=candidate)
    assert status == 201, status
    proof = json.loads(body)['activation_token']
    assert proof != token
    assert request(origin, enroll, signup, opener=candidate)[0] == 409
    assert scalar(f"SELECT count(*) FROM users WHERE email='{email}'") == '1'
    assert scalar(f"SELECT (link_digest IS NULL AND enrolled_user_id IS NOT NULL) "
                  f"FROM lab_registration.fixture_new_manager_enrollment WHERE application_id='{case}'") == 't'
    not_active()

    login(origin, {'email': email, 'password': password}, candidate, platform=False)
    placeholder = {'_token': csrf(origin, candidate), 'token': proof, 'code': '123456'}
    assert request(origin, activate, placeholder, opener=candidate)[0] == 403
    status, body, _ = request(origin, '/api/v1/auth/mfa/enroll', {
        '_token': csrf(origin, candidate), 'password': password,
    }, opener=candidate)
    assert status == 200
    secret = json.loads(body)['secret']
    not_active()
    status, _, _ = request(origin, '/api/v1/auth/mfa/confirm', {
        '_token': csrf(origin, candidate), 'code': totp(secret, shift=-1),
    }, opener=candidate)
    assert status == 200
    not_active()
    form = {'_token': csrf(origin, candidate), 'token': token, 'code': totp(secret)}
    assert request(origin, activate, form, opener=candidate)[0] == 409
    status, body, _ = request(origin, activate, dict(form, token=proof, code=totp(secret)), opener=candidate)
    assert status == 200 and json.loads(body)['status'] == 'activated', status
    assert request(origin, '/api/v1/organizations/' + lab, opener=candidate)[0] == 200
    assert scalar(f"SELECT count(*) FROM organization_memberships m JOIN users u ON u.id=m.user_id "
                  f"WHERE m.organization_id='{lab}' AND u.email='{email}' AND m.status='active'") == '1'
    assert scalar(f"SELECT tier || '|' || term FROM lab_registration.fixture_subscription_starts WHERE organization_id='{lab}'") == 'silver|monthly'
    assert scalar(f"SELECT count(*) FROM audit_events WHERE target_id='{case}' AND event IN "
                  "('registration.fixture_new_manager_enrolled','registration.fixture_manager_activated')") == '2'
    print('PASS: recipient-bound new manager, password and Laravel MFA, one-use setup and activation after enrollment', flush=True)
    return [token, proof]


def populated_restore(folder, pgport, conn, penv, runtime_env):
    archive = folder / 'assembled.dump'
    restored = 'li_restore_test'
    connection = ('-h', '127.0.0.1', '-p', str(pgport), '-U', 'fixture_admin')
    run('pg_dump', *connection, '-Fc', '--file', str(archive), '-d', 'li_test', env=penv)
    run(*conn, '-d', 'postgres', env=penv, data='CREATE DATABASE li_restore_test;')
    run('pg_restore', *connection, '--exit-on-error', '-d', restored, str(archive), env=penv)

    def get(database, user, env, query):
        return subprocess.check_output((*conn, '-U', user, '-d', database, '-c', query),
                                       env=env, text=True, timeout=10).strip()

    counts = """
        SELECT (SELECT count(*) FROM lab_registration.review_evidence) || '|' ||
          (SELECT count(*) FROM lab_registration.approval_decisions) || '|' ||
          (SELECT count(*) FROM lab_registration.fixture_manager_setup WHERE accepted_at IS NOT NULL AND digest IS NULL) || '|' ||
          (SELECT count(*) FROM lab_registration.fixture_new_manager_enrollment WHERE enrolled_user_id IS NOT NULL AND link_digest IS NULL) || '|' ||
          (SELECT count(*) FROM lab_registration.fixture_subscription_starts) || '|' ||
          (SELECT count(*) FROM organization_memberships WHERE status='active')
    """
    expected = get('li_test', 'fixture_admin', penv, counts)
    actual = get(restored, 'fixture_admin', penv, counts)
    assert actual == expected
    records = list(map(int, actual.split('|')))
    assert records[2:] == [2, 1, 4, 4] and records[0] >= 6 and records[1] >= 4
    privileges = """SELECT count(*)=0 AND NOT has_table_privilege(current_user,
                   'lab_registration.fixture_manager_setup','SELECT') FROM organization_memberships"""
    assert get(restored, 'li_app', runtime_env, privileges) == 't'
    print('PASS: populated rehearsal restored with receipts, consumed proofs and tenant isolation preserved', flush=True)


def main(with_browser, with_restore):
    with tempfile.TemporaryDirectory(prefix='li-registration-http-') as temp:
        folder = Path(temp)
        pgdata, passfile = folder / 'pg', folder / 'pass'
        admin, runtime = secrets.token_hex(24), secrets.token_hex(24)
        passfile.write_text(admin + '\n')
        pgport, webport = free_port(), free_port()
        run('initdb', '-D', str(pgdata), '-U', 'fixture_admin', '--no-locale', '--encoding=UTF8',
            '--auth=scram-sha-256', '--pwfile', str(passfile))
        passfile.unlink()
        run('pg_ctl', '-D', str(pgdata), '-l', str(folder / 'postgres.log'), '-w', '-o',
            f"-h 127.0.0.1 -p {pgport} -k '' -c statement_timeout=10000 -c timezone=UTC -c log_min_error_statement=panic", 'start')
        server = None
        origin = f'http://127.0.0.1:{webport}'
        try:
            base = dict(BASE, APP_ENV='testing', APP_DEBUG='false', APP_URL=origin,
                        APP_KEY='base64:' + base64.b64encode(secrets.token_bytes(32)).decode(),
                        DB_HOST='127.0.0.1', DB_PORT=str(pgport), DB_DATABASE='li_test', DB_SSLMODE='disable',
                        MAIL_MAILER='array', CACHE_STORE='database', SESSION_DRIVER='database',
                        SESSION_SECURE_COOKIE='false', LOG_CHANNEL='stderr', LOG_LEVEL='error', LI_WEB_REALM_SEPARATION_ENABLED='true')
            conn = ('psql', '-XAtq', '-h', '127.0.0.1', '-p', str(pgport), '-U', 'fixture_admin', '-v', 'ON_ERROR_STOP=1')
            penv = dict(BASE, PGPASSWORD=admin, PGCONNECT_TIMEOUT='3')
            run(*conn, '-d', 'postgres', env=penv,
                data=f"CREATE DATABASE li_test;\nCREATE ROLE li_app LOGIN PASSWORD '{runtime}' NOSUPERUSER NOBYPASSRLS;\n")
            owner = dict(base, DB_USERNAME='fixture_admin', DB_PASSWORD=admin)
            run('php', 'artisan', 'migrate', '--force', env=owner)
            run(*conn, '-d', 'li_test', '-f', str(ROOT / 'scripts/database/grant_runtime.sql'), env=penv)
            run(*conn, '-d', 'li_test', '-f', str(HERE / 'grants.sql'), env=penv)
            run(*conn, '-d', 'li_test', '-f', str(HERE / 'review-grants.sql'), env=penv)
            run(*conn, '-d', 'li_test', '-f', str(HERE / 'activation-grants.sql'), env=penv)

            def scalar(sql, pg_env=penv, user='fixture_admin'):
                return subprocess.check_output(
                    (*conn, '-U', user, '-d', 'li_test', '-c', sql), env=pg_env, text=True, timeout=5
                ).strip()

            assert scalar("""SELECT NOT has_table_privilege(current_user,'lab_registration.review_evidence','INSERT')
                          AND NOT has_table_privilege(current_user,'lab_registration.initial_email_challenges','SELECT')
                          AND NOT has_table_privilege(current_user,'lab_registration.initial_email_recipients','SELECT')
                          AND NOT has_table_privilege(current_user,'lab_registration.approval_decisions','INSERT')
                          AND NOT has_table_privilege(current_user,'lab_registration.fixture_evidence_source','SELECT')
                          AND NOT has_table_privilege(current_user,'lab_registration.fixture_new_manager_enrollment','SELECT')
                          AND NOT has_table_privilege(current_user,'lab_registration.fixture_manager_setup','SELECT')
                          AND NOT has_table_privilege(current_user,'lab_registration.fixture_subscription_starts','INSERT')
                          AND NOT pg_has_role(current_user,'li_review_fixture','MEMBER')
                          AND NOT pg_has_role(current_user,'li_registration_fixture','MEMBER')""",
                          dict(BASE, PGPASSWORD=runtime), 'li_app') == 't'

            def new_case(manager=None):
                fixture = json.loads(subprocess.check_output(
                    ('php', str(HERE / 'seed.php')), cwd=ROOT / 'backend', env=owner, text=True, timeout=20,
                    input=json.dumps({'id': manager['id'], 'first': manager['first']}) if manager else ''
                ))
                case = fixture['case']
                assert re.fullmatch(r'[0-7][0-9A-HJKMNP-TV-Z]{25}', case)

                def count():
                    return scalar("SELECT count(*) FROM lab_registration.review_evidence "
                                  f"WHERE application_id='{case}'")

                def pending_only():
                    assert scalar("SELECT count(*) FROM lab_registration.current_review_evidence "
                                  f"WHERE application_id='{case}' AND state='submitted' AND NOT evidence_complete") == '1'
                    assert scalar("SELECT count(*) FROM lab_registration.approval_decisions "
                                  f"WHERE application_id='{case}'") == '0'

                return fixture, count, pending_only

            def seed(action, data=''):
                return json.loads(subprocess.check_output(
                    ('php', str(HERE / 'activation-seed.php'), action),
                    cwd=ROOT / 'backend', env=owner, text=True, timeout=35, input=data,
                ))

            manager, other_manager = seed('manager'), seed('manager')
            fixture, count, pending_only = new_case(manager)
            held, held_count, held_pending = new_case()
            matching, _, _ = new_case()
            cancel, cancel_count, cancel_pending = new_case(manager)
            fresh, fresh_count, fresh_pending = new_case()
            cases = {'clear': fixture, 'held': held, 'matching': matching, 'cancel': cancel, 'new': fresh}
            accounts = json.loads(subprocess.check_output(
                ('php', str(HERE / 'review-seed.php')), cwd=ROOT / 'backend', env=owner, text=True, timeout=20,
                input=json.dumps({key: value['case'] for key, value in cases.items()}),
            ))
            env = dict(base, DB_USERNAME='li_app', DB_PASSWORD=runtime)
            with (folder / 'web.log').open('w+') as log:
                server = subprocess.Popen(('php', '-S', f'127.0.0.1:{webport}', '-t', 'public', str(HERE / 'router.php')),
                                          cwd=ROOT / 'backend', env=env, stdout=log, stderr=log)
                for _ in range(40):
                    try:
                        if request(origin, '/confirm')[0] == 200:
                            break
                    except OSError:
                        pass
                    time.sleep(0.1)
                params = dict(urllib.parse.parse_qsl(fixture['fragment']))
                checks(origin, params, count)
                pending_only()
                held_params = dict(urllib.parse.parse_qsl(held['fragment']))
                checks(origin, held_params, held_count)
                held_pending()
                try:
                    review(origin, cases, accounts, scalar)
                except AssertionError:
                    log.seek(0)
                    print('Fixture SQL states:', re.findall(r'"sqlstate":"?(\w+)', log.read()), flush=True)
                    raise
                cancel_params = dict(urllib.parse.parse_qsl(cancel['fragment']))
                checks(origin, cancel_params, cancel_count)
                cancel_pending()
                proofs = [params['proof'], held_params['proof'], cancel_params['proof']]
                proofs.extend(activation(origin, cases, accounts, manager, other_manager, scalar, seed))
                fresh_params = dict(urllib.parse.parse_qsl(fresh['fragment']))
                checks(origin, fresh_params, fresh_count)
                fresh_pending()
                proofs.append(fresh_params['proof'])
                proofs.extend(new_manager(origin, fresh, accounts['new'], scalar, seed))
                if with_browser:
                    second, browser_count, browser_pending = new_case()
                    assert browser_count() == '0'
                    proofs.append(dict(urllib.parse.parse_qsl(second['fragment']))['proof'])
                    subprocess.run(('node', 'tests/browser/registration-confirm.cjs'), cwd=ROOT / 'backend',
                                   input=json.dumps(dict(second, origin=origin)), text=True, check=True, timeout=120)
                    assert browser_count() == '1'
                    browser_pending()
                log.seek(0)
                accessed = log.read()
                assert all(proof not in accessed for proof in proofs)
                print('PASS: restricted runtime and confirmation/setup proofs absent from server request log')
            if with_restore:
                populated_restore(folder, pgport, conn, penv, dict(BASE, PGPASSWORD=runtime))
        finally:
            if server is not None:
                server.terminate()
                server.wait(timeout=5)
            run('pg_ctl', '-D', str(pgdata), '-w', '-m', 'fast', 'stop', check=False)


if __name__ == '__main__':
    cli = argparse.ArgumentParser(description=__doc__)
    cli.add_argument('--chromium', action='store_true', help='also exercise the page using locked Playwright tooling')
    cli.add_argument('--restore', action='store_true', help='logically restore the populated rehearsal DB and check RLS')
    args = cli.parse_args()
    main(args.chromium, args.restore)
