#!/usr/bin/env bash
set -e
cd "$(dirname "$0")"

echo ""
echo "[1/4] انتظار 5 ثوانٍ..."
sleep 5

echo "[2/4] إيقاف السيرفر (php artisan serve)..."
pkill -f "artisan serve" 2>/dev/null || true
sleep 2

echo "[3/4] إعادة إنشاء قاعدة SQLite وتشغيل السيدر..."
php artisan db:fresh-sqlite --seed --force

echo "[4/4] تشغيل السيرفر على المنفذ 8001..."
php artisan serve --port=8001 &
echo ""
echo "تم. السيرفر يعمل. افتح: http://127.0.0.1:8001"
exit 0
