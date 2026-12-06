#!/usr/bin/env bash
# =============================================================================
# PHASE 2: LOAD BALANCER VALIDATION — distribution + failover
# 1) Load distribution: hit LB many times (optional: backends add X-Backend header to see spread).
# 2) Failover: instructions to kill one node and verify system continues.
# Usage: ./validate-loadbalancer.sh [LB_URL] [REQUESTS]
# =============================================================================

set -e
LB_URL="${1:-http://127.0.0.1}"
LB_URL="${LB_URL%/}"
N="${2:-100}"
echo "=== Load balancer validation ==="
echo "  LB: $LB_URL, Sample size: $N requests"
echo ""

# 1) Distribution: if your backends set a response header (e.g. X-Backend: app1), we could parse it.
# Here we just verify LB returns 200 consistently.
echo "[1] Load distribution (LB must return 200 for $N requests):"
ok=0
for i in $(seq 1 "$N"); do
    code=$(curl -s -o /dev/null -w "%{http_code}" --connect-timeout 3 "$LB_URL/ping" 2>/dev/null || echo "000")
    [ "$code" = "200" ] && ok=$((ok+1))
done
echo "  Result: $ok / $N returned 200"
if [ "$ok" -eq "$N" ]; then
    echo "  ✅ LB consistent"
else
    echo "  ❌ LB had non-200 (check backends and upstream)"
    exit 1
fi
echo ""

# 2) Failover instructions
echo "[2] Failover test (MANUAL):"
echo "  a) Start load test: wrk -t16 -c500 -d120s $LB_URL/ping (in background or second terminal)"
echo "  b) Kill ONE app server (e.g. stop PHP-FPM on app2 or stop one app VM)"
echo "  c) Verify: wrk continues with 0% errors or only brief spike; no downtime"
echo "  d) Restore the killed node; verify LB uses it again"
echo "  ✅ Pass criteria: no downtime when one node fails"
echo ""
echo "=============================================="
echo "  Run real distributed load test: ./load-test-distributed-real.sh $LB_URL"
echo "=============================================="
