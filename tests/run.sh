#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

echo "== php -l =="
fail=0
while IFS= read -r -d '' file; do
  if ! php -l "$file" >/tmp/ftsw-phpl.out 2>&1; then
    cat /tmp/ftsw-phpl.out
    fail=1
  fi
done < <(find "$ROOT" -name '*.php' -not -path '*/vendor/*' -print0)
if [[ "$fail" -ne 0 ]]; then
  echo "php -l failed"
  exit 1
fi
echo "All PHP files passed php -l"

echo
echo "== crypto unit tests =="
php tests/test-crypto.php

echo
echo "== signed POST to mock webhook =="
PORT="${PORT:-8787}"
SECRET="${SECRET:-test-secret-value}"
PORT="$PORT" SECRET="$SECRET" node tests/mock-webhook.mjs >/tmp/ftsw-mock.log 2>&1 &
MOCK_PID=$!
cleanup() { kill "$MOCK_PID" 2>/dev/null || true; }
trap cleanup EXIT

for i in $(seq 1 30); do
  if curl -sf "http://127.0.0.1:${PORT}/health" >/dev/null; then
    break
  fi
  sleep 0.1
done

php tests/test-client.php "http://127.0.0.1:${PORT}/hook" "$SECRET"

# Second POST with the same entry hash should still be accepted by the mock
# (dedupe lives in WordPress + Apps Script). A bad secret must be rejected.
if php tests/test-client.php "http://127.0.0.1:${PORT}/hook" "wrong-secret"; then
  echo "expected signature rejection for a wrong secret"
  exit 1
fi
echo "ok  - wrong secret was rejected"

echo
echo "All smoke tests passed."
