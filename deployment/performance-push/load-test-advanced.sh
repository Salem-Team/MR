#!/usr/bin/env bash
# =============================================================================
# PHASE 1: REAL LOAD TESTING (ADVANCED) — 60s, 400/800/1200 conn, latency capture
# Target: ≥1000 req/s, ≥1500 concurrent, <150ms (cached) / <300ms (DB), 0% errors
# Usage: ./deployment/performance-push/load-test-advanced.sh [BASE_URL]
# =============================================================================

set -e
BASE_URL="${1:-http://127.0.0.1}"
BASE_URL="${BASE_URL%/}"
DURATION=60
TARGET_RPS=1000
FAIL=0

run_wrk() {
    local conn=$1
    wrk -t12 -c"$conn" -d"${DURATION}s" "$BASE_URL/ping" 2>&1
}

echo "=== REAL LOAD TEST (ADVANCED) ==="
echo "  URL: $BASE_URL/ping"
echo "  Duration: ${DURATION}s per run. Target: ≥${TARGET_RPS} req/s, 0% errors, latency <150ms (cached) / <300ms (DB)"
echo ""

echo "Warm-up (12 threads, 100 conn, 15s)..."
wrk -t12 -c100 -d15s "$BASE_URL/ping" 2>/dev/null || true
echo ""

echo "--- Run 1: 12 threads, 400 connections, ${DURATION}s ---"
OUT1=$(run_wrk 400)
echo "$OUT1"
RPS1=$(echo "$OUT1" | grep -oP 'Requests/sec:\s+\K[\d.]+' | head -1)
NON1=$(echo "$OUT1" | grep -oP 'Non-2xx responses:\s+\K\d+' | head -1)
echo "  → RPS: ${RPS1:-N/A}, Non-2xx: ${NON1:-0}"
echo ""

echo "--- Run 2: 12 threads, 800 connections, ${DURATION}s ---"
OUT2=$(run_wrk 800)
echo "$OUT2"
RPS2=$(echo "$OUT2" | grep -oP 'Requests/sec:\s+\K[\d.]+' | head -1)
NON2=$(echo "$OUT2" | grep -oP 'Non-2xx responses:\s+\K\d+' | head -1)
echo "  → RPS: ${RPS2:-N/A}, Non-2xx: ${NON2:-0}"
echo ""

echo "--- Run 3: 12 threads, 1200 connections, ${DURATION}s ---"
OUT3=$(run_wrk 1200)
echo "$OUT3"
RPS3=$(echo "$OUT3" | grep -oP 'Requests/sec:\s+\K[\d.]+' | head -1)
NON3=$(echo "$OUT3" | grep -oP 'Non-2xx responses:\s+\K\d+' | head -1)
echo "  → RPS: ${RPS3:-N/A}, Non-2xx: ${NON3:-0}"
echo ""

BEST_RPS=$(echo "$RPS1 $RPS2 $RPS3" | tr ' ' '\n' | grep -E '^[0-9.]+$' | sort -rn | head -1)
TOTAL_NON=$((${NON1:-0} + ${NON2:-0} + ${NON3:-0}))

echo "=============================================="
echo " RESULT (REAL MEASURED)"
echo "  Max req/s:     ${BEST_RPS:-N/A}"
echo "  Total Non-2xx: ${TOTAL_NON:-0}"
echo "  Target:        ≥${TARGET_RPS} req/s, 0% errors"
if [ -n "$BEST_RPS" ] && awk -v r="$BEST_RPS" -v m="$TARGET_RPS" 'BEGIN{exit !(r>=m)}' 2>/dev/null; then
    echo "  ✅ RPS target met"
else
    echo "  ❌ RPS below target — run performance-loop, tune PHP-FPM/Redis/DB"
    FAIL=1
fi
[ "${TOTAL_NON:-0}" -eq 0 ] && echo "  ✅ 0% errors" || { echo "  ❌ Errors present"; FAIL=1; }
echo "  (Latency: see wrk output above — aim p50 <150ms cached, p99 <300ms DB)"
echo "=============================================="
exit $FAIL
