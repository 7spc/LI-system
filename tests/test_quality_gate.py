"""Tests for the executable repository quality contract; no application tests are claimed."""
import pathlib
import subprocess
import sys
import unittest

ROOT = pathlib.Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "scripts"))
import quality_gate

class QualityGateTests(unittest.TestCase):
    def test_contract_is_complete(self):
        self.assertEqual([], quality_gate.checks())

    def test_category_inventory_is_explicit(self):
        self.assertEqual(17, len(quality_gate.CATEGORIES))
        self.assertEqual(len(set(quality_gate.CATEGORIES)), len(quality_gate.CATEGORIES))

    def test_cli_reports_scope(self):
        result = subprocess.run(
            [sys.executable, str(ROOT / "scripts/quality_gate.py")],
            cwd=ROOT, capture_output=True, text=True, check=False)
        self.assertEqual(0, result.returncode, result.stderr + result.stdout)
        self.assertIn("Application tests, security scans, clinical validation and performance: NOT RUN.", result.stdout)

if __name__ == "__main__":
    unittest.main()
