#!/usr/bin/env python3
"""Prototype: stream pg_dump custom-format archive through age encryption.

Not a physical base backup, WAL archiver, PITR system or tested restore.
"""
import argparse
import hashlib
import json
import os
from datetime import datetime, timezone
from pathlib import Path
import re
import subprocess
import sys


def validate(database, recipient, destination):
    if not re.fullmatch(r"[A-Za-z0-9_]{1,63}", database):
        raise ValueError("invalid database identifier")
    if not re.fullmatch(r"age1[0-9a-z]{20,120}", recipient):
        raise ValueError("invalid public recipient")
    if destination.is_symlink() or not destination.is_dir():
        raise ValueError("destination must be a trusted existing directory")


def backup(database, recipient, destination):
    validate(database, recipient, destination)
    basename = datetime.now(timezone.utc).strftime("%Y%m%dT%H%M%SZ") + "-" + os.urandom(6).hex()
    artifact = destination / ("postgres-" + basename + ".dump.age")
    manifest_path = destination / ("postgres-" + basename + ".manifest.json")
    try:
        fd = os.open(artifact, os.O_CREAT | os.O_EXCL | os.O_WRONLY, 0o600)
        with os.fdopen(fd, "wb") as output:
            dump = subprocess.Popen(["pg_dump", "--format=custom", "--no-owner", "--no-acl", "--dbname", database],
                                    stdout=subprocess.PIPE, stderr=subprocess.DEVNULL)
            try:
                cipher = subprocess.Popen(["age", "-r", recipient], stdin=dump.stdout, stdout=output, stderr=subprocess.DEVNULL)
                dump.stdout.close()
                cipher_code = cipher.wait()
                dump_code = dump.wait()
            except BaseException:
                dump.kill()
                dump.wait()
                raise
            output.flush()
            os.fsync(output.fileno())
        if dump_code != 0 or cipher_code != 0:
            raise RuntimeError("dump or encryption process failed")
        digest = hashlib.sha256()
        with artifact.open("rb") as stream:
            for chunk in iter(lambda: stream.read(1024 * 1024), b""):
                digest.update(chunk)
        manifest = {"version": 1, "completed_at": datetime.now(timezone.utc).isoformat(),
                    "artifacts": [{"path": artifact.name, "sha256": digest.hexdigest()}],
                    "engine": "postgresql", "format": "pg_dump custom encrypted with age"}
        temporary = manifest_path.with_suffix(".tmp")
        with temporary.open("x", encoding="utf-8") as output:
            json.dump(manifest, output)
            output.flush()
            os.fsync(output.fileno())
        os.replace(temporary, manifest_path)
        return manifest_path
    except BaseException:
        artifact.unlink(missing_ok=True)
        manifest_path.unlink(missing_ok=True)
        raise


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--database", required=True)
    parser.add_argument("--age-recipient", required=True)
    parser.add_argument("--destination", required=True, type=Path)
    args = parser.parse_args()
    try:
        print(backup(args.database, args.age_recipient, args.destination))
    except (OSError, ValueError, RuntimeError):
        print("CRITICAL: PostgreSQL encrypted backup failed", file=sys.stderr)
        return 2
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
