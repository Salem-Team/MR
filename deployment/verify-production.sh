#!/usr/bin/env bash
# Production verification script — run on the VPS (Ubuntu) as root or with sudo where needed.
# Usage: ./deployment/verify-production.sh [APP_URL]
# Example: ./deployment/verify-production.sh https://your-domain.com
# For local: ./deployment/verify-production.sh http://127.0.0.1:8000

set -e
APP_ROOT="$(cd "$(dirname "$0")/.." && pwd)"
URL="${1:-http://127.0.0.1}"
FAIL=0

report() { echo "[CHECK] $*"; }
pass()  { echo "  ✅ $*"; }
fail()  { echo "  ❌ $*"; FAIL=1; }
warn()  { echo "  ⚠️  $*"; }

echo "=============================================="
echo " Production Verification — Dar-Elkhebra CRM"
echo " App root: $APP_ROOT"
echo " URL: $URL"
echo "=============================================="

# --- Pre-step: build caches if missing (so Phase 0 can pass) ---
cd "$APP_ROOT"
if [ -f artisan ] && [ ! -f bootstrap/cache/config.php ]; then
    echo ""
    echo "--- Pre-step: config/route cache missing — running optimize-production.sh ---"
    if [ -x "./deployment/optimize-production.sh" ]; then
        ./deployment/optimize-production.sh || true
    else
        php artisan optimize:clear 2>/dev/null || true
        bash deployment/scripts/apply-config-cache-policy.sh && php artisan route:cache && php artisan view:cache 2>/dev/null || true
    fi
    echo ""
fi

# --- Phase 0: Laravel production:verify (drivers, Redis, caches) ---
echo ""
echo "--- Phase 0: Laravel production:verify ---"
cd "$APP_ROOT"
if [ -f artisan ]; then
    if php artisan production:verify --strict-drivers 2>&1; then
        pass "production:verify (config, redis, drivers)"
    else
        fail "production:verify failed (run: php artisan production:verify --strict-drivers)"
    fi
else
    fail "artisan not found"
fi

# --- Phase 1: Configuration audit ---
echo ""
echo "--- Phase 1: Configuration audit ---"

if command -v nginx &>/dev/null; then
    report "Nginx config test"
    if nginx -t 2>/dev/null; then
        pass "nginx -t OK"
    else
        fail "nginx -t failed (run: nginx -t)"
    fi
    # Optional: grep worker_connections from nginx.conf
    if [ -f /etc/nginx/nginx.conf ]; then
        if grep -q "worker_connections" /etc/nginx/nginx.conf; then
            pass "worker_connections defined"
        else
            warn "worker_connections not found in /etc/nginx/nginx.conf"
        fi
    fi
else
    warn "nginx not in PATH (skip nginx -t)"
fi

report "PHP-FPM processes"
if pgrep -x php-fpm &>/dev/null || pgrep -f "php-fpm" &>/dev/null; then
    N=$(pgrep -c -f "php-fpm" 2>/dev/null || echo 0)
    pass "PHP-FPM running (approx $N processes)"
else
    warn "PHP-FPM not detected (are you on the app server?)"
fi

report "Laravel cache state"
cd "$APP_ROOT"
if [ -f artisan ]; then
    OUT=$(php artisan about 2>&1)
    if [ -f .rootk/tenant.env ] || [ -f .rootk/branding.json ]; then
        echo "$OUT" | grep -E "Config\s+" | grep -q "NOT CACHED" && pass "ROOTK live config enabled" || fail "Managed ROOTK config is cached (run config:clear)"
    else
        echo "$OUT" | grep -E "Config\s+" | grep -qv "NOT CACHED" && pass "Config cached" || fail "Config NOT cached (run config policy helper)"
    fi
    echo "$OUT" | grep -E "Routes\s+" | grep -qv "NOT CACHED" && pass "Routes cached"   || fail "Routes NOT cached (run: php artisan route:cache)"
    echo "$OUT" | grep -E "Views\s+"  | grep -qv "NOT CACHED" && pass "Views cached"     || warn "Views NOT cached (run: php artisan view:cache)"
else
    fail "artisan not found in $APP_ROOT"
fi

report "Redis"
if command -v redis-cli &>/dev/null; then
    if redis-cli ping 2>/dev/null | grep -q PONG; then
        pass "redis-cli ping PONG"
    else
        fail "Redis not responding (start: sudo systemctl start redis-server)"
    fi
else
    warn "redis-cli not installed (apt install redis-tools)"
fi

report "Queue workers"
if pgrep -f "artisan queue:work" &>/dev/null || pgrep -f "queue:work" &>/dev/null; then
    N=$(pgrep -c -f "queue:work" 2>/dev/null || echo 0)
    pass "Queue worker(s) running (approx $N)"
elif command -v supervisorctl &>/dev/null && supervisorctl status 2>/dev/null | grep -q "laravel-worker\|queue"; then
    pass "Queue workers managed by Supervisor"
else
    warn "No queue worker process found (run: php artisan queue:work redis or use Supervisor)"
fi

# --- Phase 2: Response time ---
echo ""
echo "--- Phase 2: Response time ---"
if command -v curl &>/dev/null; then
    report "curl response time (single request)"
    T=$(curl -o /dev/null -s -w "%{time_total}" --connect-timeout 5 --max-time 30 "$URL/" 2>/dev/null || echo "999")
    if [ -n "$T" ] && [ "${T//./}" -lt 3000 ] 2>/dev/null; then
        pass "${T}s (target <0.3s preferred)"
    elif [ -n "$T" ]; then
        warn "${T}s (consider optimizing if >1s)"
    else
        fail "curl failed to $URL"
    fi
else
    warn "curl not found"
fi

# --- Phase 3: Load test (optional) — target 400+ req/s on /ping ---
echo ""
echo "--- Phase 3: Load test (optional) ---"
if command -v wrk &>/dev/null; then
    report "wrk -t12 -c400 -d30s $URL/ping"
    if wrk -t12 -c400 -d30s "$URL/ping" 2>&1 | tee /tmp/wrk.out; then
        pass "wrk completed"
        RPS=$(grep "Requests/sec:" /tmp/wrk.out | awk '{print $2}')
        [ -n "$RPS" ] && echo "  → Requests/sec: $RPS (target: 400+)"
        if grep -q "Non-2xx" /tmp/wrk.out; then
            ERR=$(grep "Non-2xx" /tmp/wrk.out | awk '{print $2}')
            [ "$ERR" -gt 0 ] 2>/dev/null && fail "Non-2xx responses: $ERR" || true
        fi
    else
        warn "wrk failed or timed out"
    fi
else
    warn "wrk not installed (apt install wrk). Fallback: php deployment/load-test-php.php $URL 200 30"
fi

# --- Phase 4: Logs ---
echo ""
echo "--- Phase 4: Log validation ---"
if [ -f "$APP_ROOT/storage/logs/laravel.log" ]; then
    report "Last 5 ERROR/CRITICAL in laravel.log"
    ERRORS=$(tail -n 500 "$APP_ROOT/storage/logs/laravel.log" 2>/dev/null | grep -c "\.ERROR\|\.CRITICAL" || true)
    if [ "${ERRORS:-0}" -eq 0 ]; then
        pass "No recent ERROR/CRITICAL in last 500 lines"
    else
        warn "Found $ERRORS ERROR/CRITICAL lines (review: tail -n 100 $APP_ROOT/storage/logs/laravel.log)"
    fi
else
    warn "laravel.log not found"
fi

if [ -f /var/log/nginx/error.log ]; then
    report "Last 5 nginx error.log entries"
    N=$(sudo tail -n 100 /var/log/nginx/error.log 2>/dev/null | grep -c "error" || true)
    [ "${N:-0}" -eq 0 ] && pass "No recent nginx errors" || warn "Review: sudo tail -n 100 /var/log/nginx/error.log"
else
    warn "nginx error.log not found (or no sudo)"
fi

# --- Summary ---
echo ""
echo "=============================================="
if [ $FAIL -eq 0 ]; then
    echo " Result: All critical checks passed."
else
    echo " Result: Some checks FAILED. Fix and re-run."
fi
echo "=============================================="
exit $FAIL
