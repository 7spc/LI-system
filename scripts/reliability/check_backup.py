#!/usr/bin/env python3
"""Fail-closed validation of a signed-by-process backup manifest (not a restore test).

Uses stdlib only. This verifies local artifact integrity and freshness; it does not
prove a backup can be restored, decrypt correctly, or meet an RPO.
"""
import argparse
import hashlib
import json
import os
from datetime import datetime, timezone
from pathlib import Path


def verify(manifest_path: Path, root: Path, max_age_minutes: int, now=None):
    now = now or datetime.now(timezone.utc)
    if max_age_minutes <= 0:
        raise ValueError("max age must be positive")
    manifest = json.loads(manifest_path.read_text(encoding="utf-8"))
    if not isinstance(manifest, dict) or manifest.get("version") != 1:
        raise ValueError("unsupported manifest")
    timestamp = datetime.fromisoformat(manifest["completed_at"].replace("Z", "+00:00"))
    if timestamp.tzinfo is None or timestamp > now:
        raise ValueError("invalid completion timestamp")
    if (now - timestamp).total_seconds() > max_age_minutes * 60:
        raise ValueError("backup is stale")
    artifacts = manifest.get("artifacts")
    if not isinstance(artifacts, list) or not artifacts:
        raise ValueError("no backup artifacts")
    root = root.resolve(strict=True)
    for entry in artifacts:
        relative = entry["path"]
        if not isinstance(relative, str) or not relative or os.path.isabs(relative):
            raise ValueError("invalid artifact path")
        candidate = (root / relative).resolve(strict=True)
        if not candidate.is_relative_to(root) or not candidate.is_file():
            raise ValueError("artifact outside root or not a file")
        digest = hashlib.sha256()
        with candidate.open("rb") as stream:
            for chunk in iter(lambda: stream.read(1024 * 1024), b""):
                digest.update(chunk)
        expected = entry.get("sha256")
        if not isinstance(expected, str) or len(expected) != 64 or digest.hexdigest() != expected.lower():
            raise ValueError("artifact checksum mismatch")
    return len(artifacts)


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--manifest", type=Path, required=True)
    parser.add_argument("--root", type=Path, required=True)
    parser.add_argument("--max-age-minutes", type=int, required=True)
    args = parser.parse_args()
    try:
        count = verify(args.manifest, args.root, args.max_age_minutes)
    except (OSError, KeyError, TypeError, ValueError, json.JSONDecodeError) as error:
        print(f"CRITICAL backup verification failed: {error}")
        return 2
    print(f"OK {count} local backup artifact(s) match manifest and freshness policy")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
