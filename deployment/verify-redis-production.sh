#!/usr/bin/env bash
# =============================================================================
# Phase 4 VERIFY: Cache + Session + Queue use Redis (run on server after deploy)
# Usage: cd /var/www/dar-elkhebra-crm && bash deployment/verify-redis-production.sh
# =============================================================================

set -e
echo "=== Verifying Redis for Laravel (cache, session, queue) ==="

# 1) Redis reachable
if command -v redis-cli >/dev/null 2>&1; then
    redis-cli ping || { echo "FAIL: redis-cli ping"; exit 1; }
    echo "  ✅ Redis server: PONG"
else
    echo "  ⚠️ redis-cli not found; ensure Redis is running"
fi

# 2) Laravel config (cache/session/queue = redis)
if php artisan production:verify --strict-drivers 2>/dev/null; then
    echo "  ✅ Cache/Session/Queue drivers OK (production:verify --strict-drivers)"
else
    echo "  ⚠️ Set CACHE_STORE=redis SESSION_DRIVER=redis QUEUE_CONNECTION=redis, run config:cache, then re-run this script"
fi

# 3) Queue workers
if command -v supervisorctl >/dev/null 2>&1; then
    supervisorctl status laravel-worker:* 2>/dev/null || echo "  ⚠️ Supervisor laravel-worker not running — start with: sudo supervisorctl start laravel-worker:*"
else
    echo "  ⚠️ Install Supervisor and add deployment/supervisor-laravel-worker-extreme.conf"
fi

echo "=== Verification done ==="
