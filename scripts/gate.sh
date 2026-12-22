#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

cmd="${1:-verify-all}"

run_lint() {
  find . \( -path ./vendor -o -path ./node_modules -o -path ./.git -o -path ./lib \) -prune -o -name '*.php' -print0 | xargs -0 -n1 -P 8 php -l >/dev/null
  if [ -f lib/wenpai-admin-ui/VENDOR_MANIFEST.sha256 ]; then
    (cd lib/wenpai-admin-ui && grep -v '^#' VENDOR_MANIFEST.sha256 | sha256sum -c - >/dev/null)
  fi
  python3 lib/wenpai-admin-ui/scripts/wenpai-admin-lint.py --plugin-root "$ROOT"
  python3 scripts/public-docs-gate.py --cwd "$ROOT"
  echo "LINT PASS"
}

run_test() {
  php tests/run.php
  for suite in tests/test-*.php; do
    [ -f "$suite" ] && php "$suite"
  done
  echo "TEST PASS"
}

run_package() {
  local tmp_zip="${TMPDIR:-/tmp}/wpsss-gate-$$.zip"
  trap 'rm -f "$tmp_zip" "$tmp_zip.sha256"' RETURN
  python3 scripts/build-candidate.py --output "$tmp_zip"
  unzip -tq "$tmp_zip"
  echo "PACKAGE PASS"
}

case "$cmd" in
  lint) run_lint ;;
  test) run_test ;;
  package) run_package ;;
  verify-all)
    run_lint
    run_test
    run_package
    ;;
  *) echo "Usage: $0 {lint|test|package|verify-all}" >&2; exit 2 ;;
esac
