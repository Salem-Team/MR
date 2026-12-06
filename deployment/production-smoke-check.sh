#!/usr/bin/env bash
# تشغيل على VPS بعد النشر: فحوصات سريعة
# الاستخدام: APP_HOST=dar-elkhebra.rootk-eg.com bash deployment/production-smoke-check.sh /var/www/dar-elkhebra
set -euo pipefail
ROOT="${1:-/var/www/dar-elkhebra}"
HOST="${APP_HOST:-dar-elkhebra.rootk-eg.com}"
cd "$ROOT"

echo "== Git $(git rev-parse --short HEAD) =="
echo "== manifest / hot =="
test -f public/build/manifest.json && echo "manifest OK" || echo "manifest MISSING"
test -f public/hot && echo "hot WARN" || echo "hot OK"

echo "== HTTP =="
curl -sS -o /dev/null -w "/up %{http_code}\n" "https://${HOST}/up"
curl -sS -o /dev/null -w "/login %{http_code}\n" "https://${HOST}/login"

echo "== CSP (first line) =="
curl -sS -D- -o /dev/null "https://${HOST}/login" | grep -i '^content-security-policy:' | head -1 || true

php artisan production:verify --skip-redis --skip-sidebar-http
