#!/bin/bash
# ⚠️ Legacy manual deploy — يُفضّل الاعتماد على GitHub Actions (`.github/workflows/deploy.yml`) بعد push إلى main.
# رفع التحديثات من GitHub إلى السيرفر
# شغّله من مجلد المشروع (Git Bash): bash deploy-update.sh

# يجب أن يطابق deployment/SSH-VPS-PRODUCTION-ACCESS.md
SERVER="root@62.72.23.5"
REMOTE="/var/www/dar-elkhebra"

set -e
echo "📥 سحب التحديثات من GitHub..."
git pull origin main

echo "📤 رفع الملفات للسيرفر..."
tar --exclude=node_modules --exclude=vendor --exclude=.env --exclude=.git --exclude='storage/logs/*' --exclude='database/*.sqlite*' -cf - . | ssh "$SERVER" "cd $REMOTE && tar xf -"

echo "🔧 تشغيل التحديث على السيرفر..."
ssh "$SERVER" "cd $REMOTE && composer install --no-dev --optimize-autoloader && npm ci && npm run build && php artisan migrate --force && php artisan permissions:sync --no-interaction && php artisan config:cache && php artisan route:cache && php artisan event:cache && php artisan view:cache && chown -R www-data:www-data $REMOTE && echo '✅ تم التحديث بنجاح'"

echo ""
echo "✅ انتهى."
