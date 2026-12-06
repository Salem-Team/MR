#!/usr/bin/env bash
# مسح كاش Laravel بعد النشر — ضروري بعد تغيير Gate / الصلاحيات / Inertia share.
# الاستخدام من جذر المستودع (أو ضبط DEPLOY_PATH):
#   cd /var/www/dar-elkhebra && bash deployment/scripts/post-deploy-cache-clear.sh
set -euo pipefail
ROOT="${DEPLOY_PATH:-$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)}"
cd "$ROOT"
php artisan optimize:clear
php artisan system:cache-clear --no-interaction
# بلا public/storage تعود كل الملفات المرفوعة 404 (شعارات الشركاء، أغلفة المقالات، المرفقات)
php artisan storage:ensure-link
