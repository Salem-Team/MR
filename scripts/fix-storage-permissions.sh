#!/usr/bin/env bash
# Production filesystem hardening: ensure storage/ and bootstrap/cache are writable.
# Run on deploy or when 500s occur due to "Failed to open stream" / permission errors.
# Usage: bash scripts/fix-storage-permissions.sh [--create-dirs]

set -e
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

CREATE_DIRS=false
for arg in "$@"; do
  [ "$arg" = "--create-dirs" ] && CREATE_DIRS=true
done

echo "=== Fixing permissions (storage + bootstrap/cache) ==="

for dir in storage storage/framework storage/framework/cache storage/framework/cache/data \
           storage/framework/sessions storage/framework/views storage/logs storage/app \
           storage/app/public bootstrap/cache; do
  path="$ROOT/$dir"
  if [ ! -d "$path" ]; then
    if [ "$CREATE_DIRS" = true ]; then
      mkdir -p "$path" && echo "  Created: $dir"
    fi
  else
    chmod -R u+rwX "$path" 2>/dev/null || true
    echo "  OK: $dir"
  fi
done

# Ensure bootstrap/cache and storage are writable by web server (e.g. www-data)
if [ -n "$WEB_USER" ]; then
  chown -R "$WEB_USER" storage bootstrap/cache 2>/dev/null || true
  echo "  chown $WEB_USER applied"
fi

echo "=== Done. Verify with: php artisan tinker --execute=\"is_writable(storage_path('app'));\" ==="
