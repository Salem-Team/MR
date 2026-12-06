#!/usr/bin/env bash
# Phase 1–8: Master script to close the performance gap. Run on production VPS.
# Usage: ./deployment/performance-closure-master.sh [APP_URL]
# Prereq: Redis + phpredis installed (run redis-install-verify.sh first if needed)

set -e
APP_ROOT="$(cd "$(dirname "$0")/.." && pwd)"
URL="${1:-http://127.0.0.1:8000}"
FAIL=0

pass() { echo "  ✅ $*"; }
fail() { echo "  ❌ $*"; FAIL=1; }
warn() { echo "  ⚠️  $*"; }

echo "=============================================="
echo " Performance Closure — Dar-Elkhebra CRM"
echo " Target: 400+ req/s (600–800), Redis OK, Queue async, 0% errors"
echo "=============================================="

# Phase 1: Redis
echo ""
echo "--- Phase 1: Redis ---"
if php -m 2>/dev/null | grep -q redis; then
    pass "phpredis loaded"
else
    fail "phpredis not loaded (run: deployment/redis-install-verify.sh)"
fi
if command -v redis-cli &>/dev/null && redis-cli ping 2>/dev/null | grep -q PONG; then
    pass "redis-cli ping PONG"
else
    fail "Redis server not responding"
fi
cd "$APP_ROOT"
if php artisan production:verify --strict-drivers 2>&1 | grep -q "Redis connection OK\|Cache read/write OK"; then
    pass "Laravel Redis OK"
else
    fail "Laravel Redis check failed (php artisan production:verify --strict-drivers)"
fi

# Phase 2: Queue
echo ""
echo "--- Phase 2: Queue ---"
if pgrep -f "queue:work" &>/dev/null || (command -v supervisorctl &>/dev/null && supervisorctl status 2>/dev/null | grep -qE "RUNNING.*laravel-worker|RUNNING.*queue"); then
    pass "Queue workers running"
else
    fail "No queue workers (run: php artisan queue:work redis or Supervisor)"
fi

# Phase 3: Infra (OPcache, caches)
echo ""
echo "--- Phase 3: Infra ---"
php -r "exit(extension_loaded('Zend OPcache') ? 0 : 1);" 2>/dev/null && pass "OPcache loaded" || fail "OPcache not loaded"
cd "$APP_ROOT"
bash deployment/scripts/apply-config-cache-policy.sh &>/dev/null && pass "config:cache" || fail "config:cache"
php artisan route:cache &>/dev/null && pass "route:cache" || fail "route:cache"

# Phase 4 & 5: Load test
echo ""
echo "--- Phase 4/5: Load test (wrk) ---"
if command -v wrk &>/dev/null; then
    echo "  Running: wrk -t12 -c400 -d30s $URL/ping"
    WRK_OUT=$(wrk -t12 -c400 -d30s "$URL/ping" 2>&1) || true
    echo "$WRK_OUT"
    RPS=$(echo "$WRK_OUT" | grep "Requests/sec:" | awk '{print $2}')
    NON2XX=$(echo "$WRK_OUT" | grep "Non-2xx" | awk '{print $2}' || echo "0")
    if [ -n "$RPS" ]; then
        echo "  → Requests/sec: $RPS | Non-2xx: ${NON2XX:-0}"
        if [ "${NON2XX:-0}" -gt 0 ] 2>/dev/null; then
            fail "Non-2xx responses: $NON2XX"
        else
            [ "${RPS%%.*}" -ge 400 ] 2>/dev/null && pass "Target 400+ req/s met ($RPS)" || warn "RPS $RPS (target 400+, ideally 600–800)"
        fi
    fi
else
    warn "wrk not installed. Run: php deployment/load-test-php.php $URL 200 30"
fi

# Summary
echo ""
echo "=============================================="
if [ $FAIL -eq 0 ]; then
    echo " Result: All critical checks passed. Record RPS above for final report."
else
    echo " Result: Fix failures and re-run. Then run load test and fill PERFORMANCE-CLOSURE-REPORT.md"
fi
echo "=============================================="
exit $FAIL
