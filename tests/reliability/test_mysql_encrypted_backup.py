import os
from pathlib import Path
import sys
import tempfile
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / "scripts" / "reliability"))
from mysql_encrypted_backup import valid_identifier, validate_config


class BackupConfigurationTests(unittest.TestCase):
    def test_database_name(self):
        self.assertEqual(valid_identifier("li_system_1"), "li_system_1")
        for value in ("", "li-system", "db;DROP", "../db", "x" * 65):
            with self.subTest(value=value), self.assertRaises(ValueError):
                valid_identifier(value)

    def test_defaults_file_permissions(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            secret = root / "mysql.cnf"
            secret.write_text("[client]\nuser=backup\n", encoding="utf-8")
            os.chmod(secret, 0o600)
            recipient = "age1" + "a" * 50
            self.assertEqual(validate_config("lab", secret, recipient, root)[0], secret)
            os.chmod(secret, 0o644)
            with self.assertRaisesRegex(ValueError, "0600"):
                validate_config("lab", secret, recipient, root)

    def test_reject_invalid_recipient(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            secret = root / "mysql.cnf"
            secret.write_text("[client]\n", encoding="utf-8")
            os.chmod(secret, 0o600)
            with self.assertRaisesRegex(ValueError, "recipient"):
                validate_config("lab", secret, "plaintext", root)


if __name__ == "__main__":
    unittest.main()
