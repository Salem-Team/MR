#!/usr/bin/env bash
# =============================================================================
# PHASE 9: PERFORMANCE LOOP — test → analyze → optimize until ≥5000 req/s
# Usage: ./performance-loop-distributed.sh [LB_URL]
# =============================================================================

set -e
LB_URL="${1:-http://127.0.0.1}"
SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
TARGET_RPS=5000
MAX_ITER=5
iter=1

echo "=== Performance loop (distributed) ==="
echo "  LB: $LB_URL, Target: ≥${TARGET_RPS} req/s, 0% errors, stable under ≥5000 users"
echo ""

while [ $iter -le $MAX_ITER ]; do
    echo "-------- Iteration $iter / $MAX_ITER --------"
    if bash "$SCRIPT_DIR/load-test-distributed-real.sh" "$LB_URL"; then
        echo ""
        echo "  ✅ Target met. Exit loop."
        exit 0
    fi
    echo ""
    echo "  Next: (1) Monitor CPU/RAM/Redis/DB (see monitor-distributed.md, redis-db-bottleneck-distributed.md)"
    echo "        (2) Add app nodes or tune PHP-FPM/Redis/DB (3) Re-run this script"
    iter=$((iter + 1))
done

echo "  ❌ Target not met after $MAX_ITER iterations."
exit 1
