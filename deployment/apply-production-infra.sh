#!/usr/bin/env bash
# Phase 1: Apply production infrastructure (Nginx, PHP-FPM, Redis, OPcache).
# Run on Ubuntu VPS with sudo where noted.
# Usage: ./deployment/apply-production-infra.sh
# Target: 600–800 req/s, 0% errors, <200ms latency.

set -e
SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
APP_ROOT="$(cd "$SCRIPT_DIR/.." && pwd)"
FAIL=0

pass() { echo "  ✅ $*"; }
fail() { echo "  ❌ $*"; FAIL=1; }
warn() { echo "  ⚠️  $*"; }

echo "=============================================="
echo " Production Infra — Nginx, PHP-FPM, Redis, OPcache"
echo "=============================================="

# --- 0. Nginx FastCGI cache directory ---
echo ""
echo "--- 0. Nginx FastCGI cache dir ---"
if [ -d /var/cache/nginx ] || sudo mkdir -p /var/cache/nginx 2>/dev/null; then
    sudo chown -R www-data:www-data /var/cache/nginx 2>/dev/null || true
    pass "FastCGI cache path /var/cache/nginx (create if missing)"
else
    warn "Ensure /var/cache/nginx exists and is writable by nginx"
fi

# --- 1. Nginx production config ---
echo ""
echo "--- 1. Nginx ---"
if command -v nginx &>/dev/null; then
    if [ -f "$SCRIPT_DIR/nginx-production.conf" ]; then
        echo "  To use project Nginx config:"
        echo "    sudo cp $SCRIPT_DIR/nginx-production.conf /etc/nginx/sites-available/dar-elkhebra-crm"
        echo "    sudo ln -sf /etc/nginx/sites-available/dar-elkhebra-crm /etc/nginx/sites-enabled/"
        echo "    Edit server_name, root, and fastcgi_pass (php-fpm socket) then:"
        echo "    sudo nginx -t && sudo systemctl reload nginx"
        if nginx -t 2>/dev/null; then
            pass "nginx -t OK"
        else
            warn "nginx -t failed (fix config and reload)"
        fi
    else
        warn "nginx-production.conf not found"
    fi
else
    warn "nginx not in PATH"
fi

# --- 1b. Redis (mandatory for 600–800 req/s) ---
echo ""
echo "--- 1b. Redis ---"
if [ -x "$SCRIPT_DIR/redis-install-verify.sh" ]; then
    if "$SCRIPT_DIR/redis-install-verify.sh"; then
        pass "Redis install & verify"
    else
        fail "Redis verify failed (fix and re-run)"
    fi
else
    if command -v redis-cli &>/dev/null && redis-cli ping 2>/dev/null | grep -q PONG; then
        pass "Redis running"
    else
        warn "Run deployment/redis-install-verify.sh to install and verify Redis"
    fi
fi

# --- 2. PHP-FPM ---
echo ""
echo "--- 2. PHP-FPM ---"
if pgrep -f php-fpm &>/dev/null; then
    N=$(pgrep -c -f php-fpm 2>/dev/null || echo 0)
    pass "PHP-FPM running (approx $N processes)"
else
    warn "PHP-FPM not detected (start: sudo systemctl start php8.2-fpm)"
fi
if [ -f "$SCRIPT_DIR/php-fpm-www.conf.snippet" ]; then
    echo "  To tune PHP-FPM pool, merge deployment/php-fpm-www.conf.snippet into your pool (e.g. /etc/php/8.2/fpm/pool.d/www.conf), then: sudo systemctl restart php8.2-fpm"
fi

# --- 3. OPcache ---
echo ""
echo "--- 3. OPcache ---"
if php -r "exit(extension_loaded('Zend OPcache') ? 0 : 1);" 2>/dev/null; then
    pass "OPcache extension loaded"
    if php -r "exit(function_exists('opcache_get_status') && (@opcache_get_status(false) !== false) ? 0 : 1);" 2>/dev/null; then
        pass "OPcache enabled (cli may have opcache.enable_cli=0; FPM uses opcache)"
    else
        warn "OPcache may be disabled in CLI; ensure enabled in PHP-FPM php.ini"
    fi
else
    fail "OPcache not loaded (install: sudo apt install php8.2-opcache)"
fi
if [ -f "$SCRIPT_DIR/php-opcache.ini.snippet" ]; then
    echo "  Merge deployment/php-opcache.ini.snippet into PHP-FPM php.ini (e.g. /etc/php/8.2/fpm/conf.d/99-opcache.ini), then restart PHP-FPM."
fi

# --- 4. Laravel optimize ---
echo ""
echo "--- 4. Laravel caches ---"
cd "$APP_ROOT"
if [ -f artisan ]; then
    bash deployment/scripts/apply-config-cache-policy.sh && pass "config:cache" || fail "config:cache failed"
    php artisan route:cache && pass "route:cache" || fail "route:cache failed"
    php artisan view:cache 2>/dev/null && pass "view:cache" || warn "view:cache failed"
else
    fail "artisan not found"
fi

echo ""
echo "=============================================="
if [ $FAIL -eq 0 ]; then
    echo " Result: Infra checks passed. Ensure Nginx/PHP-FPM/OPcache are applied per above."
else
    echo " Result: Fix failures and re-run."
fi
echo "=============================================="
exit $FAIL
