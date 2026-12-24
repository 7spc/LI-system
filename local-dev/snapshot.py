"""Cold physical copy for the synthetic PG17 sandbox. No host export."""
import fcntl
from pathlib import Path
import shutil
import durable


def clone(source, target):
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
            shutil.copytree(live, pending, dirs_exist_ok=True)
            durable.read(pending / 'instance.json')
            durable.read(pending / 'inbox.json')
            pending.rename(target / 'live')


if __name__ == '__main__':
    clone(Path('/source/pilot'), Path('/var/lib/li/pilot'))
    print('Cold copy complete. Original volume unchanged.')
