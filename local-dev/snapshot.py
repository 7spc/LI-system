"""Cold physical copy for the synthetic PG17 sandbox. No host export."""
import fcntl
from pathlib import Path
import shutil
import durable


import hashlib
import sys


def digest(root):
    h = hashlib.sha256()
    for path in sorted(root.rglob('*')):
        if path.is_dir():
            continue
        if not path.is_file():
            raise RuntimeError('Unsupported file')
        with path.open('rb') as stream:
            h.update(path.relative_to(root).as_posix().encode()+b'\0')
            h.update(hashlib.file_digest(stream,'sha256').digest())
    return h.hexdigest()


def clone(source, target, restore=False):
    live = source / 'live'
    if not live.is_dir() or source.resolve() == target.resolve():
        raise RuntimeError('Missing source or identical destinations')
    with (source / 'writer.lock').open('rb') as guard:
        fcntl.flock(guard.fileno(), fcntl.LOCK_EX | fcntl.LOCK_NB)
        with durable.locked(target) as (pending, exists):
            if exists or (live / 'pg/postmaster.pid').exists():
                raise RuntimeError('Stop the source and choose a new empty target')
            if any(p.is_symlink() for p in live.rglob('*')):
                raise RuntimeError('Links are not supported')
            if (live / 'pg/PG_VERSION').read_text().strip() != '17':
                raise RuntimeError('Expected PostgreSQL 17')
            if durable.read(live / 'instance.json')['schema'] != 13:
                raise RuntimeError('Unsupported instance schema')
            durable.read(live / 'inbox.json')
            original = digest(live)
            if restore:
                manifest = source/'digest43.json'
                if manifest.exists():
                    if durable.read(manifest)['sha256'] != original:
                        raise RuntimeError('Backup integrity mismatch')
                else:
                    print('WARNING: no original checksum. Only copy consistency can be checked.')
            shutil.copytree(live, pending, dirs_exist_ok=True)
            durable.read(pending / 'instance.json')
            durable.read(pending / 'inbox.json')
            if digest(pending) != original:
                raise RuntimeError('Incomplete copy')
            if restore:
                (pending/'restored43').touch(mode=0o600)
            else:
                durable.store(target/'digest43.json', {'sha256':original})
            pending.rename(target / 'live')


if __name__ == '__main__':
    clone(Path('/source/pilot'), Path('/var/lib/li/pilot'), '--restore' in sys.argv)
    print('Cold copy complete. Original volume unchanged.')
