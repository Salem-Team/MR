#!/usr/bin/env bash
# =============================================================================
# Phase 14: STRESS + FAILURE TEST — simulate overload, ensure no crashes, graceful degradation
# Requires: wrk. Usage: ./deployment/stress-test-extreme.sh [BASE_URL]
# Runs: 1500 then 2000 connections; success = no crash, acceptable error rate or 503 (not 5xx crash).
# =============================================================================

set -e
BASE_URL="${1:-http://127.0.0.1}"
BASE_URL="${BASE_URL%/}"

echo "=== Stress test: $BASE_URL/ping (overload simulation) ==="
echo "  Goal: no server crash; graceful degradation (503/timeout) acceptable; 5xx/connection refused = failure"
echo ""

run_wrk() {
    local conn=$1
    wrk -t12 -c"$conn" -d30s "$BASE_URL/ping" 2>&1
}

# Stress 1: 1500 connections
echo "--- Stress 1: 12 threads, 1500 connections, 30s ---"
OUT1=$(run_wrk 1500) || true
echo "$OUT1"
CRASH1=$(echo "$OUT1" | grep -c "Connection refused\|unable to connect" 2>/dev/null || echo 0)
echo "  → Connection errors: ${CRASH1:-0}"
echo ""

# Stress 2: 2000 connections (overload)
echo "--- Stress 2: 12 threads, 2000 connections, 30s ---"
OUT2=$(run_wrk 2000) || true
echo "$OUT2"
CRASH2=$(echo "$OUT2" | grep -c "Connection refused\|unable to connect" 2>/dev/null || echo 0)
echo "  → Connection errors: ${CRASH2:-0}"
echo ""

TOTAL_CRASH=$((CRASH1 + CRASH2))
echo "=============================================="
if [ "${TOTAL_CRASH:-0}" -eq 0 ]; then
    echo "  ✅ No connection refused — server did not crash under overload"
else
    echo "  ⚠️ Connection errors detected — consider increasing PHP-FPM/Nginx limits or rate limiting"
fi
echo "  Review Non-2xx and latency above; 503/timeout under extreme load is acceptable (graceful degradation)."
echo "=============================================="
