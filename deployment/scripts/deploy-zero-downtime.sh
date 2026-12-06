#!/usr/bin/env bash
# Zero-downtime-ish Laravel deploy (VPS). Run as deploy user with sudo for reloads.
# Usage: APP_DIR=/var/www/dar-elkhebra-crm bash deployment/scripts/deploy-zero-downtime.sh
set -euo pipefail

APP_DIR="${APP_DIR:-$(cd "$(dirname "$0")/../.." && pwd)}"
cd "$APP_DIR"

echo "==> git pull"
git pull --ff-only

echo "==> composer install (production)"
composer install --no-dev --optimize-autoloader --no-interaction

echo "==> frontend build (Vite — required for UI updates)"
export VITE_USE_BUILD="${VITE_USE_BUILD:-true}"
npm ci
npm run build

echo "==> migrate"
php artisan migrate --force --no-interaction

echo "==> storage link (public/storage)"
php artisan storage:ensure-link

echo "==> caches"
bash deployment/scripts/apply-config-cache-policy.sh
php artisan route:cache
php artisan view:cache 2>/dev/null || true

echo "==> reload php-fpm (graceful)"
if command -v systemctl >/dev/null 2>&1; then
  sudo systemctl reload php8.3-fpm 2>/dev/null || sudo systemctl reload php8.2-fpm 2>/dev/null || sudo systemctl reload php-fpm 2>/dev/null || true
fi

echo "==> reload nginx"
if command -v systemctl >/dev/null 2>&1; then
  sudo nginx -t && sudo systemctl reload nginx
fi

echo "==> optional: queue restart (supervisor)"
# sudo supervisorctl restart laravel-worker:*

echo "Done. Probe: curl -sS ${HEALTH_URL:-http://127.0.0.1/api/health}"
