#!/usr/bin/env bash
# =============================================================================
# Run REAL load test on VPS (Phase 1) — exact wrk commands from mission
# Usage: ./deployment/run-real-load-test.sh [BASE_URL]
# Run ON the VPS or from a client that can reach BASE_URL (use SERVER_IP or LB_IP).
#
# Laravel API / PHP paths (health/detailed, Sanctum, CRM): not covered here — use
#   deployment/wrk-app-layer-benchmark.sh  (see WRK-APP-LAYER-BENCHMARK-GUIDE.md).
# =============================================================================

set -e
BASE_URL="${1:-http://127.0.0.1}"
BASE_URL="${BASE_URL%/}"
TARGET_RPS=1000
FAIL=0

run_wrk() {
    wrk -t16 -c"$1" -d60s "$BASE_URL/ping" 2>&1
}

echo "=== REAL SERVER LOAD TEST (run on VPS or against SERVER_IP) ==="
echo "  URL: $BASE_URL/ping"
echo "  In another terminal run: htop (capture CPU %, RAM, PHP-FPM)"
echo "  Target: ≥${TARGET_RPS} req/s, 0% errors"
echo ""

echo "--- wrk -t16 -c500 -d60s ---"
OUT1=$(run_wrk 500)
echo "$OUT1"
RPS1=$(echo "$OUT1" | grep -oP 'Requests/sec:\s+\K[\d.]+' | head -1)
NON1=$(echo "$OUT1" | grep -oP 'Non-2xx responses:\s+\K\d+' | head -1)
echo "  → RPS: ${RPS1:-N/A}, Non-2xx: ${NON1:-0}"
echo ""

echo "--- wrk -t16 -c1000 -d60s ---"
OUT2=$(run_wrk 1000)
echo "$OUT2"
RPS2=$(echo "$OUT2" | grep -oP 'Requests/sec:\s+\K[\d.]+' | head -1)
NON2=$(echo "$OUT2" | grep -oP 'Non-2xx responses:\s+\K\d+' | head -1)
echo "  → RPS: ${RPS2:-N/A}, Non-2xx: ${NON2:-0}"
echo ""

echo "--- wrk -t16 -c2000 -d60s ---"
OUT3=$(run_wrk 2000)
echo "$OUT3"
RPS3=$(echo "$OUT3" | grep -oP 'Requests/sec:\s+\K[\d.]+' | head -1)
NON3=$(echo "$OUT3" | grep -oP 'Non-2xx responses:\s+\K\d+' | head -1)
echo "  → RPS: ${RPS3:-N/A}, Non-2xx: ${NON3:-0}"
echo ""

BEST_RPS=$(echo "$RPS1 $RPS2 $RPS3" | tr ' ' '\n' | grep -E '^[0-9.]+$' | sort -rn | head -1)
TOTAL_NON=$((${NON1:-0} + ${NON2:-0} + ${NON3:-0}))

echo "=============================================="
echo " METRICS (paste into final report)"
echo "  Max req/s:     ${BEST_RPS:-N/A}"
echo "  Total Non-2xx: ${TOTAL_NON:-0}"
echo "  CPU % (from htop during test): _____"
echo "  RAM usage (from htop): _____"
echo "=============================================="
if [ -n "$BEST_RPS" ] && awk -v r="$BEST_RPS" -v m="$TARGET_RPS" 'BEGIN{exit !(r>=m)}' 2>/dev/null && [ "${TOTAL_NON:-0}" -eq 0 ]; then
    echo "  ✅ Target met (≥${TARGET_RPS} req/s, 0% errors)"
else
    echo "  ❌ Target not met. See PROVE-PERFORMANCE-RUNBOOK.md Phase 3–4 (detect bottleneck, fix), then re-run."
    FAIL=1
fi
echo "=============================================="
exit $FAIL
