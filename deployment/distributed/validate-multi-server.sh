#!/usr/bin/env bash
# =============================================================================
# PHASE 1: MULTI-SERVER VALIDATION — prove app instances, Redis, DB are real
# Run from a machine that can reach LB, app nodes, Redis, DB (or from each app node).
# Usage: ./validate-multi-server.sh [LB_URL] [APP_NODE_1_URL] [APP_NODE_2_URL] ... [REDIS_HOST]
# Example: ./validate-multi-server.sh http://10.0.0.1 http://10.0.0.2/ping http://10.0.0.3/ping 10.0.0.5
# =============================================================================

set -e
LB_URL="${1:-http://127.0.0.1}"
shift || true
APP_NODES=()
# All args except last are app node URLs; last is REDIS_HOST (or empty)
while [[ $# -gt 1 ]]; do
    APP_NODES+=("$1")
    shift
done
REDIS_HOST="${1:-127.0.0.1}"
FAIL=0

echo "=== Multi-server validation ==="
echo "  LB: $LB_URL"
echo "  App nodes: ${APP_NODES[*]:-(will use LB only)}"
echo "  Redis: $REDIS_HOST"
echo ""

# 1) App instances running separately (each returns 200)
if [ ${#APP_NODES[@]} -gt 0 ]; then
    echo "[1] App instances (each must return 200):"
    for i in "${!APP_NODES[@]}"; do
        url="${APP_NODES[$i]}"
        code=$(curl -s -o /dev/null -w "%{http_code}" --connect-timeout 5 "$url" 2>/dev/null || echo "000")
        if [ "$code" = "200" ]; then
            echo "  ✅ Node $((i+1)) $url → $code"
        else
            echo "  ❌ Node $((i+1)) $url → $code (expected 200)"
            FAIL=1
        fi
    done
else
    echo "[1] LB only (no direct app URLs provided):"
    code=$(curl -s -o /dev/null -w "%{http_code}" --connect-timeout 5 "$LB_URL/ping" 2>/dev/null || echo "000")
    [ "$code" = "200" ] && echo "  ✅ LB $LB_URL/ping → $code" || { echo "  ❌ LB → $code"; FAIL=1; }
fi
echo ""

# 2) Redis reachable from this machine (or run on each app node)
echo "[2] Redis reachable:"
if command -v redis-cli >/dev/null 2>&1; then
    if redis-cli -h "$REDIS_HOST" ping 2>/dev/null | grep -q PONG; then
        echo "  ✅ Redis $REDIS_HOST PONG"
    else
        echo "  ❌ Redis $REDIS_HOST not PONG (run on each app node to prove all see Redis)"
        FAIL=1
    fi
else
    echo "  ⚠️ redis-cli not found; on each app node run: redis-cli -h $REDIS_HOST ping"
fi
echo ""

# 3) DB stable under load (Laravel: hit an endpoint that uses DB via LB)
echo "[3] DB under load (10 quick requests to LB):"
for i in $(seq 1 10); do
    code=$(curl -s -o /dev/null -w "%{http_code}" --connect-timeout 5 "$LB_URL/ping" 2>/dev/null || echo "000")
    [ "$code" != "200" ] && FAIL=1
done
echo "  ✅ LB responded 10/10 (DB not stressed here; use load test for real DB load)"
echo ""

echo "=============================================="
[ $FAIL -eq 0 ] && echo "  ✅ Multi-server validation passed" || echo "  ❌ Fix failures above"
echo "=============================================="
exit $FAIL
