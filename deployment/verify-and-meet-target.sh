#!/usr/bin/env bash
# =============================================================================
# VERIFY + MEET TARGET — run locally and on server; repeat until 1000/5000 req/s
# Usage:
#   Local (no wrk):  bash deployment/verify-and-meet-target.sh local
#   Server (wrk):    bash deployment/verify-and-meet-target.sh server [LB_URL]
# =============================================================================

set -e
MODE="${1:-local}"
BASE_URL="${2:-http://127.0.0.1}"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

echo "=== Verify and meet target (mode=$MODE) ==="

# --- Step 1: Laravel caches (route first after clear so config:cache can load app) ---
echo "[1/4] Building Laravel caches..."
php artisan optimize:clear --quiet
php artisan route:cache --quiet
bash deployment/scripts/apply-config-cache-policy.sh --quiet
php artisan view:cache --quiet
php artisan event:cache --quiet 2>/dev/null || true
echo "  Done."

# --- Step 2: Smoke tests (former Critical file list; phpunit Critical suite removed — it duplicated Unit/Feature) ---
echo "[2/4] Running smoke tests..."
SMOKE=(
  tests/Unit/ControllerResponseTraitTest.php
  tests/Unit/ExampleTest.php
  tests/Unit/SystemNotificationTest.php
  tests/Feature/Api/HealthControllerTest.php
  tests/Feature/Api/ApiErrorEnvelopeTest.php
  tests/Feature/PingEndpointTest.php
)
if php -d max_execution_time=0 artisan test "${SMOKE[@]}" --quiet 2>&1; then
    echo "  Smoke tests passed."
else
    echo "  FAIL: Smoke tests failed. Fix tests or code then re-run."
    exit 1
fi

# --- Step 3: Local stress (no 5xx) ---
echo "[3/4] Local stress (50 requests)..."
if php deployment/stress-test-local.php 50 2>&1 | tail -1 | grep -q "5xx/other=0"; then
    echo "  No 5xx in stress test."
else
    echo "  WARN: Stress test had 5xx or errors. Check app."
fi

# --- Step 3b: On server, run production:verify (Redis/cache/session) ---
# php artisan production:verify --strict-drivers  # run on server

# --- Step 4: Server-side load test (only when mode=server and wrk available) ---
echo "[4/4] Load test (target 1000 req/s single-server, 5000 req/s distributed)..."
if [ "$MODE" = "server" ] && command -v wrk >/dev/null 2>&1; then
    echo "  Running wrk -t12 -c400 -d30s $BASE_URL/ping"
    OUT=$(wrk -t12 -c400 -d30s "$BASE_URL/ping" 2>&1)
    echo "$OUT"
    RPS=$(echo "$OUT" | grep -oP 'Requests/sec:\s+\K[\d.]+' | head -1)
    NON2XX=$(echo "$OUT" | grep -oP 'Non-2xx responses:\s+\K\d+' | head -1)
    echo ""
    echo "  Result: RPS=${RPS:-N/A}, Non-2xx=${NON2XX:-0}"
    if [ -n "$RPS" ] && [ -n "$NON2XX" ]; then
        if awk -v r="$RPS" 'BEGIN{exit !(r>=1000)}' 2>/dev/null && [ "${NON2XX:-1}" -eq 0 ]; then
            echo "  ✅ Target met (>=1000 req/s, 0% errors). For 5000 req/s use distributed setup and load-test-distributed.sh"
        else
            echo "  ❌ Below target. Repeat: tune PHP-FPM/Nginx/Redis/OPcache, add app servers, then re-run this script."
            exit 1
        fi
    fi
else
    echo "  Skip (mode=local or wrk not installed). On server run: wrk -t12 -c400 -d30s $BASE_URL/ping"
    echo "  Target: single-server >=1000 req/s, distributed >=5000 req/s. See deployment/PERFORMANCE-DEPLOYMENT-MASTER.md and deployment/distributed/README-DISTRIBUTED.md"
fi

echo "=== Done ==="
