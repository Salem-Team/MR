#!/usr/bin/env bash
# =============================================================================
# PHASE 8: PERFORMANCE LOOP — load test → analyze → optimize → repeat until target
# Usage: ./deployment/performance-push/performance-loop.sh [BASE_URL]
# Target: ≥1000 req/s, ≥1500 concurrent, 0% errors. Run on server with wrk + htop.
# =============================================================================

set -e
BASE_URL="${1:-http://127.0.0.1}"
SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
TARGET_RPS=1000
MAX_ITERATIONS=5
iter=1

echo "=== Performance loop (max $MAX_ITERATIONS iterations) ==="
echo "  Target: ≥${TARGET_RPS} req/s, 0% errors. Base URL: $BASE_URL"
echo ""

while [ $iter -le $MAX_ITERATIONS ]; do
    echo "-------- Iteration $iter / $MAX_ITERATIONS --------"
    echo "  Run: load-test-advanced.sh (60s x 3 runs)..."
    if bash "$SCRIPT_DIR/load-test-advanced.sh" "$BASE_URL"; then
        echo ""
        echo "  ✅ Target met. Exit loop."
        exit 0
    fi
    echo ""
    echo "  Next steps (manual):"
    echo "  1. Monitor: htop, redis-cli INFO, MySQL slow query log."
    echo "  2. Tune: PHP-FPM (pm.max_children), Redis (TTL, memory), DB (indexes, EXPLAIN)."
    echo "  3. See: monitor-and-tune.md, db-slow-query-guide.md, redis-profile.md, bottleneck-audit.md."
    echo "  4. Restart services if needed, then re-run this script."
    echo ""
    iter=$((iter + 1))
done

echo "  ❌ Target not met after $MAX_ITERATIONS iterations. Continue tuning and re-run."
exit 1
