#!/usr/bin/env bash
# Disposable native test run. Keep raw logs outside source control.
set -euo pipefail
cd "$(dirname "$0")/.."
umask 077
export TMPDIR="$(mktemp -d)"
trap 'rmdir "$TMPDIR" 2>/dev/null || true' EXIT
python3 -B -m unittest discover -s local-dev
for suite in directory portal landing; do node "local-dev/$suite-unit.cjs"; done
php local-dev/domain44.php
python3 -B local-dev/run.py serve --check-intake
python3 -B local-dev/run.py serve --verify
echo 'PASS combined local run'
