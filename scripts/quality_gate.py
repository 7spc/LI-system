#!/usr/bin/env python3
"""Dependency-free, executable quality contract for LI-system's current repository.
This validates traceability and honest evidence, not unimplemented application behavior.
"""
from __future__ import annotations
import argparse
import pathlib
import re
import sys

ROOT = pathlib.Path(__file__).resolve().parents[1]
REQUIRED = {
    "PROJECT_MAP.md", "AGENTS.md", "FEATURE_CHECKLIST.md",
    "IMPLEMENTATION_BLUEPRINT.md", "docs/security/SECURITY_FOUNDATION_S0.md",
    "docs/security/SECURITY_TEST_MATRIX.md", "docs/quality/TEST_STRATEGY.md",
    "docs/quality/QUALITY_GATES.md", "docs/quality/TEST_EVIDENCE.md",
    "docs/quality/REQUIREMENT_TRACEABILITY.md",
}
CATEGORIES = ("unit", "integration", "api", "database", "security",
              "clinical", "e2e", "frontend", "device", "performance",
              "scalability", "reliability", "recovery", "compatibility",
              "regression", "deployment", "observability")
def checks():
    errors = []
    for path in sorted(REQUIRED):
        p = ROOT / path
        if not p.is_file() or not p.read_text(encoding="utf-8").strip():
            errors.append("Missing or empty: " + path)
    strategy = ROOT / "docs/quality/TEST_STRATEGY.md"
    if strategy.exists():
        content = strategy.read_text(encoding="utf-8").lower()
        for category in CATEGORIES:
            if not re.search(r"\b" + re.escape(category) + r"\b", content):
                errors.append("Missing testing category: " + category)
    gates = ROOT / "docs/quality/QUALITY_GATES.md"
    if gates.exists():
        content = gates.read_text(encoding="utf-8")
        for token in ("PASS", "FAIL", "NOT RUN", "BLOCKED", "M0", "M7"):
            if token not in content:
                errors.append("Missing quality gate concept: " + token)
    evidence = ROOT / "docs/quality/TEST_EVIDENCE.md"
    if evidence.exists():
        content = evidence.read_text(encoding="utf-8")
        for token in ("commit SHA", "command", "environment", "NOT RUN", "artifact"):
            if token not in content:
                errors.append("Missing evidence field: " + token)
    return errors

def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--strict", action="store_true", help="Fail on contract errors (default also fails)")
    parser.parse_args()
    errors = checks()
    if errors:
        for e in errors: print("FAIL:", e)
        print(f"QUALITY CONTRACT FAIL: {len(errors)} issues")
        return 1
    print(f"QUALITY CONTRACT PASS: {len(REQUIRED)} required files; {len(CATEGORIES)} categories")
    print("Scope: repository documentation and test-policy contract only.")
    print("Application tests, security scans, clinical validation and performance: NOT RUN.")
    return 0

if __name__ == "__main__":
    sys.exit(main())
