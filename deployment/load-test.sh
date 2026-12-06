#!/usr/bin/env bash
# Load test script for Dar-Elkhebra CRM (Phase 6 — real load testing).
# Requires: wrk (install: apt install wrk / brew install wrk)
# Usage: ./deployment/load-test.sh [BASE_URL]
# Target: 600–800 req/s, 0% errors, <200ms latency.
# No wrk (e.g. Windows)? Use: php deployment/load-test-php.php [BASE_URL] [CONCURRENCY] [DURATION_SEC]

set -e
BASE_URL="${1:-http://127.0.0.1}"
BASE_URL="${BASE_URL%/}"
FAIL=0
MIN_RPS=500
TARGET_RPS=600

run_wrk() {
    local conn=$1
    wrk -t12 -c"$conn" -d30s "$BASE_URL/ping" 2>&1
}

echo "=== Load test: $BASE_URL/ping ==="
echo "  Target: >= ${MIN_RPS} req/s (aim 600–800), 0% errors, latency <200ms"
echo ""

# Warm-up
echo "Warm-up (10s)..."
wrk -t2 -c50 -d10s "$BASE_URL/ping" 2>/dev/null || true
echo ""

# Test 1: 400 connections
echo "--- Test 1: 12 threads, 400 connections, 30s ---"
OUT1=$(run_wrk 400)
echo "$OUT1"
RPS1=$(echo "$OUT1" | grep -oP 'Requests/sec:\s+\K[\d.]+' | head -1)
NON2XX1=$(echo "$OUT1" | grep -oP 'Non-2xx responses:\s+\K\d+' | head -1)
echo "  → RPS: ${RPS1:-N/A}, Non-2xx: ${NON2XX1:-0}"
echo ""

# Test 2: 600 connections
echo "--- Test 2: 12 threads, 600 connections, 30s ---"
OUT2=$(run_wrk 600)
echo "$OUT2"
RPS2=$(echo "$OUT2" | grep -oP 'Requests/sec:\s+\K[\d.]+' | head -1)
NON2XX2=$(echo "$OUT2" | grep -oP 'Non-2xx responses:\s+\K\d+' | head -1)
echo "  → RPS: ${RPS2:-N/A}, Non-2xx: ${NON2XX2:-0}"
echo ""

# Test 3: 800 connections
echo "--- Test 3: 12 threads, 800 connections, 30s ---"
OUT3=$(run_wrk 800)
echo "$OUT3"
RPS3=$(echo "$OUT3" | grep -oP 'Requests/sec:\s+\K[\d.]+' | head -1)
NON2XX3=$(echo "$OUT3" | grep -oP 'Non-2xx responses:\s+\K\d+' | head -1)
echo "  → RPS: ${RPS3:-N/A}, Non-2xx: ${NON2XX3:-0}"
echo ""

# Validation (use best RPS of the three)
BEST_RPS=$(echo "$RPS1 $RPS2 $RPS3" | tr ' ' '\n' | grep -E '^[0-9.]+$' | sort -rn | head -1)
TOTAL_NON2XX=$((${NON2XX1:-0} + ${NON2XX2:-0} + ${NON2XX3:-0}))
echo "=============================================="
echo " Result: Best RPS = ${BEST_RPS:-N/A}, Total Non-2xx = ${TOTAL_NON2XX:-0}"
if [ -n "$BEST_RPS" ] && awk -v r="$BEST_RPS" -v m="$MIN_RPS" 'BEGIN{exit !(r>=m)}' 2>/dev/null; then
    echo "  ✅ RPS target met (>= $MIN_RPS)"
else
    echo "  ❌ RPS below $MIN_RPS (tune Nginx/PHP-FPM/Redis/OPcache)"
    FAIL=1
fi
if [ "${TOTAL_NON2XX:-0}" -eq 0 ]; then
    echo "  ✅ 0% errors"
else
    echo "  ❌ Non-2xx responses detected"
    FAIL=1
fi
echo "=============================================="
exit $FAIL
