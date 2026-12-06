#!/bin/sh
set -e
cd /var/www/html

if [ -z "$APP_KEY" ]; then
  echo "[perf] APP_KEY missing in env." >&2
  exit 1
fi

php artisan package:discover --ansi --no-interaction 2>/dev/null || true

echo "[perf] Waiting for MySQL at ${DB_HOST}..."
i=0
while [ "$i" -lt 90 ]; do
  if php -r "new PDO('mysql:host=${DB_HOST};port=${DB_PORT:-3306};dbname=${DB_DATABASE}', '${DB_USERNAME}', '${DB_PASSWORD}');" 2>/dev/null; then
    break
  fi
  i=$((i + 1))
  sleep 2
done

php artisan migrate --force --no-interaction
bash deployment/scripts/apply-config-cache-policy.sh || true
php artisan route:cache || true
php artisan view:cache || true

exec /usr/bin/supervisord -n -c /etc/supervisor/supervisord.conf
