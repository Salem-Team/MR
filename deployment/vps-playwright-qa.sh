#!/usr/bin/env bash
# تشغيل شهادة Playwright على الإنتاج (Chromium headless).
# إن وُجد تعارض مع git pull (ملفات محلية)، استخدم: git stash push -u && git pull origin main
# مزامنة اختيارية: VPS_PLAYWRIGHT_GIT_PULL=1 bash deployment/vps-playwright-qa.sh
set -euo pipefail
cd /var/www/dar-elkhebra
if [[ "${VPS_PLAYWRIGHT_GIT_PULL:-}" == "1" ]]; then
  git pull origin main
fi
export PLAYWRIGHT_SKIP_WEBSERVER=1
export PLAYWRIGHT_BASE_URL="${PLAYWRIGHT_BASE_URL:-https://dar-elkhebra.rootk-eg.com}"
export CI=1
# افتراضياً على السيرفر: سوبر أدمن يمرّ على /hr/employees فقط (بدون CRM dashboard). كامل: PLAYWRIGHT_QA_LIGHT=0
export PLAYWRIGHT_QA_LIGHT="${PLAYWRIGHT_QA_LIGHT:-1}"
# اختياري — حمل k6 على الـ VPS ثم من جذر المشروع:
#   npm run load-test:k6:health -- -e BASE_URL="$PLAYWRIGHT_BASE_URL"
#   K6_EMAIL=… K6_PASSWORD=… npm run load-test:k6:web-crm-smoke -- -e BASE_URL="$PLAYWRIGHT_BASE_URL"
# بعد النجاح: انسخ deployment/FINAL_CERTIFICATION_REPORT.template.md واملأه كتقرير شهادة.
npx playwright install chromium 2>/dev/null || true
npx playwright install-deps chromium 2>/dev/null || true
exec npx playwright test --project=qa-cert --workers=1
