import sys
import tempfile
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / "scripts" / "reliability"))
from postgres_encrypted_backup import validate


class PostgresBackupConfigTests(unittest.TestCase):
    def test_valid_config(self):
        with tempfile.TemporaryDirectory() as directory:
            validate("li_system", "age1" + "a" * 50, Path(directory))

    def test_invalid_database(self):
        with tempfile.TemporaryDirectory() as directory:
            for name in ("", "../test", "db;drop", "x" * 64):
                with self.subTest(name=name), self.assertRaises(ValueError):
                    validate(name, "age1" + "a" * 50, Path(directory))

    def test_invalid_recipient(self):
        with tempfile.TemporaryDirectory() as directory:
            with self.assertRaises(ValueError):
                validate("li_system", "not-a-recipient", Path(directory))

    def test_missing_directory(self):
        with tempfile.TemporaryDirectory() as directory:
            with self.assertRaises(ValueError):
                validate("li_system", "age1" + "a" * 50, Path(directory) / "missing")


if __name__ == "__main__":
    unittest.main()
