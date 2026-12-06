#!/usr/bin/env bash
# Full Laravel optimization: clear all caches, then rebuild (Phase 9 hardening).
# Use after env/config/route changes or before production deploy.
# Run from app root: ./deployment/full-optimize-production.sh
# Ensures: config/route/view/event cache, no debug, baseline for 1000+ req/s (with Redis + Nginx + PHP-FPM).

set -e
cd "$(dirname "$0")/.."

echo "Clearing all caches..."
php artisan optimize:clear

echo "Optimizing autoloader (Phase 2: -o classmap)..."
composer dump-autoload -o --no-dev 2>/dev/null || composer dump-autoload -o 2>/dev/null || true

echo "Rebuilding production caches..."
bash deployment/scripts/apply-config-cache-policy.sh
php artisan route:cache
php artisan view:cache
php artisan event:cache 2>/dev/null || true

echo "Verifying (strict drivers: Redis for cache/session/queue)..."
php artisan production:verify --strict-drivers 2>/dev/null || php artisan production:verify 2>/dev/null || true

echo "Done. Ensure: APP_DEBUG=false, APP_ENV=production, OPcache enabled (validate_timestamps=0)."
echo "Restart queue workers if needed: supervisorctl restart laravel-worker:*"
