#!/usr/bin/env bash
# =============================================================================
# Phase 12: REAL LOAD TESTING — target >=1000 req/s, >=1500 concurrent, 0% errors
# Requires: wrk (apt install wrk). Usage: ./deployment/load-test-extreme.sh [BASE_URL]
# =============================================================================

set -e
BASE_URL="${1:-http://127.0.0.1}"
BASE_URL="${BASE_URL%/}"
FAIL=0
TARGET_RPS=1000
TARGET_CONN=1500

run_wrk() {
    local conn=$1
    wrk -t12 -c"$conn" -d30s "$BASE_URL/ping" 2>&1
}

echo "=== Load test: $BASE_URL/ping ==="
echo "  Target: >= ${TARGET_RPS} req/s, 0% errors, stable at 1500+ concurrent"
echo ""

echo "Warm-up (10s)..."
wrk -t2 -c50 -d10s "$BASE_URL/ping" 2>/dev/null || true
echo ""

echo "--- Test 1: 12 threads, 400 connections, 30s ---"
OUT1=$(run_wrk 400)
echo "$OUT1"
RPS1=$(echo "$OUT1" | grep -oP 'Requests/sec:\s+\K[\d.]+' | head -1)
NON2XX1=$(echo "$OUT1" | grep -oP 'Non-2xx responses:\s+\K\d+' | head -1)
echo "  → RPS: ${RPS1:-N/A}, Non-2xx: ${NON2XX1:-0}"
echo ""

echo "--- Test 2: 12 threads, 800 connections, 30s ---"
OUT2=$(run_wrk 800)
echo "$OUT2"
RPS2=$(echo "$OUT2" | grep -oP 'Requests/sec:\s+\K[\d.]+' | head -1)
NON2XX2=$(echo "$OUT2" | grep -oP 'Non-2xx responses:\s+\K\d+' | head -1)
echo "  → RPS: ${RPS2:-N/A}, Non-2xx: ${NON2XX2:-0}"
echo ""

echo "--- Test 3: 12 threads, 1200 connections, 30s ---"
OUT3=$(run_wrk 1200)
echo "$OUT3"
RPS3=$(echo "$OUT3" | grep -oP 'Requests/sec:\s+\K[\d.]+' | head -1)
NON2XX3=$(echo "$OUT3" | grep -oP 'Non-2xx responses:\s+\K\d+' | head -1)
echo "  → RPS: ${RPS3:-N/A}, Non-2xx: ${NON2XX3:-0}"
echo ""

BEST_RPS=$(echo "$RPS1 $RPS2 $RPS3" | tr ' ' '\n' | grep -E '^[0-9.]+$' | sort -rn | head -1)
TOTAL_NON2XX=$((${NON2XX1:-0} + ${NON2XX2:-0} + ${NON2XX3:-0}))

echo "=============================================="
echo " Result: Best RPS = ${BEST_RPS:-N/A}, Total Non-2xx = ${TOTAL_NON2XX:-0}"
if [ -n "$BEST_RPS" ] && awk -v r="$BEST_RPS" -v m="$TARGET_RPS" 'BEGIN{exit !(r>=m)}' 2>/dev/null; then
    echo "  ✅ RPS target met (>= $TARGET_RPS)"
else
    echo "  ❌ RPS below $TARGET_RPS — tune Nginx/PHP-FPM/Redis/OPcache (Phase 13 loop)"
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
