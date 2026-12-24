"""State belonging to the local pilot. No file is served from this directory."""
import contextlib
import fcntl
import json
import os
from pathlib import Path
import tempfile


def store(path, value):
    path = Path(path)
    fd, name = tempfile.mkstemp(dir=path.parent, prefix='.pending-')
    try:
        with os.fdopen(fd, 'w') as out:
            json.dump(value, out)
            out.flush()
            os.fsync(out.fileno())
        os.replace(name, path)
        directory = os.open(path.parent, os.O_RDONLY | os.O_DIRECTORY)
        try:
            os.fsync(directory)
        finally:
            os.close(directory)
    finally:
        Path(name).unlink(missing_ok=True)


def read(path):
    with os.fdopen(os.open(path, os.O_RDONLY | os.O_NOFOLLOW)) as src:
        stat = os.fstat(src.fileno())
        if stat.st_uid != os.getuid() or stat.st_mode & 0o077:
            raise RuntimeError('Local state permissions mismatch.')
        return json.load(src)


@contextlib.contextmanager
def locked(root):
    root = Path(root)
    root.mkdir(mode=0o700, parents=True, exist_ok=True)
    with (root/'writer.lock').open('a') as lock:
        try:
            fcntl.flock(lock.fileno(), fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError:
            raise RuntimeError('Another LI instance owns this data volume.') from None
        live = root/'live'
        if live.exists():
            if not all((live/name).is_file() for name in ('pg/PG_VERSION','instance.json','inbox.json')):
                raise RuntimeError('Incomplete LI data. Refusing to overwrite it.')
            yield live, True
        else:
            # Only a fully initialised directory is promoted to live. Preserve interrupted attempts.
            pending = Path(tempfile.mkdtemp(prefix='initialising-', dir=root))
            yield pending, False
