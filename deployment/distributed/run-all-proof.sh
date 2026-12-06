#!/usr/bin/env bash
# =============================================================================
# Run validation + real load test in sequence — PROVE system handles real load
# Usage: ./run-all-proof.sh [LB_URL] [REDIS_HOST]
# Example: ./run-all-proof.sh http://10.0.0.1 10.0.0.5
# Requires: wrk, curl. Run from a host that can reach LB (not localhost only).
# =============================================================================

set -e
LB_URL="${1:-http://127.0.0.1}"
REDIS_HOST="${2:-127.0.0.1}"
DIR="$(cd "$(dirname "$0")" && pwd)"
FAIL=0

echo "=============================================="
echo " PROVE DISTRIBUTED SYSTEM — real load"
echo "  LB: $LB_URL, Redis: $REDIS_HOST"
echo "  Target: ≥5000 req/s, 0% errors, no downtime on node failure"
echo "=============================================="
echo ""

echo ">>> Phase 1: Multi-server validation <<<"
if bash "$DIR/validate-multi-server.sh" "$LB_URL" "$REDIS_HOST"; then
    echo ""
else
    echo "  ❌ Phase 1 failed. Fix app/Redis/DB reachability and re-run."
    exit 1
fi

echo ">>> Phase 2: Load balancer validation <<<"
if bash "$DIR/validate-loadbalancer.sh" "$LB_URL" 50; then
    echo ""
else
    echo "  ❌ Phase 2 failed."
    exit 1
fi

echo ">>> Phase 3: Real distributed load test (wrk -t16 -c1000/3000/5000 -d60s) <<<"
if bash "$DIR/load-test-distributed-real.sh" "$LB_URL"; then
    echo ""
    echo "  ✅ Target met (≥5000 req/s, 0% errors)."
else
    echo ""
    echo "  ❌ Target not met. Next:"
    echo "     ./performance-loop-distributed.sh $LB_URL"
    echo "     Monitor: monitor-distributed.md, redis-db-bottleneck-distributed.md"
    FAIL=1
fi

echo ""
echo ">>> Phase 4–7: Measure each component <<<"
echo "  During load test run on each server: htop, redis-cli INFO, MySQL slow log."
echo "  See: monitor-distributed.md, redis-db-bottleneck-distributed.md"
echo ""

echo ">>> Phase 8: Failure test (manual) <<<"
echo "  Run: ./failure-test.sh $LB_URL"
echo "  Kill one app node while wrk runs; verify 0 downtime."
echo ""

echo ">>> Phase 10: Final report <<<"
echo "  Fill: $DIR/FINAL-DISTRIBUTED-REPORT-TEMPLATE.md"
echo "  With: actual req/s, latency p50/p95/p99, error rate, max concurrent, bottlenecks removed."
echo ""

echo "=============================================="
echo " DO NOT STOP until: ≥5000 req/s, ≥5000 concurrent stable, no downtime on node failure"
echo "=============================================="
exit $FAIL
