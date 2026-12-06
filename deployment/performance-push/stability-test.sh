#!/usr/bin/env bash
# =============================================================================
# PHASE 9: STABILITY TEST — long run, no crashes, no memory leak, queue healthy
# Usage: ./deployment/performance-push/stability-test.sh [BASE_URL] [DURATION_SEC]
# Run in background or in tmux; monitor htop and logs during run.
# =============================================================================

set -e
BASE_URL="${1:-http://127.0.0.1}"
DURATION="${2:-300}"
BASE_URL="${BASE_URL%/}"

echo "=== Stability test ==="
echo "  URL: $BASE_URL/ping, Duration: ${DURATION}s (~5 min)"
echo "  Monitor: htop (memory/CPU), storage/logs/laravel.log, queue workers (supervisorctl status)."
echo ""

start=$(date +%s)
end=$((start + DURATION))
req=0

while [ $(date +%s) -lt $end ]; do
    if command -v wrk >/dev/null 2>&1; then
        wrk -t4 -c200 -d30s "$BASE_URL/ping" 2>&1 | grep -E "Requests/sec|Non-2xx" || true
    else
        for i in $(seq 1 50); do
            curl -s -o /dev/null -w "%{http_code}" "$BASE_URL/ping" && true
        done
        echo ""
    fi
    req=$((req + 1))
    echo "  ... ${req} batch(es) done, $((end - $(date +%s)))s remaining"
done

echo ""
echo "  ✅ Stability test completed. Check: no OOM, no PHP-FPM restarts, no queue backlog."
echo "  If any failure: check logs, Redis, DB connections, pm.max_children."
