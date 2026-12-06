#!/usr/bin/env bash
# Run on the app server after deploy or before go-live. Read-only checks.
set -euo pipefail
DEPLOY_PATH="${DEPLOY_PATH:-/var/www/dar-elkhebra}"
cd "$DEPLOY_PATH" || exit 1

echo "=== Laravel production:verify (strict drivers) ==="
php artisan production:verify --strict-drivers 2>/dev/null || {
  echo "FAIL: production:verify"
  exit 1
}

echo "=== Core services ==="
for svc in nginx php8.4-fpm php8.3-fpm php8.2-fpm php-fpm; do
  if systemctl is-active --quiet "$svc" 2>/dev/null; then
    echo "active: $svc"
  fi
done

echo "=== Redis ping ==="
redis-cli ping 2>/dev/null || echo "(redis-cli unavailable or Redis not local — skip)"

echo "=== Supervisor queue programs (if installed) ==="
if command -v supervisorctl &>/dev/null; then
  supervisorctl status 2>/dev/null | grep -E 'laravel|queue' || echo "(no matching programs)"
else
  echo "(supervisorctl not found)"
fi

echo "=== OK ==="
