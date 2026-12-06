#!/usr/bin/env bash
# Verify Redis + Laravel cache/session/queue (Phase 2).
# Run from repo root: ./deployment/verify-redis-laravel.sh
# Requires: .env with CACHE_STORE=redis, SESSION_DRIVER=redis, QUEUE_CONNECTION=redis

set -e
APP_ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$APP_ROOT"
FAIL=0

pass() { echo "  ✅ $*"; }
fail() { echo "  ❌ $*"; FAIL=1; }

echo "=== Redis + Laravel verification ==="
echo ""

# 1. redis-cli ping
echo "--- 1. Redis server ---"
if command -v redis-cli &>/dev/null; then
    if redis-cli ping 2>/dev/null | grep -q PONG; then
        pass "redis-cli ping → PONG"
    else
        fail "redis-cli ping failed (start Redis: systemctl start redis-server)"
    fi
else
    fail "redis-cli not found (apt install redis-tools)"
fi

# 2. PHP Redis extension
echo ""
echo "--- 2. PHP phpredis ---"
if php -m 2>/dev/null | grep -q redis; then
    pass "php -m | grep redis"
else
    fail "phpredis not loaded (apt install php8.2-redis)"
fi

# 3. Laravel production:verify --strict-drivers
echo ""
echo "--- 3. Laravel drivers (cache/session/queue = redis) ---"
if [ -f artisan ]; then
    if php artisan production:verify --strict-drivers 2>&1; then
        pass "production:verify --strict-drivers"
    else
        fail "production:verify failed (set CACHE_STORE=redis, SESSION_DRIVER=redis, QUEUE_CONNECTION=redis in .env)"
    fi
else
    fail "artisan not found"
fi

echo ""
echo "=============================================="
if [ $FAIL -eq 0 ]; then
    echo " Result: Redis and Laravel drivers OK. Ready for 600–800 req/s stack."
else
    echo " Result: Fix errors above and re-run."
fi
echo "=============================================="
exit $FAIL
