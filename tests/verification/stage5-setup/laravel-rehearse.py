"""Run the Laravel session test and optionally its foundation regressions in a disposable cluster."""

import argparse
import base64
import os
from pathlib import Path
import secrets
import socket
import subprocess
import tempfile


HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
LEDGER_MIGRATION = '2026_12_05_000001_create_laboratory_approval_ledger.php'
BINDING_MIGRATION = '2026_12_06_000002_bind_laboratory_approval_to_review_evidence.php'
BASE = {k: os.environ[k] for k in ('PATH', 'PHPRC', 'LD_LIBRARY_PATH', 'LANG') if k in os.environ}


def run(*args, env=BASE, data=None, check=True):
    return subprocess.run(args, cwd=ROOT / 'backend', env=env, input=data, text=True, check=check, timeout=240)


def migrate_before(name, database, owner_env):
    env = dict(owner_env, DB_DATABASE=database)
    migration_dir = ROOT / 'backend/database/migrations'
    paths = sorted(p.name for p in migration_dir.glob('*.php') if p.name < name)
    run('php', 'artisan', 'migrate', '--force',
        *(f'--path=database/migrations/{path}' for path in paths), env=env)
    return env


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


def main(include_foundation, include_upgrade):
    if not (ROOT / 'backend/vendor/bin/phpunit').is_file():
        raise SystemExit('Install the locked backend dependencies before running this rehearsal.')
    with tempfile.TemporaryDirectory(prefix='li-stage5-laravel-') as temp:
        folder = Path(temp)
        pgdata = folder / 'pg'
        pwd_file = folder / 'pgpw'
        admin = secrets.token_hex(24)
        runtime = secrets.token_hex(24)
        reviewer = secrets.token_hex(24)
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
                verify_ledger_upgrade(owner_env, conn, penv)
                verify_binding_upgrade(owner_env, conn, penv)
            run('php', 'artisan', 'migrate', '--force', env=owner_env)
            run(*conn, '-d', 'li_test', '-f', str(ROOT / 'scripts/database/grant_runtime.sql'), env=penv)

            app_env = dict(base, DB_USERNAME='li_app', DB_PASSWORD=runtime)
            if include_foundation:
                # The existing concurrency workers expect the standard synthetic CI key.
                run('php', 'vendor/bin/phpunit', env=dict(app_env, CACHE_STORE='database',
                    APP_KEY='base64:' + base64.b64encode(bytes(32)).decode()))
            run('php', 'vendor/bin/phpunit', 'tests/Verification/Stage5ApprovalLedgerTest.php', env=app_env)
            run('php', 'vendor/bin/phpunit', 'tests/Verification/Stage4ReviewEvidenceTest.php', env=app_env)
            for name in ('schema.sql', 'enrollment.sql', 'activation.sql', 'laravel-session.sql', 'approval-handoff.sql'):
                run(*conn, '-d', 'li_test', '-v', 'fixture_database=li_test', '-f', str(HERE / name), env=penv)
            run(*conn, '-d', 'li_test', env=penv,
                data=f"ALTER ROLE stage5_review_writer PASSWORD '{reviewer}';")
            run('php', 'vendor/bin/phpunit', 'tests/Verification/Stage5LaravelSessionTest.php',
                env=dict(app_env, STAGE5_REVIEWER_PASSWORD=reviewer))
        finally:
            run('pg_ctl', '-D', str(pgdata), '-w', '-m', 'fast', 'stop', check=False)


if __name__ == '__main__':
    cli = argparse.ArgumentParser(description=__doc__)
    cli.add_argument('--foundation', action='store_true', help='run the normal Laravel regression suite first')
    cli.add_argument('--upgrade', action='store_true', help='also migrate a populated synthetic predecessor database')
    args = cli.parse_args()
    main(args.foundation, args.upgrade)
