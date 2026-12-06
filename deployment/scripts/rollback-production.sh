#!/usr/bin/env bash
# Manual rollback: reset deploy tree to a known-good commit and reload PHP/Nginx.
# Usage (on VPS): DEPLOY_PATH=/var/www/dar-elkhebra ./rollback-production.sh <full-git-sha>
set -euo pipefail
DEPLOY_PATH="${DEPLOY_PATH:-/var/www/dar-elkhebra}"
REV="${1:?usage: rollback-production.sh <git-sha>}"
cd "$DEPLOY_PATH" || exit 1

echo "Fetching and resetting to $REV ..."
git fetch origin
git reset --hard "$REV"

export COMPOSER_ALLOW_SUPERUSER=1
composer install --no-interaction --prefer-dist --optimize-autoloader --no-dev

# Do not auto-migrate on rollback: schema may need manual steps for this SHA.
bash deployment/scripts/apply-config-cache-policy.sh
php artisan route:cache
php artisan view:cache

for svc in php8.4-fpm php8.3-fpm php8.2-fpm php-fpm; do
  if systemctl is-active --quiet "$svc" 2>/dev/null; then
    systemctl reload "$svc"
    break
  fi
done
nginx -t 2>/dev/null && systemctl reload nginx 2>/dev/null || true

echo "Rollback to $REV finished. Verify /api/health and logs."
