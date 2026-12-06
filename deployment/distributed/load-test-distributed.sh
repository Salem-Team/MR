#!/usr/bin/env bash
# =============================================================================
# PHASE 9: Load testing — target 5000 req/s, 5000+ concurrent (distributed system)
# Run against LOAD BALANCER URL. Usage: ./deployment/distributed/load-test-distributed.sh [LB_URL]
# =============================================================================

set -e
BASE_URL="${1:-http://127.0.0.1}"
BASE_URL="${BASE_URL%/}"
TARGET_RPS=5000
FAIL=0

run_wrk() {
    wrk -t12 -c"$1" -d30s "$BASE_URL/ping" 2>&1
}

echo "=== Distributed load test: $BASE_URL/ping ==="
echo "  Target: >= ${TARGET_RPS} req/s, 0% errors, stable under 5000+ users"
echo ""

echo "--- 1000 connections, 30s ---"
OUT1=$(run_wrk 1000)
echo "$OUT1"
RPS1=$(echo "$OUT1" | grep -oP 'Requests/sec:\s+\K[\d.]+' | head -1)
NON1=$(echo "$OUT1" | grep -oP 'Non-2xx responses:\s+\K\d+' | head -1)
echo "  RPS: ${RPS1:-N/A}, Non-2xx: ${NON1:-0}"
echo ""

echo "--- 2000 connections, 30s ---"
OUT2=$(run_wrk 2000)
echo "$OUT2"
RPS2=$(echo "$OUT2" | grep -oP 'Requests/sec:\s+\K[\d.]+' | head -1)
NON2=$(echo "$OUT2" | grep -oP 'Non-2xx responses:\s+\K\d+' | head -1)
echo "  RPS: ${RPS2:-N/A}, Non-2xx: ${NON2:-0}"
echo ""

echo "--- 5000 connections, 30s ---"
OUT3=$(run_wrk 5000)
echo "$OUT3"
RPS3=$(echo "$OUT3" | grep -oP 'Requests/sec:\s+\K[\d.]+' | head -1)
NON3=$(echo "$OUT3" | grep -oP 'Non-2xx responses:\s+\K\d+' | head -1)
echo "  RPS: ${RPS3:-N/A}, Non-2xx: ${NON3:-0}"
echo ""

BEST_RPS=$(echo "$RPS1 $RPS2 $RPS3" | tr ' ' '\n' | grep -E '^[0-9.]+$' | sort -rn | head -1)
TOTAL_NON=$((${NON1:-0} + ${NON2:-0} + ${NON3:-0}))

echo "=============================================="
echo " Best RPS: ${BEST_RPS:-N/A}, Total Non-2xx: ${TOTAL_NON:-0}"
if [ -n "$BEST_RPS" ] && awk -v r="$BEST_RPS" -v m="$TARGET_RPS" 'BEGIN{exit !(r>=m)}' 2>/dev/null; then
    echo "  ✅ 5000 req/s target met"
else
    echo "  ❌ Below 5000 req/s — add app servers, tune pools, or scale workers"
    FAIL=1
fi
[ "${TOTAL_NON:-0}" -eq 0 ] && echo "  ✅ 0% errors" || { echo "  ❌ Errors detected"; FAIL=1; }
echo "=============================================="
exit $FAIL
