#!/usr/bin/env python3
"""Stream a consistent MySQL logical dump through age encryption; no plaintext dump on disk.

Requires mysqldump, age, trusted MySQL defaults file and a preprovisioned age recipient.
Logical dumps alone do not implement PITR, HA, or guaranteed RPO.
"""
import argparse
from datetime import datetime, timezone
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import sys
import tempfile


def valid_identifier(value):
    if not re.fullmatch(r"[A-Za-z0-9_]{1,64}", value):
        raise ValueError("database name must be 1-64 ASCII letters, digits or underscores")
    return value


def validate_config(database, defaults_file, recipient, destination):
    valid_identifier(database)
    defaults_file = defaults_file.resolve(strict=True)
    if not defaults_file.is_file() or defaults_file.stat().st_mode & 0o077:
        raise ValueError("MySQL defaults file must be a regular file with mode 0600 or stricter")
    if not recipient.startswith("age1") or not re.fullmatch(r"age1[0-9a-z]{20,120}", recipient):
        raise ValueError("invalid age recipient")
    destination = destination.resolve(strict=True)
    if not destination.is_dir() or destination.is_symlink():
        raise ValueError("destination must be a trusted existing directory")
    return defaults_file, destination


def backup(database, defaults_file, recipient, destination):
    defaults_file, destination = validate_config(database, defaults_file, recipient, destination)
    stamp = datetime.now(timezone.utc).strftime("%Y%m%dT%H%M%SZ")
    base = f"{database}-{stamp}-{os.urandom(6).hex()}"
    encrypted_path = destination / (base + ".sql.age")
    manifest_path = destination / (base + ".manifest.json")
    flags = os.O_WRONLY | os.O_CREAT | os.O_EXCL
    try:
        fd = os.open(encrypted_path, flags, 0o600)
        with os.fdopen(fd, "wb") as encrypted:
            dump = subprocess.Popen(
                ["mysqldump", f"--defaults-extra-file={defaults_file}", "--single-transaction",
                 "--quick", "--set-gtid-purged=OFF", "--no-tablespaces",
                 "--routines", "--triggers", "--events", "--databases", database],
                stdout=subprocess.PIPE, stderr=subprocess.PIPE,
            )
            try:
                cipher = subprocess.Popen(["age", "-r", recipient], stdin=dump.stdout,
                                          stdout=encrypted, stderr=subprocess.PIPE)
                dump.stdout.close()
                _, cipher_err = cipher.communicate()
                dump_err = dump.stderr.read()
                dump_code = dump.wait()
            except BaseException:
                dump.kill()
                dump.wait()
                raise
            encrypted.flush()
            os.fsync(encrypted.fileno())
        if dump_code != 0 or cipher.returncode != 0:
            raise RuntimeError(f"backup commands failed: mysqldump={dump_code}, age={cipher.returncode}; consult restricted process logs")
        digest = hashlib.sha256()
        with encrypted_path.open("rb") as stream:
            for chunk in iter(lambda: stream.read(1024 * 1024), b""):
                digest.update(chunk)
        manifest = {
            "version": 1,
            "completed_at": datetime.now(timezone.utc).isoformat(),
            "artifacts": [{"path": encrypted_path.name, "sha256": digest.hexdigest()}],
            "encryption": "age",
            "database": database,
            "note": "Full logical backup only; not binlog PITR or restore evidence",
        }
        tmp_fd, tmp_name = tempfile.mkstemp(prefix=".manifest-", dir=destination)
        try:
            with os.fdopen(tmp_fd, "w", encoding="utf-8") as output:
                json.dump(manifest, output, indent=2)
                output.flush()
                os.fsync(output.fileno())
            os.replace(tmp_name, manifest_path)
        finally:
            if os.path.exists(tmp_name):
                os.unlink(tmp_name)
        return manifest_path
    except BaseException:
        encrypted_path.unlink(missing_ok=True)
        manifest_path.unlink(missing_ok=True)
        raise


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--database", required=True)
    parser.add_argument("--defaults-file", type=Path, required=True)
    parser.add_argument("--age-recipient", required=True)
    parser.add_argument("--destination", type=Path, required=True)
    args = parser.parse_args()
    try:
        manifest = backup(args.database, args.defaults_file, args.age_recipient, args.destination)
    except (OSError, ValueError, RuntimeError) as exc:
        print(f"CRITICAL encrypted backup failed: {type(exc).__name__}", file=sys.stderr)
        return 2
    print(f"Encrypted backup manifest created: {manifest}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
