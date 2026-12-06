#!/usr/bin/env bash
# Phase 2: Verify queue workers are running and jobs are processed asynchronously.
# Run on VPS: ./deployment/queue-verify.sh
# Requires: Redis working, QUEUE_CONNECTION=redis

set -e
APP_ROOT="$(cd "$(dirname "$0")/.." && pwd)"
FAIL=0

pass() { echo "  ✅ $*"; }
fail() { echo "  ❌ $*"; FAIL=1; }
warn() { echo "  ⚠️  $*"; }

echo "=============================================="
echo " Queue System Verification — Dar-Elkhebra CRM"
echo "=============================================="

cd "$APP_ROOT"

# --- 1. Queue connection config ---
echo ""
echo "--- 1. Queue connection ---"
CONN=$(php -r "
require 'vendor/autoload.php';
\$app = require 'bootstrap/app.php';
\$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();
echo config('queue.default');
" 2>/dev/null || echo "sync")
if [ "$CONN" = "redis" ] || [ "$CONN" = "database" ]; then
    pass "QUEUE_CONNECTION=$CONN (async)"
else
    fail "QUEUE_CONNECTION=$CONN (must be redis or database for async; set in .env)"
fi

# --- 2. Worker processes ---
echo ""
echo "--- 2. Queue workers running ---"
if pgrep -f "artisan queue:work" &>/dev/null || pgrep -f "queue:work" &>/dev/null; then
    N=$(pgrep -c -f "queue:work" 2>/dev/null || echo 0)
    pass "Queue worker(s) running (approx $N processes)"
elif command -v supervisorctl &>/dev/null; then
    if supervisorctl status 2>/dev/null | grep -qE "RUNNING.*laravel-worker|RUNNING.*queue"; then
        pass "Queue workers managed by Supervisor (RUNNING)"
    else
        fail "Supervisor present but no laravel-worker RUNNING. Run: sudo supervisorctl start laravel-worker:*"
    fi
else
    fail "No queue worker process found. Start: php artisan queue:work redis &  OR use Supervisor (deployment/supervisor-laravel-worker.conf)"
fi

# --- 3. Async validation: jobs queued, not run in request ---
echo ""
echo "--- 3. Async validation ---"
cd "$APP_ROOT"
if php artisan queue:verify-async 2>/dev/null; then
    pass "queue:verify-async (jobs dispatched to queue, not sync)"
else
    warn "queue:verify-async failed (QUEUE_CONNECTION=sync? Use redis. To confirm worker: php artisan queue:verify-async --wait=5)"
fi

# --- Reminder ---
echo ""
echo "=============================================="
echo " Supervisor setup (if not using):"
echo "  sudo cp deployment/supervisor-laravel-worker.conf /etc/supervisor/conf.d/laravel-worker.conf"
echo "  Edit: command=php /var/www/dar-elkhebra-crm/artisan queue:work redis ..."
echo "  sudo supervisorctl reread && sudo supervisorctl update && sudo supervisorctl start laravel-worker:*"
echo "=============================================="
exit $FAIL
