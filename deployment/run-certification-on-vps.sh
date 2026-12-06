#!/usr/bin/env bash
# Run on VPS to certify production and run load tests.
# Usage: sudo bash deployment/run-certification-on-vps.sh
# Prereq: /ping returns 200 (fix 500 first if needed).

set -e
APP_ROOT=/var/www/dar-elkhebra
HOST_HEADER="${CERT_HOST:-dar-elkhebra.rootk-eg.com}"
BASE_URL="http://127.0.0.1"

echo "=== Phase 1: production:verify ==="
cd "$APP_ROOT"
php artisan production:verify --strict-drivers || exit 1

echo ""
echo "=== Phase 2: Domain check (/ping) ==="
STATUS=$(curl -s -o /dev/null -w "%{http_code}" --max-time 5 -H "Host: $HOST_HEADER" "$BASE_URL/ping" || echo "000")
if [ "$STATUS" != "200" ]; then
  echo "FAIL: /ping returned $STATUS (expected 200). Fix app then re-run."
  exit 1
fi
echo "OK: /ping = 200"

echo ""
echo "=== Phase 3: Load test (wrk) ==="
if ! command -v wrk &>/dev/null; then
  echo "Install wrk: apt-get install -y wrk"
  exit 1
fi
for C in 500 1000 1500; do
  echo "--- Connections: $C, 60s ---"
  wrk -t16 -c"$C" -d60s -H "Host: $HOST_HEADER" "$BASE_URL/ping" 2>&1 || true
done

echo ""
echo "=== Done. Fill PRODUCTION-CERTIFICATION-REPORT.md with the wrk metrics above. ==="
