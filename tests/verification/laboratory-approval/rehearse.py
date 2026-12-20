"""Verify private laboratory approval storage in disposable loopback PostgreSQL."""

import argparse
import base64
from contextlib import contextmanager
import os
from pathlib import Path
import secrets
import socket
import subprocess
import tempfile
from urllib.request import urlopen
from urllib.error import URLError
from time import monotonic, sleep


HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
LEDGER_MIGRATION = '2026_12_05_000001_create_laboratory_approval_ledger.php'
BINDING_MIGRATION = '2026_12_06_000002_bind_laboratory_approval_to_review_evidence.php'
BASE = {k: os.environ[k] for k in ('PATH', 'PHPRC', 'LD_LIBRARY_PATH', 'LANG', 'HOME', 'TMPDIR', 'PLAYWRIGHT_BROWSERS_PATH', 'LAB_CHROMIUM_PATH') if k in os.environ}


def run(*args, env=BASE, data=None, check=True):
    return subprocess.run(args, cwd=ROOT / 'backend', env=env, input=data, text=True, check=check, timeout=240)


def migrate_before(name, database, owner_env):
    env = dict(owner_env, DB_DATABASE=database)
    migration_dir = ROOT / 'backend/database/migrations'
    paths = sorted(p.name for p in migration_dir.glob('*.php') if p.name < name)
    run('php', 'artisan', 'migrate', '--force',
        *(f'--path=database/migrations/{path}' for path in paths), env=env)
    return env


def verify_geography_upgrade(owner_env, conn, penv):
    database = 'li_geography_upgrade_test'
    run(*conn, '-d', 'postgres', env=penv, data=f'CREATE DATABASE {database};')
    env = dict(owner_env, DB_DATABASE=database)
    migrations = ROOT / 'backend/database/migrations'
    seeds = set(migrations.glob('2026_11_2[45]_*_seed_*.php'))
    if len(seeds) != 10:
        raise RuntimeError('Review the geography upgrade boundary.')
    before = sorted(set(migrations.glob('*.php')) - seeds)
    run('php', 'artisan', 'migrate', '--force',
        *(f'--path=database/migrations/{p.name}' for p in before), env=env)
    run(*conn, '-d', database, env=penv, data="""
        INSERT INTO countries VALUES ('ZZ','Z','Z','synthetic');
        INSERT INTO governorates VALUES ('G','ZZ','G','G','G','synthetic');
        INSERT INTO districts VALUES ('D','G','D','D','D','synthetic');
        INSERT INTO subdistricts VALUES ('S','D','S','S','S','synthetic');
        INSERT INTO organizations (id,type,display_name,status,governorate_id,district_id,subdistrict_id)
        VALUES ('L','laboratory','Existing','active','G','D','S'),
               ('N','laboratory','Unassigned','active',NULL,NULL,NULL);
    """)
    run('php', 'artisan', 'migrate', '--force', env=env)
    run(*conn, '-d', database, '-f', str(ROOT / 'scripts/database/grant_runtime.sql'), env=penv)
    run(*conn, '-d', database, env=penv, data="""
        DO $$
        BEGIN
            IF NOT EXISTS (SELECT 1 FROM organizations o JOIN governorates g ON g.id=o.governorate_id
                  JOIN districts d ON d.id=o.district_id JOIN subdistricts s ON s.id=o.subdistrict_id
                  WHERE o.id='L' AND g.country_id='ZZ' AND g.id='G' AND d.id='D' AND s.id='S'
                  AND g.name_ar='G' AND d.name_ar='D' AND s.name_ar='S')
               OR NOT EXISTS (SELECT 1 FROM organizations WHERE id='N' AND governorate_id IS NULL
                  AND district_id IS NULL AND subdistrict_id IS NULL)
            THEN RAISE EXCEPTION 'Changed a legacy address'; END IF;
        END $$;
    """)
    run(*conn, '-d', database, '-f', str(HERE / 'geography_checks.sql'), env=penv)
    print('PASS geography upgrade preserves an existing address, unassigned lab and reader restrictions', flush=True)


def verify_ledger_upgrade(owner_env, conn, penv):
    database = 'li_ledger_upgrade_test'
    run(*conn, '-d', 'postgres', env=penv, data=f'CREATE DATABASE {database};')
    env = migrate_before(LEDGER_MIGRATION, database, owner_env)
    run(*conn, '-d', database, env=penv, data="""
        INSERT INTO organizations (id, type, display_name, status, policy_version)
        VALUES ('01KD0000000000000000000001', 'laboratory', 'Synthetic existing lab', 'active', 7);
    """)
    run('php', 'artisan', 'migrate', '--force', env=env)
    run(*conn, '-d', database, env=penv, data="""
        DO $$
        BEGIN
            IF NOT EXISTS (
                SELECT 1 FROM organizations
                WHERE id = '01KD0000000000000000000001' AND type = 'laboratory'
                    AND display_name = 'Synthetic existing lab' AND status = 'active' AND policy_version = 7
            ) OR EXISTS (SELECT 1 FROM lab_registration.approval_cases)
              OR EXISTS (SELECT 1 FROM lab_registration.approval_decisions)
              OR EXISTS (SELECT 1 FROM lab_registration.review_evidence)
            THEN
                RAISE EXCEPTION 'Existing synthetic lab was changed or approval data was created';
            END IF;
        END $$;
    """)
    print('PASS: one populated predecessor lab unchanged; new ledger and review evidence empty', flush=True)


def verify_binding_upgrade(owner_env, conn, penv):
    database = 'li_binding_upgrade_test'
    run(*conn, '-d', 'postgres', env=penv, data=f'CREATE DATABASE {database};')
    env = migrate_before(BINDING_MIGRATION, database, owner_env)
    run(*conn, '-d', database, env=penv, data="""
        INSERT INTO lab_registration.approval_cases (application_id, target_organization_id)
        VALUES ('01KD0000000000000000000001', '01KD0000000000000000000002');
        INSERT INTO lab_registration.approval_decisions
            (application_id, revision, operation_id, reviewer_id, event, tier, term)
        VALUES ('01KD0000000000000000000001', 1, '01KD0000000000000000000003',
                '01KD0000000000000000000004', 'approved', 'gold', 'yearly');
    """)
    run('php', 'artisan', 'migrate', '--force', env=env)
    run(*conn, '-d', database, env=penv, data="""
        DO $$
        BEGIN
            IF NOT EXISTS (SELECT 1 FROM lab_registration.current_decisions
                WHERE application_id = '01KD0000000000000000000001' AND revision = 1
                    AND event = 'approved' AND tier = 'gold' AND term = 'yearly'
                    AND evidence_revision IS NULL)
                OR EXISTS (SELECT 1 FROM lab_registration.current_reviewed_approvals)
            THEN
                RAISE EXCEPTION 'Historical approval was changed or made usable without evidence';
            END IF;
        END $$;
        INSERT INTO lab_registration.approval_decisions (application_id, revision, operation_id, reviewer_id, event)
        VALUES ('01KD0000000000000000000001', 2, '01KD0000000000000000000005',
                '01KD0000000000000000000004', 'invalidated');
    """)
    print('PASS: historical decision survives upgrade, stays ineligible, and can be invalidated', flush=True)


# Fixed identifiers from the isolated schema; comparison returns only digests.
DURABLE_TABLES = (
    'public.countries', 'public.governorates', 'public.districts', 'public.subdistricts',
    'public.users', 'public.organizations', 'public.organization_memberships',
    'public.role_assignments', 'public.role_permissions', 'public.organization_modules',
    'platform_audit.reader_grants', 'public.audit_events', 'public.web_login_mode_state', 'lab_registration.approval_cases',
    'lab_registration.review_evidence', 'lab_registration.approval_decisions',
    'lab_registration.initial_email_recipients', 'lab_registration.initial_email_challenges',
    'lab_registration.licence_review_claims', 'lab_registration.manager_setup_tickets',
    'lab_registration.new_manager_setup_receipts', 'lab_registration.new_manager_enrollment_drafts',
    'lab_registration.manager_activation_receipts', 'lab_registration.laboratory_renewals',
    'lab_registration.web_intakes', 'lab_registration.application_rejections',
)


def snapshot_digests(conn, database, env):
    query = "\n".join(
        f"SELECT count(*) || ':' || encode(sha256(convert_to(COALESCE(string_agg(to_jsonb(row)::text, '\n' "
        f"ORDER BY to_jsonb(row)::text COLLATE \"C\"), ''), 'UTF8')), 'hex') FROM {table} AS row;"
        for table in DURABLE_TABLES
    )
    return subprocess.run(
        (*conn, '-d', database), cwd=ROOT / 'backend', env=env, input=query, text=True,
        stdout=subprocess.PIPE, check=True, timeout=45,
    ).stdout.splitlines()


def verify_populated_restore(folder, source_conn, app_env, source_env):
    started = monotonic()
    archive = folder / 'pilot-synthetic.dump'
    run('pg_dump', *source_conn[2:8], '--dbname=li_test', '--format=custom',
        '--exclude-table-data=public.sessions', '--exclude-table-data=public.cache',
        '--exclude-table-data=public.cache_locks', '--exclude-table-data=public.password_reset_tokens',
        '--file', str(archive), env=source_env)
    original = snapshot_digests(source_conn, 'li_test', source_env)
    if len(original) != len(DURABLE_TABLES):
        raise RuntimeError('Incomplete snapshot fingerprint')

    # A second cluster is independent of source data directories and role passwords.
    target_data = folder / 'restore-pg'
    target_owner = secrets.token_hex(24)
    target_runtime = secrets.token_hex(24)
    password_file = folder / 'restore-init-password'
    password_file.write_text(target_owner + '\n')
    with socket.socket() as bound:
        bound.bind(('127.0.0.1', 0))
        port = str(bound.getsockname()[1])
    run('initdb', '-D', str(target_data), '-U', 'fixture_admin', '--no-locale', '--encoding=UTF8',
        '--auth=scram-sha-256', '--pwfile', str(password_file))
    password_file.unlink()
    run('pg_ctl', '-D', str(target_data), '-l', str(folder / 'restore-postgres.log'), '-w', '-o',
        f"-h 127.0.0.1 -p {port} -k '' -c statement_timeout=10000 -c timezone=UTC -c log_min_error_statement=panic", 'start')
    try:
        db = 'li_pilot_restored_test'
        connection = ('-h', '127.0.0.1', '-p', port, '-U', 'fixture_admin')
        conn = ('psql', '-XAtq', *connection, '-v', 'ON_ERROR_STOP=1')
        target_env = dict(BASE, PGPASSWORD=target_owner, PGCONNECT_TIMEOUT='3')
        definitions = [
            f"CREATE DATABASE {db};",
            f"CREATE ROLE li_app LOGIN PASSWORD '{target_runtime}' NOSUPERUSER NOBYPASSRLS;",
            *(f"CREATE ROLE {name} NOLOGIN NOSUPERUSER NOBYPASSRLS;" for name in (
                'li_setup_fixture', 'li_confirmation_fixture', 'li_test_recovery_intake',
                'li_test_recovery_worker', 'li_test_recovery_redeem',
            )),
        ]
        run(*conn, '-d', 'postgres', env=target_env, data='\n'.join(definitions))
        run('pg_restore', *connection, '--dbname', db, '--exit-on-error', '--single-transaction',
            str(archive), env=target_env)
        if snapshot_digests(conn, db, target_env) != original:
            raise RuntimeError('The restored durable table fingerprints do not match the source')
        run(*conn, '-d', db, '-f', str(HERE / 'restore_checks.sql'), env=target_env)
        run(*conn, '-d', db, '-f', str(HERE / 'geography_checks.sql'), env=target_env)
        restore_env = dict(app_env, DB_PORT=port, DB_DATABASE=db, DB_PASSWORD=target_runtime,
                           TEST_OWNER_PASSWORD=target_owner)
        run('php', 'vendor/bin/phpunit', 'tests/Verification/RestoredLaboratoryAccessTest.php', env=restore_env)
        print(f'PASS: populated backup restored to a separate cluster; {len(DURABLE_TABLES)} durable table fingerprints match; '
              f'{monotonic() - started:.1f}s including fresh access check', flush=True)
    finally:
        run('pg_ctl', '-D', str(target_data), '-w', '-m', 'fast', 'stop', check=False)


PILOT_FLAGS = (
    'LABORATORY_GEOGRAPHY_PILOT_ENABLED',
    'LABORATORY_AUDIT_PILOT_ENABLED',
    'LABORATORY_TEAM_PILOT_ENABLED',
    'LABORATORY_DASHBOARD_PILOT_ENABLED',
    'LABORATORY_WORKSPACE_DIRECTORY_ENABLED',
    'LABORATORY_INTAKE_PILOT_ENABLED',
    'LABORATORY_EMAIL_CONFIRMATION_ENABLED',
    'LABORATORY_REVIEW_QUEUE_ENABLED',
    'LABORATORY_APPROVAL_PILOT_ENABLED',
    'LABORATORY_EVIDENCE_PILOT_ENABLED',
    'LABORATORY_MANAGER_SETUP_PILOT_ENABLED',
    'LABORATORY_MANAGER_ACTIVATION_PILOT_ENABLED',
    'LABORATORY_EXISTING_MANAGER_ACTIVATION_PILOT_ENABLED',
)


@contextmanager
def disposable_web(log_path, env):
    with socket.socket() as bound:
        bound.bind(('127.0.0.1', 0))
        port = str(bound.getsockname()[1])
    origin = 'http://127.0.0.1:' + port
    with log_path.open('w') as logfile:
        server = subprocess.Popen(('php', '-S', '127.0.0.1:' + port, '-t', 'public', 'tests/Support/router.php'),
                                  cwd=ROOT / 'backend', env=env, stdout=logfile, stderr=logfile)
        try:
            for _ in range(40):
                try:
                    with urlopen(origin + '/up', timeout=1) as response:
                        if response.status == 200:
                            break
                except (URLError, TimeoutError):
                    pass
                sleep(.15)
            else:
                raise RuntimeError('Disposable web server did not become ready')
            yield origin
        finally:
            server.terminate()
            server.wait(timeout=10)


def verify_browser(folder, owner_env, app_env, conn, penv, verify_postmark=False):
    database = 'li_browser_pilot_test'
    run(*conn, '-d', 'postgres', env=penv, data=f'CREATE DATABASE {database};')
    owner = dict(owner_env, DB_DATABASE=database,
                 LABORATORY_EVIDENCE_MATCHING_KEY=base64.b64encode(secrets.token_bytes(32)).decode())
    run('php', 'artisan', 'migrate', '--force', env=owner)
    run(*conn, '-d', database, '-f', str(ROOT / 'scripts/database/grant_runtime.sql'), env=penv)
    run(*conn, '-d', database, '-f', str(HERE / 'browser-grants.sql'), env=penv)
    web_env = dict(app_env, DB_DATABASE=database, SESSION_SECURE_COOKIE='false',
                   CACHE_STORE='database',
                   LI_WEB_REALM_SEPARATION_ENABLED='true',
                   LABORATORY_EVIDENCE_MATCHING_KEY=owner['LABORATORY_EVIDENCE_MATCHING_KEY'])
    for secret_key in ('TEST_OWNER_USERNAME', 'TEST_OWNER_PASSWORD'):
        web_env.pop(secret_key, None)
    enabled = dict(web_env, **dict.fromkeys(PILOT_FLAGS, 'true'))
    stopped = dict(web_env, **dict.fromkeys(PILOT_FLAGS, 'false'))
    with disposable_web(folder / 'http.log', enabled) as origin, \
         disposable_web(folder / 'http-stopped.log', stopped) as stopped_origin:
        browser_env = dict(owner, LAB_BROWSER_ORIGIN=origin, LAB_BROWSER_STOPPED_ORIGIN=stopped_origin)
        if verify_postmark:
            browser_env['LI_VERIFY_POSTMARK_SANDBOX'] = '1'
            for key in ('LI_POSTMARK_SANDBOX_SERVER_TOKEN', 'LI_POSTMARK_SANDBOX_SERVER_ID', 'LI_POSTMARK_SANDBOX_FROM'):
                browser_env[key] = os.environ[key]
        run('node', 'tests/browser/laboratory-pilot.cjs', env=browser_env)


def verify_browser_copy(folder, conn, penv):
    """Check a populated request and rejection in a second disposable database."""
    source, target = 'li_browser_pilot_test', 'li_browser_copy_test'
    # Exercise the non-web second laboratory and back up real renewal data.
    run(*conn, '-d', source, env=penv, data="""
        DO $$
        DECLARE
            second_lab lab_registration.manager_activation_receipts%ROWTYPE;
            reviewer text;
            actor_version bigint;
            login_epoch bigint;
        BEGIN
            SELECT * INTO STRICT second_lab FROM lab_registration.manager_activation_receipts
                WHERE activation_path='existing';
            SELECT u.id::text,u.security_version,s.epoch INTO STRICT reviewer,actor_version,login_epoch
                FROM public.users u JOIN public.platform_role_assignments p ON p.user_id=u.id
                JOIN public.web_login_mode_state s ON s.id=1
                WHERE p.role_key='super_admin' AND p.revoked_at IS NULL;
            BEGIN
                PERFORM lab_registration.renew_laboratory(second_lab.manager_id::text,1,login_epoch,
                    second_lab.application_id::text,1,'yearly',gen_random_uuid(),'01KD0000000000000000000003');
                RAISE EXCEPTION 'Manager must never be a platform reviewer';
            EXCEPTION WHEN insufficient_privilege THEN NULL;
            END;
            IF lab_registration.renew_laboratory(reviewer,actor_version,login_epoch,
                second_lab.application_id::text,1,'yearly',gen_random_uuid(),'01KD0000000000000000000004')
                IS DISTINCT FROM true
            THEN RAISE EXCEPTION 'Second lab renewal denied'; END IF;
            -- A subquery in the same statement could read its pre-write snapshot.
            IF (SELECT count(*) FROM lab_registration.laboratory_renewals) <> 1
                OR NOT EXISTS (SELECT 1 FROM lab_registration.laboratory_renewals h
                    WHERE h.application_id=second_lab.application_id AND h.revision=2 AND h.term='yearly')
            THEN RAISE EXCEPTION 'Expected one renewal of the second lab only'; END IF;
            BEGIN
                UPDATE lab_registration.laboratory_renewals SET term='monthly';
                RAISE EXCEPTION 'Renewal history was mutable';
            EXCEPTION WHEN check_violation THEN NULL;
            END;
        END $$;
    """)
    archive = folder / 'browser-fixture.dump'
    digests = snapshot_digests(conn, source, penv)
    for table in ('lab_registration.web_intakes', 'lab_registration.application_rejections', 'lab_registration.laboratory_renewals'):
        if not digests[DURABLE_TABLES.index(table)].startswith('1:'):
            raise RuntimeError('Expected one row in each intake, rejection and renewal table before backup.')
    run('pg_dump', *conn[2:8], '--dbname=' + source, '--format=custom',
        '--exclude-table-data=public.sessions', '--exclude-table-data=public.cache',
        '--exclude-table-data=public.cache_locks', '--exclude-table-data=public.password_reset_tokens',
        '--file', str(archive), env=penv)
    run(*conn, '-d', 'postgres', env=penv, data='CREATE DATABASE li_browser_copy_test;')
    run('pg_restore', *conn[2:8], '--dbname', target, '--exit-on-error',
        '--single-transaction', str(archive), env=penv)
    if snapshot_digests(conn, target, penv) != digests:
        raise RuntimeError('Populated browser restore mismatch.')
    run(*conn, '-d', target, env=penv, data="""
        DO $$
        BEGIN
            IF current_database() <> 'li_browser_copy_test' OR NOT EXISTS (
                SELECT 1 FROM lab_registration.web_intakes w
                JOIN lab_registration.application_rejections r USING (application_id)
                JOIN lab_registration.current_review_evidence e USING (application_id)
                WHERE e.state = 'withdrawn' AND r.reason = 'licence'
            ) OR EXISTS (SELECT 1 FROM public.sessions)
              OR has_table_privilege('li_app','lab_registration.web_intakes','SELECT')
              OR has_table_privilege('li_app','lab_registration.application_rejections','SELECT')
              OR has_any_column_privilege('li_app','platform_audit.reader_grants','SELECT,INSERT,UPDATE')
              OR has_any_column_privilege('li_app','platform_audit.safe_events','SELECT')
              OR has_any_column_privilege('li_app','public.audit_events','SELECT,UPDATE')
              OR NOT EXISTS (SELECT 1 FROM platform_audit.reader_grants WHERE revoked_at IS NOT NULL)
              OR NOT EXISTS (SELECT 1 FROM public.audit_events WHERE event = 'platform.audit.viewed')
              OR NOT EXISTS (SELECT 1 FROM public.audit_events WHERE event = 'platform.geography.viewed')
              OR has_table_privilege('li_app','lab_registration.laboratory_renewals','SELECT,INSERT,UPDATE,DELETE')
              OR NOT EXISTS (
                SELECT 1 FROM lab_registration.laboratory_renewals h
                JOIN lab_registration.manager_activation_receipts r USING (application_id)
                WHERE r.activation_path='existing' AND h.revision=2 AND h.term='yearly'
                    AND h.starts_at=lab_registration.term_end(r.started_at,r.term)
                    AND h.ends_at=lab_registration.term_end(h.starts_at,h.term)
              )
            THEN RAISE EXCEPTION 'Unexpected restored decision, grants or sessions'; END IF;
        END $$;
        BEGIN;
        SET LOCAL ROLE li_app;
        INSERT INTO lab_registration.web_intakes(request_id,laboratory_name,email_tag,sealed_contact)
        SELECT lpad(i::text, 26, '0'), 'Synthetic lab', lpad(i::text,64,'0'), repeat('x',80) FROM generate_series(1,24) AS i;
        INSERT INTO lab_registration.web_intakes(request_id,laboratory_name,email_tag,sealed_contact)
        VALUES (lpad('1',26,'0'), 'Synthetic lab', lpad('1',64,'0'), repeat('x',80)) ON CONFLICT DO NOTHING;
        DO $$
        BEGIN
            INSERT INTO lab_registration.web_intakes(request_id,laboratory_name,email_tag,sealed_contact)
            VALUES (lpad('25',26,'0'), 'Synthetic lab', lpad('25',64,'0'), repeat('x',80));
            RAISE EXCEPTION 'Expected the inbox to stop accepting at capacity';
        EXCEPTION WHEN SQLSTATE 'P2501' THEN NULL;
        END $$;
        ROLLBACK;
    """)
    print('PASS: restored intake, rejection and second-lab renewal, decision linkage, private reads, duplicate and capacity boundary.')


def main(include_foundation, include_upgrade, include_restore, include_browser, include_postmark):
    if not (ROOT / 'backend/vendor/bin/phpunit').is_file():
        raise SystemExit('Install the locked backend dependencies before running this rehearsal.')
    with tempfile.TemporaryDirectory(prefix='li-approval-storage-') as temp:
        folder = Path(temp)
        pgdata = folder / 'pg'
        pwd_file = folder / 'pgpw'
        admin = secrets.token_hex(24)
        runtime = secrets.token_hex(24)
        pwd_file.write_text(admin + '\n')
        with socket.socket() as bound:
            bound.bind(('127.0.0.1', 0))
            port = str(bound.getsockname()[1])

        run('initdb', '-D', str(pgdata), '-U', 'fixture_admin', '--no-locale', '--encoding=UTF8',
            '--auth=scram-sha-256', '--pwfile', str(pwd_file))
        pwd_file.unlink()
        run('pg_ctl', '-D', str(pgdata), '-l', str(folder / 'postgres.log'), '-w', '-o',
            f"-h 127.0.0.1 -p {port} -k '' -c statement_timeout=10000 -c timezone=UTC -c log_min_error_statement=panic", 'start')
        try:
            base = dict(BASE, APP_ENV='testing', APP_DEBUG='false',
                        APP_KEY='base64:' + base64.b64encode(secrets.token_bytes(32)).decode(),
                        DB_HOST='127.0.0.1', DB_PORT=port, DB_DATABASE='li_test', DB_SSLMODE='disable',
                        MAIL_MAILER='array', CACHE_STORE='array', SESSION_DRIVER='database',
                        TEST_OWNER_USERNAME='fixture_admin', TEST_OWNER_PASSWORD=admin)
            conn = ('psql', '-XAtq', '-h', '127.0.0.1', '-p', port, '-U', 'fixture_admin', '-v', 'ON_ERROR_STOP=1')
            penv = dict(BASE, PGPASSWORD=admin, PGCONNECT_TIMEOUT='3')
            run(*conn, '-d', 'postgres', env=penv, data="CREATE DATABASE li_test;\n"
                f"CREATE ROLE li_app LOGIN PASSWORD '{runtime}' NOSUPERUSER NOBYPASSRLS;\n")
            owner_env = dict(base, DB_USERNAME='fixture_admin', DB_PASSWORD=admin)
            if include_upgrade:
                verify_geography_upgrade(owner_env, conn, penv)
                verify_ledger_upgrade(owner_env, conn, penv)
                verify_binding_upgrade(owner_env, conn, penv)
            run('php', 'artisan', 'migrate', '--force', env=owner_env)
            run(*conn, '-d', 'li_test', '-f', str(ROOT / 'scripts/database/grant_runtime.sql'), env=penv)

            app_env = dict(base, DB_USERNAME='li_app', DB_PASSWORD=runtime)
            if include_foundation:
                # The existing concurrency workers expect the standard synthetic CI key.
                run('php', 'vendor/bin/phpunit', env=dict(app_env, CACHE_STORE='database',
                    APP_KEY='base64:' + base64.b64encode(bytes(32)).decode()))
            run('php', 'vendor/bin/phpunit', 'tests/Verification/LaboratoryReviewQueueTest.php', env=app_env)
            run('php', 'vendor/bin/phpunit', 'tests/Verification/Stage5ApprovalLedgerTest.php', env=app_env)
            run('php', 'vendor/bin/phpunit', 'tests/Verification/Stage4ReviewEvidenceTest.php', env=app_env)
            if include_restore:
                verify_populated_restore(folder, conn, app_env, penv)
            if include_browser:
                verify_browser(folder, owner_env, app_env, conn, penv, include_postmark)
                if not include_postmark:
                    if include_restore:
                        verify_browser_copy(folder, conn, penv)
                    # Run the user-facing entry point with its own private state and DB.
                    run('python3', '-B', str(ROOT / 'local-dev/run.py'), 'serve', '--verify',
                        env=dict(BASE, TMPDIR=str(folder)))
        finally:
            run('pg_ctl', '-D', str(pgdata), '-w', '-m', 'fast', 'stop', check=False)


if __name__ == '__main__':
    cli = argparse.ArgumentParser(description=__doc__)
    cli.add_argument('--foundation', action='store_true', help='run the normal Laravel regression suite first')
    cli.add_argument('--upgrade', action='store_true', help='also migrate a populated synthetic predecessor database')
    cli.add_argument('--restore', action='store_true', help='restore populated pilot data into a new disposable cluster')
    cli.add_argument('--browser', action='store_true', help='exercise the real pilot routes in disposable Chromium')
    cli.add_argument('--postmark-sandbox', action='store_true', help='send one blackhole-only Postmark Sandbox fixture during the browser rehearsal')
    args = cli.parse_args()
    if args.postmark_sandbox and (not args.browser or not all(os.environ.get(k) for k in (
        'LI_POSTMARK_SANDBOX_SERVER_TOKEN', 'LI_POSTMARK_SANDBOX_SERVER_ID', 'LI_POSTMARK_SANDBOX_FROM',
    ))):
        cli.error('--postmark-sandbox requires --browser and the securely injected Sandbox credentials')
    main(args.foundation, args.upgrade, args.restore, args.browser, args.postmark_sandbox)
