@echo off
chcp 65001 >nul
echo ========================================
echo  إصلاح قاعدة SQLite التالفة (malformed)
echo ========================================
echo.
echo مهم: أوقف سيرفر Laravel أولاً (Ctrl+C في نافذة php artisan serve).
echo       إن لم توقف السيرفر سيفشل نقل الملف.
echo.
pause

set DB=database\database.sqlite
set BACKUP=database\database.sqlite.corrupted.backup

if exist "%DB%" (
    echo نقل الملف التالف إلى: %BACKUP%
    move /Y "%DB%" "%BACKUP%" 2>nul
    if errorlevel 1 (
        echo فشل النقل. ربما الملف مقفل — أوقف السيرفر ثم أعد التشغيل.
        pause
        exit /b 1
    )
    echo تم.
) else (
    echo لا يوجد ملف قاعدة حالي.
)

echo.
echo إنشاء قاعدة جديدة وتشغيل الهجرات...
php artisan migrate --force
if errorlevel 1 (
    echo فشل migrate.
    pause
    exit /b 1
)

echo.
echo تشغيل الـ seeders (مستخدمين افتراضيين)...
php artisan db:seed --force
if errorlevel 1 (
    echo تحذير: فشل جزء من الـ seeders. يمكنك تشغيل: php artisan db:seed --force لاحقاً.
)

echo.
echo ========================================
echo  تم. شغّل السيرفر: php artisan serve --port=8001
echo ========================================
pause
