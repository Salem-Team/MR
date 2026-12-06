#!/usr/bin/env bash
# Safe recovery steps (no systemctl — run those with sudo separately if needed).
set -euo pipefail
DEPLOY_PATH="${DEPLOY_PATH:-/var/www/dar-elkhebra}"
cd "$DEPLOY_PATH"
export COMPOSER_ALLOW_SUPERUSER=1
echo "[$(date -Iseconds)] self-heal-lite: queue:restart"
php artisan queue:restart || true
echo "[$(date -Iseconds)] self-heal-lite: config:clear + cache:clear"
php artisan config:clear || true
php artisan cache:clear || true
echo "[$(date -Iseconds)] self-heal-lite: done (reload php-fpm/nginx manually if needed)"
