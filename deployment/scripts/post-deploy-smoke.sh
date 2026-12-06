#!/usr/bin/env bash
# Smoke checks after deploy — run ON THE VPS as root or deploy user.
# Usage: BASE_URL=https://your-domain.com ./deployment/scripts/post-deploy-smoke.sh
set -euo pipefail
BASE_URL="${BASE_URL:-http://127.0.0.1}"
BASE_URL="${BASE_URL%/}"

echo "== Smoke: $BASE_URL =="
codes=()
for path in /up /ping; do
  code=$(curl -sS -o /dev/null -w "%{http_code}" --max-time 15 "${BASE_URL}${path}" || echo "000")
  echo "  $path -> HTTP $code"
  codes+=("$code")
done
for c in "${codes[@]}"; do
  if [[ "$c" != "200" && "$c" != "204" ]]; then
    echo "::error::Unexpected status (expected 200/204)"
    exit 1
  fi
done

# اختياري: جذر Laravel على السيرفر — تسجيل مسارات السايدبار (بدون جلسة)
#   APP_ROOT=/var/www/dar-elkhebra ./deployment/scripts/post-deploy-smoke.sh
# فحص كامل 200 + غلاف Inertia (يحتاج SIDEBAR_VERIFY_USER_EMAIL في .env على السيرفر):
#   RUN_SIDEBAR_HTTP=1 APP_ROOT=/var/www/dar-elkhebra ./deployment/scripts/post-deploy-smoke.sh
if [[ -n "${APP_ROOT:-}" ]]; then
  echo "== storage:ensure-link --check (APP_ROOT=$APP_ROOT) =="
  (cd "$APP_ROOT" && php artisan storage:ensure-link --check) || {
    echo "::error::public/storage مفقود أو معطوب — كل الملفات المرفوعة سترجع 404"
    exit 1
  }

  echo "== sidebar:verify-routes (APP_ROOT=$APP_ROOT) =="
  (cd "$APP_ROOT" && php artisan sidebar:verify-routes) || exit 1
  if [[ "${RUN_SIDEBAR_HTTP:-0}" == "1" ]]; then
    echo "== sidebar:verify-routes --http (uses SIDEBAR_VERIFY_USER_EMAIL from .env) =="
    (cd "$APP_ROOT" && php artisan sidebar:verify-routes --http) || exit 1
  fi
fi

echo "OK"
