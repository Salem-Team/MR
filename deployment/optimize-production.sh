#!/usr/bin/env bash
# Run after every production deploy. Use from app root: ./deployment/optimize-production.sh
# Phase 2: Laravel optimization — clear then rebuild caches for maximum performance.

set -e
cd "$(dirname "$0")/.."

echo "Clearing caches (safe before rebuild)..."
php artisan optimize:clear

echo "Syncing permission registry (idempotent)..."
php artisan permissions:sync --no-interaction

echo "Building production caches..."
bash deployment/scripts/apply-config-cache-policy.sh
php artisan route:cache
php artisan view:cache
php artisan event:cache 2>/dev/null || true

echo "Verifying..."
php artisan deploy:verify --skip-http 2>/dev/null || true
echo "Done. Restart queue workers if needed: supervisorctl restart laravel-worker:*"
