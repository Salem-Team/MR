#!/usr/bin/env bash
# Phase 1: Install Redis server + PHP Redis extension (phpredis). Verify both.
# Run on Ubuntu/Debian VPS: sudo bash deployment/redis-install-verify.sh
# Required for: CACHE_DRIVER=redis, SESSION_DRIVER=redis, QUEUE_CONNECTION=redis

set -e
APP_ROOT="$(cd "$(dirname "$0")/.." && pwd)"
FAIL=0

pass() { echo "  ✅ $*"; }
fail() { echo "  ❌ $*"; FAIL=1; }
warn() { echo "  ⚠️  $*"; }

echo "=============================================="
echo " Redis Install & Verify — Dar-Elkhebra CRM"
echo "=============================================="

# --- 1. Redis server ---
echo ""
echo "--- 1. Redis server ---"
if command -v redis-server &>/dev/null; then
    pass "redis-server already installed"
else
    echo "  Installing Redis server..."
    if command -v apt-get &>/dev/null; then
        sudo apt-get update -qq
        sudo apt-get install -y redis-server
        pass "redis-server installed"
    else
        fail "apt-get not found; install Redis manually (e.g. redis.io)"
        exit 1
    fi
fi

if command -v redis-cli &>/dev/null; then
    if redis-cli ping 2>/dev/null | grep -q PONG; then
        pass "redis-cli ping → PONG"
    else
        echo "  Starting Redis..."
        sudo systemctl start redis-server 2>/dev/null || sudo service redis-server start 2>/dev/null || true
        sleep 1
        if redis-cli ping 2>/dev/null | grep -q PONG; then
            pass "redis-cli ping → PONG"
        else
            fail "Redis not responding (redis-cli ping). Start: sudo systemctl start redis-server"
        fi
    fi
else
    fail "redis-cli not found (apt install redis-tools)"
fi

# Enable Redis to start on boot
if command -v systemctl &>/dev/null && systemctl is-enabled redis-server &>/dev/null; then
    pass "Redis enabled on boot"
else
    sudo systemctl enable redis-server 2>/dev/null || true
fi

# --- 2. PHP Redis extension (phpredis) ---
echo ""
echo "--- 2. PHP Redis extension (phpredis) ---"
PHP_VER=$(php -r "echo PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;" 2>/dev/null || echo "8.2")
if php -m 2>/dev/null | grep -q redis; then
    pass "php -m | grep redis → extension loaded"
else
    echo "  Installing phpredis..."
    if command -v apt-get &>/dev/null; then
        sudo apt-get install -y "php${PHP_VER}-redis" 2>/dev/null || sudo apt-get install -y php-redis 2>/dev/null || true
        if php -m 2>/dev/null | grep -q redis; then
            pass "php -m | grep redis → extension loaded"
        else
            fail "phpredis not loaded after install. Try: sudo apt install php8.2-redis (match your PHP version)"
        fi
    else
        fail "Install phpredis manually (pecl install redis or apt install php-redis)"
    fi
fi

# --- 3. Laravel Redis check ---
echo ""
echo "--- 3. Laravel Redis check ---"
cd "$APP_ROOT"
if [ -f artisan ]; then
    if php artisan production:verify --strict-drivers 2>&1 | tee /tmp/pv.out; then
        pass "php artisan production:verify (Redis OK)"
    else
        if grep -q "Redis connection failed\|Class.*Redis.*not found" /tmp/pv.out 2>/dev/null; then
            fail "Laravel cannot use Redis (phpredis extension or Redis server)"
        else
            fail "production:verify failed (see above)"
        fi
    fi
else
    warn "artisan not found; skip Laravel check"
fi

# --- Summary ---
echo ""
echo "=============================================="
if [ $FAIL -eq 0 ]; then
    echo " Result: Redis fully working. Use in .env:"
    echo "   CACHE_DRIVER=redis  SESSION_DRIVER=redis  QUEUE_CONNECTION=redis"
else
    echo " Result: Fix errors above and re-run."
fi
echo "=============================================="
exit $FAIL
