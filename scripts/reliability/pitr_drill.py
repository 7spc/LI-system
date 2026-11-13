#!/usr/bin/env python3
"""Disposable local PostgreSQL physical-backup/WAL replay drill; never targets production.
Requires initdb, pg_ctl, pg_basebackup, psql on PATH, an unprivileged OS user,
and two unused localhost ports. No existing cluster or data directory is touched.
"""
import argparse
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import time


def run(*args, timeout=60):
    result = subprocess.run(args, check=True, text=True, capture_output=True, timeout=timeout)
    return result.stdout.strip()


def sql(port, query):
    return run('psql', '-h', '127.0.0.1', '-p', str(port), '-d', 'postgres', '-At', '-v', 'ON_ERROR_STOP=1', '-c', query)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source-port', type=int, default=55440)
    parser.add_argument('--restore-port', type=int, default=55441)
    args = parser.parse_args()
    if args.source_port == args.restore_port:
        parser.error('Ports must differ')
    for binary in ('initdb', 'pg_ctl', 'pg_basebackup', 'psql'):
        if not shutil.which(binary):
            parser.error(f'Missing binary: {binary}')
    if os.geteuid() == 0:
        parser.error('Run as an unprivileged user')
    started = time.monotonic()
    with tempfile.TemporaryDirectory(prefix='li-pitr-') as folder:
        base = Path(folder)
        source, restore, archive = base/'source', base/'restore', base/'wal'
        archive.mkdir(mode=0o700)
        running = []
        try:
            run('initdb', '-D', str(source), '-A', 'trust', '--no-locale', '-E', 'UTF8')
            with (source/'postgresql.conf').open('a') as config:
                config.write(f"\nlisten_addresses='127.0.0.1'\nunix_socket_directories=''\nwal_level=replica\narchive_mode=on\narchive_command='test ! -f {archive}/%f && cp %p {archive}/%f'\n")
            run('pg_ctl', '-D', str(source), '-l', str(base/'source.log'), '-o', f'-p {args.source_port}', '-w', 'start')
            running.append(source)
            sql(args.source_port, "CREATE TABLE drill_records(id int PRIMARY KEY, tenant text NOT NULL); INSERT INTO drill_records VALUES (1,'tenant_a'); CREATE ROLE drill_reader LOGIN; GRANT SELECT ON drill_records TO drill_reader; ALTER TABLE drill_records ENABLE ROW LEVEL SECURITY; ALTER TABLE drill_records FORCE ROW LEVEL SECURITY; CREATE POLICY tenant_policy ON drill_records USING(tenant=current_setting('li.tenant',true));")
            run('pg_basebackup', '-h', '127.0.0.1', '-p', str(args.source_port), '-D', str(restore), '-X', 'stream', '--checkpoint=fast')
            sql(args.source_port, "INSERT INTO drill_records VALUES (2,'tenant_b')")
            sql(args.source_port, "SELECT pg_create_restore_point('li_verified_target')")
            sql(args.source_port, "INSERT INTO drill_records VALUES (3,'after_target'); SELECT pg_switch_wal();")
            # Wait boundedly for completed WAL to reach the archive.
            deadline = time.monotonic() + 30
            while time.monotonic() < deadline:
                if sql(args.source_port, 'SELECT archived_count FROM pg_stat_archiver').isdigit() and int(sql(args.source_port, 'SELECT archived_count FROM pg_stat_archiver')) >= 2:
                    break
                time.sleep(0.1)
            else:
                raise RuntimeError('WAL archiving did not complete within 30 seconds')
            (restore/'recovery.signal').touch()
            with (restore/'postgresql.auto.conf').open('a') as config:
                config.write(f"\narchive_mode=off\nrestore_command='cp {archive}/%f %p'\nrecovery_target_name='li_verified_target'\nrecovery_target_action='promote'\n")
            recovery_started = time.monotonic()
            run('pg_ctl', '-D', str(restore), '-l', str(base/'restore.log'), '-o', f'-p {args.restore_port}', '-w', 'start')
            running.append(restore)
            assert sql(args.restore_port, 'SELECT string_agg(id::text,\',\' ORDER BY id) FROM drill_records') == '1,2', 'Restore passed the target or lost pre-target writes'
            assert sql(args.restore_port, "SET ROLE drill_reader; SELECT count(*) FROM drill_records").splitlines()[-1] == '0', 'Missing tenant context leaked rows'
            assert sql(args.restore_port, "SET ROLE drill_reader; SET li.tenant='tenant_a'; SELECT count(*) FROM drill_records").splitlines()[-1] == '1', 'Tenant RLS failed after restore'
            print(json.dumps({'result':'PASS','checks':['physical_base_backup','continuous_WAL_archive','named_point_recovery','post_target_write_excluded','RLS_preserved'], 'synthetic_recovery_seconds':round(time.monotonic()-recovery_started,3), 'total_seconds':round(time.monotonic()-started,3), 'production_RTO_RPO':'NOT VERIFIED'}))
        finally:
            for directory in reversed(running):
                subprocess.run(['pg_ctl','-D',str(directory),'-m','immediate','stop'],capture_output=True,timeout=30)

if __name__ == '__main__':
    main()
