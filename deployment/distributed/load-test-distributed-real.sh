#!/usr/bin/env bash
# =============================================================================
# PHASE 3: REAL DISTRIBUTED LOAD TEST — prove system handles 3000–5000 req/s
# Run against LOAD BALANCER (not localhost). 60s each, 16 threads.
# Usage: ./load-test-distributed-real.sh [LB_URL]
# Target: ≥3000→5000 req/s, ≥5000 concurrent, <200ms latency, 0% errors.
# =============================================================================

set -e
BASE_URL="${1:-http://127.0.0.1}"
BASE_URL="${BASE_URL%/}"
TARGET_RPS=5000
FAIL=0

run_wrk() {
    wrk -t16 -c"$1" -d60s "$BASE_URL/ping" 2>&1
}

echo "=== REAL DISTRIBUTED LOAD TEST ==="
echo "  Target: $BASE_URL (LOAD BALANCER)"
echo "  Threads: 16, Duration: 60s per run"
echo "  Target: ≥${TARGET_RPS} req/s, ≥5000 concurrent, <200ms latency, 0% errors"
echo ""

echo "Warm-up (16 threads, 200 conn, 15s)..."
wrk -t16 -c200 -d15s "$BASE_URL/ping" 2>/dev/null || true
echo ""

echo "--- Run 1: 16 threads, 1000 connections, 60s ---"
OUT1=$(run_wrk 1000)
echo "$OUT1"
RPS1=$(echo "$OUT1" | grep -oP 'Requests/sec:\s+\K[\d.]+' | head -1)
NON1=$(echo "$OUT1" | grep -oP 'Non-2xx responses:\s+\K\d+' | head -1)
echo "  → RPS: ${RPS1:-N/A}, Non-2xx: ${NON1:-0}"
echo ""

echo "--- Run 2: 16 threads, 3000 connections, 60s ---"
OUT2=$(run_wrk 3000)
echo "$OUT2"
RPS2=$(echo "$OUT2" | grep -oP 'Requests/sec:\s+\K[\d.]+' | head -1)
NON2=$(echo "$OUT2" | grep -oP 'Non-2xx responses:\s+\K\d+' | head -1)
echo "  → RPS: ${RPS2:-N/A}, Non-2xx: ${NON2:-0}"
echo ""

echo "--- Run 3: 16 threads, 5000 connections, 60s ---"
OUT3=$(run_wrk 5000)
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
echo "  Latency: see wrk output above (target <200ms)"
if [ -n "$BEST_RPS" ] && awk -v r="$BEST_RPS" -v m="$TARGET_RPS" 'BEGIN{exit !(r>=m)}' 2>/dev/null; then
    echo "  ✅ ≥5000 req/s target met"
else
    echo "  ❌ Below 5000 req/s — run performance-loop-distributed.sh, add nodes, tune"
    FAIL=1
fi
[ "${TOTAL_NON:-0}" -eq 0 ] && echo "  ✅ 0% errors" || { echo "  ❌ Errors present"; FAIL=1; }
echo "=============================================="
exit $FAIL
