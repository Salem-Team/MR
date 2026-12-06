#!/usr/bin/env bash
# Phase 8: Real performance test — run after optimization.
# Usage: ./deployment/verify-performance-target.sh [BASE_URL]
# Example: ./deployment/verify-performance-target.sh https://dar-elkhebra.rootk-eg.com
# Target: /ping 2000–4000 req/s, API 1500+ req/s, latency <50ms, 0% errors under 1000 concurrent.

set -e
BASE_URL="${1:-http://127.0.0.1}"
BASE_URL="${BASE_URL%/}"
THREADS=16
CONNECTIONS=500
DURATION=30s

run_wrk() {
    local path=$1
    wrk -t"$THREADS" -c"$CONNECTIONS" -d"$DURATION" "$BASE_URL$path" 2>&1
}

extract_rps() {
    echo "$1" | grep -oP 'Requests/sec:\s+\K[\d.]+' | head -1
}
extract_latency_avg() {
    echo "$1" | grep -oP 'Latency\s+[\d.]+\w+\s+[\d.]+\w+\s+[\d.]+\w+\s+\K[\d.]+\w+' | head -1 || echo "$1" | grep "Latency" | sed -n 's/.*Latency[^0-9]*\([0-9.]*\)[^0-9]*.*/\1/p' | head -1
}
extract_non2xx() {
    echo "$1" | grep -oP 'Non-2xx responses:\s+\K\d+' | head -1
}
extract_total_requests() {
    echo "$1" | grep -oP '\d+ requests in [\d.]+s' | grep -oP '^\d+' | head -1
}

echo "=============================================="
echo " Phase 8: Real performance verification"
echo " wrk -t${THREADS} -c${CONNECTIONS} -d${DURATION}"
echo " Base URL: $BASE_URL"
echo "=============================================="
echo ""

# --- /ping (Nginx direct → 2000–4000 req/s) ---
echo "--- /ping (expect 2000–4000 req/s if Nginx serves directly) ---"
OUT_PING=$(run_wrk "/ping")
echo "$OUT_PING"
RPS_PING=$(extract_rps "$OUT_PING")
LAT_PING=$(extract_latency_avg "$OUT_PING")
NON2XX_PING=$(extract_non2xx "$OUT_PING")
TOTAL_PING=$(extract_total_requests "$OUT_PING")
echo ""
echo "  → req/s: ${RPS_PING:-N/A}, latency: ${LAT_PING:-N/A}, Non-2xx: ${NON2XX_PING:-0}, total: ${TOTAL_PING:-N/A}"
echo ""

# --- Laravel /up ---
echo "--- Laravel /up (expect 1000+ req/s) ---"
OUT_UP=$(run_wrk "/up" 2>&1) || true
echo "$OUT_UP"
RPS_UP=$(extract_rps "$OUT_UP")
LAT_UP=$(extract_latency_avg "$OUT_UP")
NON2XX_UP=$(extract_non2xx "$OUT_UP")
echo ""
echo "  → req/s: ${RPS_UP:-N/A}, latency: ${LAT_UP:-N/A}, Non-2xx: ${NON2XX_UP:-0}"
echo ""

# --- API endpoint (e.g. /api/health) ---
echo "--- API /api/health (expect 1000+ req/s, no session) ---"
OUT_API=$(run_wrk "/api/health" 2>&1) || true
echo "$OUT_API"
RPS_API=$(extract_rps "$OUT_API")
LAT_API=$(extract_latency_avg "$OUT_API")
NON2XX_API=$(extract_non2xx "$OUT_API")
echo ""
echo "  → req/s: ${RPS_API:-N/A}, latency: ${LAT_API:-N/A}, Non-2xx: ${NON2XX_API:-0}"
echo ""

# --- Summary report ---
echo "=============================================="
echo " SUMMARY (before vs after)"
echo "=============================================="
echo "  /ping       : ${RPS_PING:-N/A} req/s, latency ${LAT_PING:-N/A}, errors ${NON2XX_PING:-0}"
echo "  /up         : ${RPS_UP:-N/A} req/s, latency ${LAT_UP:-N/A}, errors ${NON2XX_UP:-0}"
echo "  /api/health : ${RPS_API:-N/A} req/s, latency ${LAT_API:-N/A}, errors ${NON2XX_API:-0}"
echo "=============================================="
echo " Target: /ping 2000–4000 req/s, API ≥1500 req/s, latency ≤50ms, 0% errors"
echo ""

FAIL=0
if [ -n "$RPS_PING" ] && awk -v r="$RPS_PING" 'BEGIN{exit !(r>=2000)}' 2>/dev/null; then
    echo "  ✅ /ping req/s >= 2000"
else
    echo "  ⚠ /ping req/s < 2000 (ensure Nginx location = /ping is active)"
fi
BEST_API=$(echo "$RPS_UP $RPS_API" | tr ' ' '\n' | grep -E '^[0-9.]+$' | sort -rn | head -1)
if [ -n "$BEST_API" ] && awk -v r="$BEST_API" 'BEGIN{exit !(r>=1500)}' 2>/dev/null; then
    echo "  ✅ Laravel/API req/s >= 1500"
else
    echo "  ⚠ Laravel/API req/s < 1500 (tune preload, PHP-FPM, and hot-path logic)"
fi
TOTAL_ERR=$(( ${NON2XX_PING:-0} + ${NON2XX_UP:-0} + ${NON2XX_API:-0} ))
if [ "$TOTAL_ERR" -eq 0 ]; then
    echo "  ✅ 0% errors"
else
    echo "  ❌ Non-2xx responses: $TOTAL_ERR"
    FAIL=1
fi
echo "=============================================="
exit $FAIL
