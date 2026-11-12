import hashlib
import json
import tempfile
import unittest
from datetime import datetime, timedelta, timezone
from pathlib import Path
import sys

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / "scripts" / "reliability"))
from check_backup import verify


class BackupCheckTests(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.root = Path(self.tmp.name)
        self.data = self.root / "backup.bin"
        self.data.write_bytes(b"synthetic test backup")
        self.now = datetime(2026, 11, 12, tzinfo=timezone.utc)
        self.manifest = self.root / "manifest.json"
        self.payload = {
            "version": 1,
            "completed_at": self.now.isoformat(),
            "artifacts": [{"path": "backup.bin", "sha256": hashlib.sha256(self.data.read_bytes()).hexdigest()}],
        }
        self.write()

    def write(self):
        self.manifest.write_text(json.dumps(self.payload), encoding="utf-8")

    def test_valid(self):
        self.assertEqual(verify(self.manifest, self.root, 10, self.now), 1)

    def test_tampered(self):
        self.data.write_bytes(b"corrupt")
        with self.assertRaisesRegex(ValueError, "checksum"):
            verify(self.manifest, self.root, 10, self.now)

    def test_stale(self):
        self.payload["completed_at"] = (self.now - timedelta(minutes=11)).isoformat()
        self.write()
        with self.assertRaisesRegex(ValueError, "stale"):
            verify(self.manifest, self.root, 10, self.now)

    def test_future_timestamp(self):
        self.payload["completed_at"] = (self.now + timedelta(minutes=1)).isoformat()
        self.write()
        with self.assertRaisesRegex(ValueError, "timestamp"):
            verify(self.manifest, self.root, 10, self.now)

    def test_path_traversal(self):
        self.payload["artifacts"][0]["path"] = "../outside"
        self.write()
        with self.assertRaises((ValueError, FileNotFoundError)):
            verify(self.manifest, self.root, 10, self.now)

    def test_empty(self):
        self.payload["artifacts"] = []
        self.write()
        with self.assertRaisesRegex(ValueError, "no backup"):
            verify(self.manifest, self.root, 10, self.now)

    def test_missing_artifact(self):
        self.data.unlink()
        with self.assertRaises(FileNotFoundError):
            verify(self.manifest, self.root, 10, self.now)


if __name__ == "__main__":
    unittest.main()
