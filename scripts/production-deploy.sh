#!/usr/bin/env bash
# =============================================================================
# Post-deploy: cache config, routes, views. Run from app root.
# Usage: ./scripts/production-deploy.sh   or   bash scripts/production-deploy.sh
# =============================================================================
set -e
cd "$(dirname "$0")/.."

echo "Running production cache commands..."
php artisan permissions:sync --no-interaction
php artisan config:cache
php artisan route:cache
php artisan view:cache
# Laravel 11+ optional
php artisan event:cache 2>/dev/null || true

echo "Done. Restart queue workers if using Supervisor: sudo supervisorctl restart laravel-worker:*"
