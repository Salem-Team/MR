@echo off
chcp 65001 >nul
title إصلاح قاعدة البيانات
cd /d "%~dp0"

echo.
echo [1/4] انتظار 5 ثوانٍ لإغلاق اتصالات السيرفر...
timeout /t 5 /nobreak >nul

echo [2/4] إيقاف السيرفر (php artisan serve)...
powershell -NoProfile -Command "Get-CimInstance Win32_Process -Filter \"name = 'php.exe'\" | Where-Object { $_.CommandLine -match 'artisan\s+serve' } | ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }"
timeout /t 2 /nobreak >nul

echo [3/4] إعادة إنشاء قاعدة SQLite وتشغيل السيدر...
call php artisan db:fresh-sqlite --seed --force
if errorlevel 1 (
  echo فشل الإصلاح. أوقف السيرفر يدوياً (Ctrl+C) ثم شغّل هذا الملف مرة أخرى.
  pause
  exit /b 1
)

echo [4/4] تشغيل السيرفر على المنفذ 8001...
start "Laravel Server" cmd /k "php artisan serve --port=8001"
echo.
echo تم. السيرفر يعمل. افتح: http://127.0.0.1:8001
echo يمكنك إغلاق هذه النافذة.
timeout /t 3
exit /b 0
