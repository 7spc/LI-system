#!/usr/bin/env python3
"""Disposable Laravel web/session/CSRF rehearsal on the synthetic registration case."""
import argparse
import base64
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


def main(with_browser):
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
                        MAIL_MAILER='array', CACHE_STORE='array', SESSION_DRIVER='database',
                        SESSION_SECURE_COOKIE='false', LOG_LEVEL='error')
            conn = ('psql', '-XAtq', '-h', '127.0.0.1', '-p', str(pgport), '-U', 'fixture_admin', '-v', 'ON_ERROR_STOP=1')
            penv = dict(BASE, PGPASSWORD=admin, PGCONNECT_TIMEOUT='3')
            run(*conn, '-d', 'postgres', env=penv,
                data=f"CREATE DATABASE li_test;\nCREATE ROLE li_app LOGIN PASSWORD '{runtime}' NOSUPERUSER NOBYPASSRLS;\n")
            owner = dict(base, DB_USERNAME='fixture_admin', DB_PASSWORD=admin)
            run('php', 'artisan', 'migrate', '--force', env=owner)
            run(*conn, '-d', 'li_test', '-f', str(ROOT / 'scripts/database/grant_runtime.sql'), env=penv)
            run(*conn, '-d', 'li_test', '-f', str(HERE / 'grants.sql'), env=penv)

            def scalar(sql, pg_env=penv, user='fixture_admin'):
                return subprocess.check_output(
                    (*conn, '-U', user, '-d', 'li_test', '-c', sql), env=pg_env, text=True, timeout=5
                ).strip()

            assert scalar("""SELECT NOT has_table_privilege(current_user,'lab_registration.review_evidence','INSERT')
                          AND NOT has_table_privilege(current_user,'lab_registration.initial_email_challenges','SELECT')
                          AND NOT has_table_privilege(current_user,'lab_registration.initial_email_recipients','SELECT')
                          AND NOT pg_has_role(current_user,'li_registration_fixture','MEMBER')""",
                          dict(BASE, PGPASSWORD=runtime), 'li_app') == 't'

            def new_case():
                fixture = json.loads(subprocess.check_output(
                    ('php', str(HERE / 'seed.php')), cwd=ROOT / 'backend', env=owner, text=True, timeout=20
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

            fixture, count, pending_only = new_case()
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
                proofs = [params['proof']]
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
                print('PASS: restricted runtime, unapproved review evidence, and proof absent from server request log')
        finally:
            if server is not None:
                server.terminate()
                server.wait(timeout=5)
            run('pg_ctl', '-D', str(pgdata), '-w', '-m', 'fast', 'stop', check=False)


if __name__ == '__main__':
    cli = argparse.ArgumentParser(description=__doc__)
    cli.add_argument('--chromium', action='store_true', help='also exercise the page using locked Playwright tooling')
    main(cli.parse_args().chromium)
